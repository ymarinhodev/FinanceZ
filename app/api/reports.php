<?php
function api_reports(int $uid): array {
    $from = dt($_GET, 'from', date('Y-m-01'));
    $to = dt($_GET, 'to', date('Y-m-t'));
    if ($from > $to) fail('Período inválido.');
    generate_recurring($uid, $to);
    $filter = ''; $fp = [];
    foreach (['account_id','category_id','platform_id','payment_method_id'] as $c)
        if (!empty($_GET[$c])) { $filter .= " AND t.$c=?"; $fp[] = (int)$_GET[$c]; }
    $base = "FROM financez.transactions t
        LEFT JOIN financez.categories c ON c.id=t.category_id LEFT JOIN financez.accounts a ON a.id=t.account_id
        LEFT JOIN financez.credit_cards cc ON cc.id=t.card_id LEFT JOIN financez.purchase_platforms p ON p.id=t.platform_id
        LEFT JOIN financez.payment_methods m ON m.id=t.payment_method_id LEFT JOIN financez.purchase_channels ch ON ch.code=t.channel
        WHERE t.user_id=? AND t.date BETWEEN ? AND ? $filter";
    $params = [$uid, $from, $to, ...$fp];
    $group = fn(string $label, string $type) => rows("SELECT $label AS label, SUM(t.amount)::bigint AS value, MIN(c.color) AS color $base AND t.type='$type' GROUP BY 1 ORDER BY 2 DESC", $params);
    $series = [];
    foreach (['day','week','month','year'] as $u)
        $series[$u] = rows("SELECT date_trunc('$u', t.date)::date AS label, SUM(t.amount)::bigint AS value $base AND t.type='expense' GROUP BY 1 ORDER BY 1", $params);
    $flow = rows("SELECT to_char(t.date,'YYYY-MM') AS label,
        COALESCE(SUM(t.amount) FILTER (WHERE t.type='income'),0)::bigint AS income,
        COALESCE(SUM(t.amount) FILTER (WHERE t.type='expense'),0)::bigint AS expense $base GROUP BY 1 ORDER BY 1", $params);
    // Fluxo anual do ano final do período.
    $year = substr($to, 0, 4);
    $annual = rows("SELECT to_char(t.date,'YYYY-MM') AS label,
        COALESCE(SUM(t.amount) FILTER (WHERE t.type='income'),0)::bigint AS income,
        COALESCE(SUM(t.amount) FILTER (WHERE t.type='expense'),0)::bigint AS expense $base GROUP BY 1 ORDER BY 1",
        [$uid, "$year-01-01", "$year-12-31", ...$fp]);

    // Evolução do saldo (movimentos efetivados em contas; filtro de conta opcional).
    $acc = !empty($_GET['account_id']) ? (int)$_GET['account_id'] : 0;
    $initial = 0;
    $moves = "WITH m AS (
        SELECT t.date, t.account_id, CASE WHEN t.type='income' THEN t.amount ELSE -t.amount END AS v FROM financez.transactions t
          WHERE t.user_id=? AND t.card_id IS NULL AND t.status='paid'
        UNION ALL SELECT date, to_account_id, amount FROM financez.transfers WHERE user_id=?
        UNION ALL SELECT date, from_account_id, -amount FROM financez.transfers WHERE user_id=?
        UNION ALL SELECT initial_date, id, initial_balance FROM financez.accounts WHERE user_id=?)
      SELECT m.date, SUM(m.v)::bigint AS v FROM m JOIN financez.accounts a ON a.id=m.account_id
      WHERE NOT a.archived AND (?=0 OR a.id=?) AND m.date>=a.initial_date AND m.date<=? GROUP BY m.date ORDER BY m.date";
    $running = $initial; $balance = [];
    foreach (rows($moves, [$uid, $uid, $uid, $uid, $acc, $acc, $to]) as $r) {
        if ($r['date'] < $from) { $running += $r['v']; continue; }
        if (!$balance && $r['date'] > $from) $balance[] = ['label' => $from, 'value' => $running];
        $running += $r['v'];
        $balance[] = ['label' => $r['date'], 'value' => $running];
    }
    if ($balance) { if (end($balance)['label'] < $to) $balance[] = ['label' => $to, 'value' => $running]; }
    elseif ($running !== 0) $balance = [['label' => $from, 'value' => $running], ['label' => $to, 'value' => $running]];

    $budget = rows("SELECT c.name AS label, SUM(bc.amount)::bigint AS planned,
        COALESCE((SELECT SUM(t.amount) FROM financez.transactions t WHERE t.user_id=? AND t.category_id=c.id AND t.type='expense' AND t.date BETWEEN ? AND ?),0)::bigint AS spent
        FROM financez.budgets b JOIN financez.budget_categories bc ON bc.budget_id=b.id JOIN financez.categories c ON c.id=bc.category_id
        WHERE b.user_id=? AND b.month BETWEEN date_trunc('month', ?::date) AND ? GROUP BY c.id, c.name", [$uid, $from, $to, $uid, $from, $to]);

    return [
        'from' => $from, 'to' => $to,
        'expense_category' => $group('c.name', 'expense'),
        'income_category' => $group('c.name', 'income'),
        'expense_account' => $group("COALESCE(a.name, 'Cartão ' || cc.name)", 'expense'),
        'expense_platform' => $group("COALESCE(p.name, 'Sem plataforma')", 'expense'),
        'expense_channel' => $group('ch.name', 'expense'),
        'expense_method' => $group("COALESCE(m.name, 'Não informado')", 'expense'),
        'series' => $series, 'balance' => $balance, 'flow' => $flow, 'annual' => $annual, 'year' => $year, 'budget' => $budget,
    ];
}
