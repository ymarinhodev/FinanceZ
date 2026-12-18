<?php
function budget_data(int $uid, string $month): array {
    $b = row('SELECT * FROM financez.budgets WHERE user_id=? AND month=?', [$uid, $month]);
    $limits = $b ? rows('SELECT category_id, amount FROM financez.budget_categories WHERE budget_id=?', [(int)$b['id']]) : [];
    $spent = rows("SELECT c.id AS category_id, c.name, c.color, c.icon, c.bucket, SUM(t.amount)::bigint AS amount
        FROM financez.transactions t JOIN financez.categories c ON c.id=t.category_id
        WHERE t.user_id=? AND t.type='expense' AND t.date BETWEEN ? AND ? GROUP BY c.id", [$uid, $month, month_end($month)]);
    $income = (int)val("SELECT COALESCE(SUM(amount),0) FROM financez.transactions WHERE user_id=? AND type='income' AND date BETWEEN ? AND ?", [$uid, $month, month_end($month)]);
    return ['budget' => $b, 'limits' => $limits, 'spent' => $spent, 'income' => $income];
}
function api_budgets(array $d, int $uid, string $method): array {
    if ($method === 'GET') {
        $month = month_param($_GET['month'] ?? null);
        generate_recurring($uid, month_end($month));
        $out = budget_data($uid, $month);
        $out['previous'] = val('SELECT 1 FROM financez.budgets WHERE user_id=? AND month<?', [$uid, $month]) ? true : false;
        return $out;
    }
    $month = month_param($d['month'] ?? null);
    return tx(function () use ($d, $uid, $month, $method) {
        if ($method === 'POST') { // copiar o planejamento anterior
            $prev = row('SELECT * FROM financez.budgets WHERE user_id=? AND month<? ORDER BY month DESC LIMIT 1', [$uid, $month]);
            if (!$prev) fail('Não há planejamento anterior.');
            $d = $prev;
            $d['categories'] = rows('SELECT category_id, amount FROM financez.budget_categories WHERE budget_id=?', [(int)$prev['id']]);
        } elseif ($method !== 'PUT') fail('Método não permitido.', 405);
        $pct = [];
        foreach (['pct_needs','pct_wants','pct_savings'] as $k) $pct[$k] = max(0, min(100, (int)($d[$k] ?? 0)));
        if (array_sum($pct) !== 100) fail('Os percentuais devem somar 100%.');
        $v = ['expected_income' => money($d, 'expected_income', false), 'expense_limit' => money($d, 'expense_limit', false),
              'savings' => money($d, 'savings', false), 'reserve' => money($d, 'reserve', false)] + $pct;
        $id = (int)val('INSERT INTO financez.budgets(user_id,month) VALUES (?,?) ON CONFLICT (user_id,month) DO UPDATE SET month=EXCLUDED.month RETURNING id', [$uid, $month]);
        update_row('budgets', $id, $uid, $v);
        q('DELETE FROM financez.budget_categories WHERE budget_id=?', [$id]);
        foreach ((array)($d['categories'] ?? []) as $c) {
            if (!is_array($c) || (int)($c['amount'] ?? 0) <= 0) continue;
            $cat = own('categories', $c['category_id'] ?? 0, $uid);
            q('INSERT INTO financez.budget_categories(budget_id,category_id,amount) VALUES (?,?,?) ON CONFLICT DO NOTHING', [$id, (int)$cat['id'], money($c, 'amount')]);
        }
        return [];
    });
}
