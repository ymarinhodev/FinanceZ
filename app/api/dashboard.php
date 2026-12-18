<?php
function month_totals(int $uid, string $from, string $to): array {
    $r = row("SELECT
        COALESCE(SUM(amount) FILTER (WHERE type='income' AND status='paid'),0)::bigint AS received,
        COALESCE(SUM(amount) FILTER (WHERE type='income' AND status='pending'),0)::bigint AS to_receive,
        COALESCE(SUM(amount) FILTER (WHERE type='expense' AND status='paid'),0)::bigint AS paid,
        COALESCE(SUM(amount) FILTER (WHERE type='expense' AND status='pending'),0)::bigint AS pending
        FROM financez.transactions WHERE user_id=? AND date BETWEEN ? AND ?", [$uid, $from, $to]);
    return array_map('intval', $r);
}
function brl(int $c): string { return 'R$ ' . number_format($c / 100, 2, ',', '.'); }

/** Assistente financeiro: regras sobre dados reais, sem IA externa. */
function insights(int $uid, string $month): array {
    $end = month_end($month); $prev = add_months($month, -1);
    $now = month_totals($uid, $month, $end); $old = month_totals($uid, $prev, month_end($prev));
    $exp = $now['paid'] + $now['pending']; $oldExp = $old['paid'] + $old['pending'];
    $inc = $now['received'] + $now['to_receive'];
    $out = [];
    $add = function (string $key, string $level, string $text) use (&$out) { $out[] = compact('key', 'level', 'text'); };

    if ($oldExp > 0 && $exp > 0) {
        $diff = (int)round(($exp - $oldExp) * 100 / $oldExp);
        if ($diff >= 5) $add('growth', 'warn', "Suas despesas aumentaram $diff% em relação ao mês anterior.");
        elseif ($diff <= -5) $add('drop', 'good', 'Suas despesas diminuíram ' . abs($diff) . '% em relação ao mês anterior.');
    }
    $byCat = fn(string $m) => array_column(rows("SELECT c.name, SUM(t.amount)::bigint AS v FROM financez.transactions t JOIN financez.categories c ON c.id=t.category_id
        WHERE t.user_id=? AND t.type='expense' AND t.date BETWEEN ? AND ? GROUP BY c.name ORDER BY v DESC", [$uid, $m, month_end($m)]), 'v', 'name');
    $cur = $byCat($month); $before = $byCat($prev);
    $n = 0;
    foreach ($cur as $name => $v) {
        if (!empty($before[$name]) && $v > $before[$name] && $n++ < 2) $add('cat_' . md5($name), 'info', "Você gastou mais com $name neste mês: " . brl((int)$v) . ' contra ' . brl((int)$before[$name]) . '.');
    }
    $budget = budget_data($uid, $month);
    $b = $budget['budget']; $alert = false;
    $threshold = function (int $spent, int $limit, string $key, string $label) use ($add, &$alert) {
        if ($limit <= 0) return;
        $p = (int)floor($spent * 100 / $limit);
        foreach ([100, 90, 75, 50] as $t) if ($p >= $t) {
            if ($t >= 90) $alert = true;
            $add($key . '_' . $t, $t >= 90 ? 'bad' : ($t >= 75 ? 'warn' : 'info'), "Você atingiu $p% do $label.");
            return;
        }
    };
    if ($b) {
        $threshold($exp, (int)$b['expense_limit'], 'budget', 'limite geral de despesas');
        $spent = array_column($budget['spent'], null, 'category_id');
        foreach ($budget['limits'] as $l) {
            $name = val('SELECT name FROM financez.categories WHERE id=?', [(int)$l['category_id']]);
            $threshold((int)($spent[$l['category_id']]['amount'] ?? 0), (int)$l['amount'], 'lim' . $l['category_id'], "orçamento de $name");
        }
    }
    if ($exp > 0) {
        $digital = (int)val("SELECT COALESCE(SUM(amount),0) FROM financez.transactions WHERE user_id=? AND type='expense' AND channel='digital' AND date BETWEEN ? AND ?", [$uid, $month, $end]);
        if ($digital > 0) $add('digital', 'info', 'Suas compras digitais representam ' . (int)round($digital * 100 / $exp) . '% das despesas.');
        $top = row("SELECT p.name, SUM(t.amount) AS v FROM financez.transactions t JOIN financez.purchase_platforms p ON p.id=t.platform_id
            WHERE t.user_id=? AND t.type='expense' AND t.channel='digital' AND t.date BETWEEN ? AND ? GROUP BY p.name ORDER BY v DESC LIMIT 1", [$uid, $month, $end]);
        if ($top) $add('platform', 'info', "Sua maior plataforma de compras digitais foi: {$top['name']}.");
    }
    $soon = row("SELECT COUNT(*) AS n, COALESCE(SUM(amount),0) AS v FROM financez.transactions WHERE user_id=? AND type='expense' AND status='pending' AND card_id IS NULL AND date BETWEEN ? AND ?",
        [$uid, date('Y-m-d'), date('Y-m-d', strtotime('+7 days'))]);
    $dueCards = array_filter(invoices($uid), fn($i) => $i['total'] > $i['paid'] && $i['due_date'] >= date('Y-m-d') && $i['due_date'] <= date('Y-m-d', strtotime('+7 days')));
    $total = (int)$soon['v'] + array_sum(array_map(fn($i) => $i['total'] - $i['paid'], $dueCards));
    if ($total > 0) $add('soon', 'warn', 'Você possui ' . brl($total) . ' em despesas pendentes para os próximos sete dias.');
    $income = max($inc, (int)($b['expected_income'] ?? 0));
    if ($exp > 0 && $income > 0 && $exp > $income) $add('income', 'bad', 'Sua renda é insuficiente para cobrir as despesas previstas.');
    elseif ($b && $b['expense_limit'] > 0 && !$alert && $exp <= $b['expense_limit']) $add('ok', 'good', 'Você está dentro do planejamento mensal.');

    $hidden = array_column(rows('SELECT key FROM financez.notifications WHERE user_id=? AND month=? AND dismissed', [$uid, $month]), 'key');
    return array_values(array_filter($out, fn($i) => !in_array($i['key'], $hidden, true)));
}

function api_dashboard(int $uid): array {
    $month = month_param($_GET['month'] ?? null); $end = month_end($month);
    generate_recurring($uid, $end);
    $t = month_totals($uid, $month, $end);
    $accounts = accounts_with_balance($uid);
    $balance = 0; $available = 0;
    foreach ($accounts as $a) if (!$a['archived']) {
        $balance += $a['balance'];
        if (!in_array($a['type'], ['investment','emergency'], true)) $available += $a['balance'];
    }
    // Pendências acumuladas até o fim do mês selecionado.
    $pend = row("SELECT COALESCE(SUM(amount) FILTER (WHERE type='income'),0) AS inc, COALESCE(SUM(amount) FILTER (WHERE type='expense'),0) AS exp
        FROM financez.transactions WHERE user_id=? AND status='pending' AND card_id IS NULL AND date<=?", [$uid, $end]);
    $cardOpen = 0;
    foreach (invoices($uid) as $i) if ($i['due_date'] <= $end) $cardOpen += max(0, $i['total'] - $i['paid']);
    $committed = (int)$pend['exp'] + $cardOpen;
    $income = $t['received'] + $t['to_receive']; $expense = $t['paid'] + $t['pending'];
    return $t + [
        'balance' => $balance, 'forecast' => $balance + (int)$pend['inc'] - $committed,
        'available' => $available, 'committed' => $committed, 'savings' => $income - $expense,
        'used_percent' => $income > 0 ? (int)round($expense * 100 / $income) : null,
        'accounts' => $accounts, 'cards' => cards_summary($uid), 'planning' => budget_data($uid, $month),
        'goals' => goals_list($uid), 'insights' => insights($uid, $month),
        'recent' => array_slice(list_transactions(['month' => substr($month, 0, 7)], $uid)['items'], 0, 6),
    ];
}
function api_dismiss(array $d, int $uid): array {
    q('INSERT INTO financez.notifications(user_id,month,key,dismissed) VALUES (?,?,?,TRUE) ON CONFLICT (user_id,month,key) DO UPDATE SET dismissed=TRUE',
        [$uid, month_param($d['month'] ?? null), s($d, 'key', 60, true)]);
    return [];
}
