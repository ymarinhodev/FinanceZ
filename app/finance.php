<?php
/** Regras de negócio: faturas, parcelas, recorrências e saldos. */

function day_in(string $month, int $day): string {
    return substr($month, 0, 8) . str_pad((string)min($day, (int)date('t', strtotime($month))), 2, '0', STR_PAD_LEFT);
}
/** Mês (de vencimento) da fatura que recebe uma compra. Compra no dia do fechamento vai para a próxima. */
function invoice_month(array $card, string $date): string {
    $m = substr($date, 0, 8) . '01';
    if ($date >= day_in($m, (int)$card['closing_day'])) $m = add_months($m, 1);
    if ((int)$card['due_day'] <= (int)$card['closing_day']) $m = add_months($m, 1);
    return $m;
}
function ensure_invoice(array $card, string $month): int {
    $closeMonth = (int)$card['due_day'] <= (int)$card['closing_day'] ? add_months($month, -1) : $month;
    q('INSERT INTO financez.credit_card_invoices(user_id,card_id,month,closing_date,due_date) VALUES (?,?,?,?,?) ON CONFLICT (card_id,month) DO NOTHING',
        [(int)$card['user_id'], (int)$card['id'], $month, day_in($closeMonth, (int)$card['closing_day']), day_in($month, (int)$card['due_day'])]);
    return (int)val('SELECT id FROM financez.credit_card_invoices WHERE card_id=? AND month=?', [(int)$card['id'], $month]);
}
/** Compras da fatura ficam "pagas" somente quando os pagamentos cobrem o total. */
function refresh_invoice(?int $id): void {
    if (!$id) return;
    q("UPDATE financez.transactions SET status = CASE WHEN
         (SELECT COALESCE(SUM(amount),0) FROM financez.transactions WHERE invoice_id=? AND type='invoice_payment') >=
         (SELECT COALESCE(SUM(amount),0) FROM financez.transactions WHERE invoice_id=? AND type='expense')
       THEN 'paid' ELSE 'pending' END WHERE invoice_id=? AND type='expense'", [$id, $id, $id]);
}

const FREQUENCIES = ['daily','weekly','biweekly','monthly','bimonthly','quarterly','semiannual','yearly'];
/** n-ésima ocorrência calculada a partir do início (sem desvio em meses curtos). */
function occurrence(string $start, string $freq, int $n): string {
    $days = ['daily' => 1, 'weekly' => 7, 'biweekly' => 14];
    if (isset($days[$freq])) return date('Y-m-d', strtotime($start . ' +' . ($n * $days[$freq]) . ' days'));
    $months = ['monthly' => 1, 'bimonthly' => 2, 'quarterly' => 3, 'semiannual' => 6, 'yearly' => 12];
    return add_months($start, $n * $months[$freq]);
}
/** Gera lançamentos pendentes até $until. Idempotente (lock de linha + chave única). */
function generate_recurring(int $uid, string $until): void {
    $until = min($until, add_months(date('Y-m-t'), 12));
    if (!val('SELECT 1 FROM financez.recurring_transactions WHERE user_id=? AND active AND next_date<=? LIMIT 1', [$uid, $until])) return;
    tx(function () use ($uid, $until) {
        $list = rows('SELECT * FROM financez.recurring_transactions WHERE user_id=? AND active AND next_date<=? ORDER BY id FOR UPDATE', [$uid, $until]);
        foreach ($list as $r) {
            $n = (int)$r['generated']; $next = $r['next_date']; $guard = 0;
            $card = $r['card_id'] ? row('SELECT * FROM financez.credit_cards WHERE id=? AND user_id=?', [(int)$r['card_id'], $uid]) : null;
            while ($next <= $until && (!$r['end_date'] || $next <= $r['end_date']) && $guard++ < 500) {
                $invoice = $card ? ensure_invoice($card, invoice_month($card, $next)) : null;
                q('INSERT INTO financez.transactions(user_id,type,amount,description,date,status,account_id,card_id,invoice_id,category_id,subcategory_id,channel,platform_id,payment_method_id,recurring_id,occurrence_date)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?) ON CONFLICT (recurring_id,occurrence_date) DO NOTHING',
                   [$uid, $r['type'], (int)$r['amount'], $r['description'], $next, 'pending', $card ? null : $r['account_id'], $r['card_id'], $invoice,
                    $r['category_id'], $r['subcategory_id'], $r['channel'], $r['platform_id'], $r['payment_method_id'], (int)$r['id'], $next]);
                refresh_invoice($invoice);
                $next = occurrence($r['start_date'], $r['frequency'], ++$n);
            }
            q('UPDATE financez.recurring_transactions SET generated=?, next_date=? WHERE id=?', [$n, $next, (int)$r['id']]);
        }
    });
}

function accounts_with_balance(int $uid): array {
    return rows("SELECT a.*, ((CASE WHEN a.initial_date<=CURRENT_DATE THEN a.initial_balance ELSE 0 END)
        + COALESCE((SELECT SUM(CASE WHEN t.type='income' THEN t.amount ELSE -t.amount END) FROM financez.transactions t
                    WHERE t.account_id=a.id AND t.type IN ('income','expense') AND t.status='paid' AND t.card_id IS NULL AND t.date>=a.initial_date AND t.date<=CURRENT_DATE),0)
        - COALESCE((SELECT SUM(p.amount) FROM financez.transactions p WHERE p.account_id=a.id AND p.type='invoice_payment' AND p.date>=a.initial_date AND p.date<=CURRENT_DATE),0)
        + COALESCE((SELECT SUM(amount) FROM financez.transfers WHERE to_account_id=a.id AND date>=a.initial_date AND date<=CURRENT_DATE),0)
        - COALESCE((SELECT SUM(amount) FROM financez.transfers WHERE from_account_id=a.id AND date>=a.initial_date AND date<=CURRENT_DATE),0))::bigint AS balance
        FROM financez.accounts a WHERE a.user_id=? ORDER BY a.archived, a.id", [$uid]);
}
function invoices(int $uid, ?int $cardId = null): array {
    $sql = "SELECT i.*, COALESCE(SUM(t.amount) FILTER (WHERE t.type='expense'),0)::bigint AS total,
              COALESCE(SUM(t.amount) FILTER (WHERE t.type='invoice_payment'),0)::bigint AS paid
            FROM financez.credit_card_invoices i LEFT JOIN financez.transactions t ON t.invoice_id=i.id
            WHERE i.user_id=?" . ($cardId ? ' AND i.card_id=?' : '') . ' GROUP BY i.id ORDER BY i.month';
    return rows($sql, $cardId ? [$uid, $cardId] : [$uid]);
}
function cards_summary(int $uid): array {
    $cards = rows('SELECT * FROM financez.credit_cards WHERE user_id=? ORDER BY archived,id', [$uid]);
    $all = invoices($uid);
    foreach ($cards as &$c) {
        $mine = array_values(array_filter($all, fn($i) => $i['card_id'] == $c['id']));
        $used = 0;
        foreach ($mine as $i) $used += $i['total'] - $i['paid'];
        // Fatura atual: a mais antiga em aberto; se não houver, a do ciclo de hoje.
        $open = array_values(array_filter($mine, fn($i) => $i['total'] > $i['paid']));
        $cycle = invoice_month($c, date('Y-m-d'));
        $current = $open[0] ?? null;
        if (!$current) foreach ($mine as $i) if ($i['month'] === $cycle) $current = $i;
        $c['used'] = max(0, $used);
        $c['available'] = $c['credit_limit'] - $c['used'];
        $c['current'] = $current;
    }
    return $cards;
}
