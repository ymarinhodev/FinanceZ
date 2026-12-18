<?php
/** Valida os campos comuns de um lançamento, sempre conferindo a posse. */
function tx_fields(array $d, int $uid, string $type): array {
    $cat = own('categories', $d['category_id'] ?? 0, $uid);
    if ($cat['kind'] !== $type) fail('Categoria incompatível com o lançamento.');
    $sub = null;
    if (!empty($d['subcategory_id'])) {
        $sc = own('subcategories', $d['subcategory_id'], $uid);
        if ($sc['category_id'] != $cat['id']) fail('Subcategoria não pertence à categoria.');
        $sub = (int)$sc['id'];
    }
    $channel = oneof(s($d, 'channel', 10) ?: 'na', ['physical','digital','na']);
    $platform = null;
    if ($channel !== 'na' && !empty($d['platform_id'])) {
        $platform = val('SELECT id FROM financez.purchase_platforms WHERE id=? AND channel=? AND (user_id IS NULL OR user_id=?)', [(int)$d['platform_id'], $channel, $uid]);
        if (!$platform) fail('Plataforma inválida.');
    }
    $method = null;
    if (!empty($d['payment_method_id'])) {
        $method = val('SELECT id FROM financez.payment_methods WHERE id=?', [(int)$d['payment_method_id']]);
        if (!$method) fail('Forma de pagamento inválida.');
    }
    $desc = s($d, 'description');
    return ['category_id' => (int)$cat['id'], 'subcategory_id' => $sub, 'channel' => $channel, 'platform_id' => $platform,
            'payment_method_id' => $method, 'description' => $desc !== '' ? $desc : $cat['name']];
}
function insert_row(string $table, array $data): int {
    $cols = implode(',', array_keys($data));
    $marks = implode(',', array_fill(0, count($data), '?'));
    return (int)val("INSERT INTO financez.$table($cols) VALUES ($marks) RETURNING id", array_values($data));
}
function update_row(string $table, int $id, int $uid, array $data): void {
    $set = implode(',', array_map(fn($c) => "$c=?", array_keys($data)));
    q("UPDATE financez.$table SET $set WHERE id=? AND user_id=?", [...array_values($data), $id, $uid]);
}

function create_card_purchase(array $d, int $uid): int {
    $card = own('credit_cards', $d['card_id'] ?? 0, $uid);
    $total = money($d, 'amount');
    $n = max(1, min(48, (int)($d['installments'] ?? 1)));
    if ($total < $n) fail('Valor menor que o número de parcelas.');
    $date = dt($d, 'date', date('Y-m-d'));
    $f = tx_fields($d, $uid, 'expense');
    $f['payment_method_id'] = (int)val("SELECT id FROM financez.payment_methods WHERE code='credit'");
    $group = insert_row('installments', ['user_id' => $uid, 'card_id' => (int)$card['id'], 'total' => $total, 'count' => $n, 'purchase_date' => $date]);
    $first = invoice_month($card, $date);
    $base = intdiv($total, $n); $rest = $total - $base * $n;
    for ($i = 0; $i < $n; $i++) {
        $invoice = ensure_invoice($card, add_months($first, $i));
        $last = insert_row('transactions', $f + ['user_id' => $uid, 'type' => 'expense', 'amount' => $base + ($i < $rest ? 1 : 0),
            'date' => add_months($date, $i), 'status' => 'pending', 'card_id' => (int)$card['id'], 'invoice_id' => $invoice,
            'installment_id' => $group, 'installment_no' => $i + 1]);
        refresh_invoice($invoice);
    }
    return $group;
}

function create_transaction(array $d, int $uid): array {
    $type = oneof(s($d, 'type', 10), ['expense','income']);
    if ($type === 'expense' && !empty($d['card_id'])) return ['id' => create_card_purchase($d, $uid)];
    $account = own('accounts', $d['account_id'] ?? 0, $uid);
    $f = tx_fields($d, $uid, $type);
    if ($f['payment_method_id'] && val("SELECT code FROM financez.payment_methods WHERE id=?", [$f['payment_method_id']]) === 'credit')
        fail('Para cartão de crédito, use "Compra no cartão".');
    return ['id' => insert_row('transactions', $f + ['user_id' => $uid, 'type' => $type, 'amount' => money($d, 'amount'),
        'date' => dt($d, 'date', date('Y-m-d')), 'status' => oneof(s($d, 'status', 7) ?: 'paid', ['paid','pending']), 'account_id' => (int)$account['id']])];
}

function edit_transaction(int $id, array $d, int $uid): void {
    $t = own('transactions', $id, $uid);
    if ($t['type'] === 'invoice_payment') fail('Pagamentos de fatura só podem ser excluídos.');
    $f = tx_fields($d, $uid, $t['type']);
    if (!$t['card_id']) {
        $account = own('accounts', $d['account_id'] ?? 0, $uid);
        update_row('transactions', $id, $uid, $f + ['amount' => money($d, 'amount'), 'date' => dt($d, 'date', $t['date']),
            'status' => oneof(s($d, 'status', 7) ?: $t['status'], ['paid','pending']), 'account_id' => (int)$account['id']]);
        return;
    }
    $f['payment_method_id'] = $t['payment_method_id'];
    $group = $t['installment_id'] ? own('installments', $t['installment_id'], $uid) : null;
    if ($group && $group['count'] > 1) {
        // Compra parcelada: a classificação vale para todas as parcelas.
        $set = implode(',', array_map(fn($c) => "$c=?", array_keys($f)));
        q("UPDATE financez.transactions SET $set WHERE installment_id=? AND user_id=?", [...array_values($f), (int)$group['id'], $uid]);
        return;
    }
    $amount = money($d, 'amount'); $date = dt($d, 'date', $t['date']);
    $card = own('credit_cards', $t['card_id'], $uid);
    $invoice = ensure_invoice($card, invoice_month($card, $date));
    update_row('transactions', $id, $uid, $f + ['amount' => $amount, 'date' => $date, 'invoice_id' => $invoice]);
    if ($group) update_row('installments', (int)$group['id'], $uid, ['total' => $amount, 'purchase_date' => $date]);
    refresh_invoice((int)$t['invoice_id']); refresh_invoice($invoice);
}

function delete_transaction(int $id, int $uid): void {
    $t = own('transactions', $id, $uid);
    if ($t['installment_id']) {
        $inv = rows('SELECT DISTINCT invoice_id FROM financez.transactions WHERE installment_id=? AND user_id=?', [(int)$t['installment_id'], $uid]);
        q('DELETE FROM financez.installments WHERE id=? AND user_id=?', [(int)$t['installment_id'], $uid]);
        foreach ($inv as $i) refresh_invoice((int)$i['invoice_id']);
    } else {
        q('DELETE FROM financez.transactions WHERE id=? AND user_id=?', [$id, $uid]);
        refresh_invoice($t['invoice_id'] ? (int)$t['invoice_id'] : null);
    }
}

function list_transactions(array $in, int $uid): array {
    $from = dt($in, 'from', month_param($in['month'] ?? null));
    $to = dt($in, 'to', month_end($from));
    generate_recurring($uid, $to);
    $where = 't.user_id=? AND t.date BETWEEN ? AND ?'; $p = [$uid, $from, $to];
    $type = s($in, 'type', 16);
    foreach (['category_id','account_id','card_id','platform_id','payment_method_id'] as $c)
        if (!empty($in[$c])) { $where .= " AND t.$c=?"; $p[] = (int)$in[$c]; }
    foreach (['status','channel'] as $c) if (s($in, $c, 10) !== '') { $where .= " AND t.$c=?"; $p[] = s($in, $c, 10); }
    $search = s($in, 'search', 80);
    if ($search !== '') { $where .= ' AND t.description ILIKE ?'; $p[] = '%' . addcslashes($search, '%_\\') . '%'; }
    if ($type !== '' && $type !== 'transfer') { $where .= ' AND t.type=?'; $p[] = $type; }
    $list = $type === 'transfer' ? [] : rows("SELECT t.*, c.name AS category, c.color, c.icon, sc.name AS subcategory,
        a.name AS account, cc.name AS card, pp.name AS platform, pm.name AS method, i.count AS installments
        FROM financez.transactions t
        LEFT JOIN financez.categories c ON c.id=t.category_id LEFT JOIN financez.subcategories sc ON sc.id=t.subcategory_id
        LEFT JOIN financez.accounts a ON a.id=t.account_id LEFT JOIN financez.credit_cards cc ON cc.id=t.card_id
        LEFT JOIN financez.purchase_platforms pp ON pp.id=t.platform_id LEFT JOIN financez.payment_methods pm ON pm.id=t.payment_method_id
        LEFT JOIN financez.installments i ON i.id=t.installment_id
        WHERE $where ORDER BY t.date DESC, t.id DESC LIMIT 2000", $p);
    // Transferências só entram quando não há filtro específico de lançamento.
    $filtered = array_filter(['category_id','card_id','platform_id','payment_method_id','status','channel'], fn($k) => !empty($in[$k]));
    if (($type === '' || $type === 'transfer') && !$filtered) {
        $w = 'x.user_id=? AND x.date BETWEEN ? AND ?'; $tp = [$uid, $from, $to];
        if (!empty($in['account_id'])) { $w .= ' AND (x.from_account_id=? OR x.to_account_id=?)'; array_push($tp, (int)$in['account_id'], (int)$in['account_id']); }
        if ($search !== '') { $w .= ' AND x.description ILIKE ?'; $tp[] = '%' . addcslashes($search, '%_\\') . '%'; }
        $transfers = rows("SELECT x.*, 'transfer' AS type, 'paid' AS status, f.name AS account, d.name AS to_account
            FROM financez.transfers x JOIN financez.accounts f ON f.id=x.from_account_id JOIN financez.accounts d ON d.id=x.to_account_id WHERE $w", $tp);
        $list = array_merge($list, $transfers);
        usort($list, fn($a, $b) => [$b['date'], $b['id']] <=> [$a['date'], $a['id']]);
    }
    return ['items' => $list, 'from' => $from, 'to' => $to];
}

function api_transactions(?int $id, string $action, array $d, int $uid, string $method): array {
    if ($method === 'GET') return list_transactions($_GET, $uid);
    return tx(function () use ($id, $action, $d, $uid, $method) {
        if ($method === 'POST' && !$id) return create_transaction($d, $uid);
        if ($method === 'PUT' && $id) { edit_transaction($id, $d, $uid); return []; }
        if ($method === 'DELETE' && $id) { delete_transaction($id, $uid); return []; }
        if ($method === 'POST' && $action === 'pay') {
            $t = own('transactions', $id, $uid);
            if ($t['type'] === 'invoice_payment' || $t['card_id']) fail('Compras no cartão são quitadas pelo pagamento da fatura.');
            q("UPDATE financez.transactions SET status=CASE WHEN status='paid' THEN 'pending' ELSE 'paid' END WHERE id=? AND user_id=?", [$id, $uid]);
            return [];
        }
        if ($method === 'POST' && $action === 'duplicate') {
            $t = own('transactions', $id, $uid);
            if ($t['type'] === 'invoice_payment') fail('Pagamento de fatura não pode ser duplicado.');
            if ($t['card_id']) {
                $g = $t['installment_id'] ? own('installments', $t['installment_id'], $uid) : null;
                create_card_purchase(['amount' => (int)($g['total'] ?? $t['amount']), 'installments' => $g['count'] ?? 1, 'date' => date('Y-m-d')] + $t, $uid);
            } else {
                $copy = array_diff_key($t, array_flip(['id','created_at','recurring_id','occurrence_date','installment_id','installment_no','invoice_id','card_id']));
                $copy['date'] = date('Y-m-d');
                insert_row('transactions', $copy);
            }
            return [];
        }
        fail('Rota não encontrada.', 404);
    });
}

function api_transfers(?int $id, array $d, int $uid, string $method): array {
    if ($method === 'DELETE' && $id) { own('transfers', $id, $uid); q('DELETE FROM financez.transfers WHERE id=? AND user_id=?', [$id, $uid]); return []; }
    if ($method !== 'POST' && $method !== 'PUT') fail('Método não permitido.', 405);
    $from = own('accounts', $d['from_account_id'] ?? 0, $uid);
    $to = own('accounts', $d['to_account_id'] ?? 0, $uid);
    if ($from['id'] == $to['id']) fail('Escolha contas diferentes.');
    $data = ['from_account_id' => (int)$from['id'], 'to_account_id' => (int)$to['id'], 'amount' => money($d, 'amount'),
             'date' => dt($d, 'date', date('Y-m-d')), 'description' => s($d, 'description')];
    if ($method === 'PUT') { own('transfers', $id, $uid); update_row('transfers', $id, $uid, $data); return []; }
    return ['id' => insert_row('transfers', $data + ['user_id' => $uid])];
}

function api_recurring(?int $id, array $d, int $uid, string $method): array {
    if ($method === 'GET') {
        return ['items' => rows('SELECT r.*, c.name AS category, c.color, c.icon FROM financez.recurring_transactions r
            LEFT JOIN financez.categories c ON c.id=r.category_id WHERE r.user_id=? ORDER BY r.active DESC, r.next_date', [$uid])];
    }
    if ($method === 'DELETE' && $id) {
        own('recurring_transactions', $id, $uid);
        tx(function () use ($id, $uid) {
            // Remove as ocorrências futuras ainda pendentes; o histórico permanece.
            $gone = rows("DELETE FROM financez.transactions WHERE recurring_id=? AND user_id=? AND status='pending' AND date>=? RETURNING invoice_id", [$id, $uid, date('Y-m-d')]);
            foreach ($gone as $g) refresh_invoice($g['invoice_id'] ? (int)$g['invoice_id'] : null);
            q('DELETE FROM financez.recurring_transactions WHERE id=? AND user_id=?', [$id, $uid]);
        });
        return [];
    }
    if ($method === 'POST' && $id) { // pausar / retomar
        $r = own('recurring_transactions', $id, $uid);
        $n = (int)$r['generated']; $next = $r['next_date'];
        if (!$r['active']) while ($next < date('Y-m-d')) $next = occurrence($r['start_date'], $r['frequency'], ++$n); // não cria atrasados
        update_row('recurring_transactions', $id, $uid, ['active' => !$r['active'], 'generated' => $n, 'next_date' => $next]);
        return [];
    }
    $type = oneof(s($d, 'type', 10), ['expense','income']);
    $card = $type === 'expense' && !empty($d['card_id']) ? (int)own('credit_cards', $d['card_id'], $uid)['id'] : null;
    $data = tx_fields($d, $uid, $type) + ['type' => $type, 'amount' => money($d, 'amount'), 'card_id' => $card,
        'account_id' => $card ? null : (int)own('accounts', $d['account_id'] ?? 0, $uid)['id'], 'end_date' => dt($d, 'end_date')];
    tx(function () use ($id, $d, $uid, $method, &$data) {
        if ($method === 'PUT' && $id) { // altera as próximas gerações
            own('recurring_transactions', $id, $uid);
            update_row('recurring_transactions', $id, $uid, $data);
        } elseif ($method === 'POST') {
            $start = dt($d, 'date', date('Y-m-d'));
            if ($start < add_months(date('Y-m-d'), -24)) fail('A data inicial pode ter no máximo 2 anos.');
            insert_row('recurring_transactions', $data + ['user_id' => $uid, 'frequency' => oneof(s($d, 'frequency', 12), FREQUENCIES), 'start_date' => $start, 'next_date' => $start]);
        } else fail('Método não permitido.', 405);
    });
    generate_recurring($uid, date('Y-m-t'));
    return [];
}
