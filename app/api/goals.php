<?php
function goals_list(int $uid): array {
    $list = rows('SELECT g.*, COALESCE((SELECT SUM(amount) FROM financez.goal_contributions WHERE goal_id=g.id),0)::bigint AS saved
        FROM financez.financial_goals g WHERE g.user_id=? ORDER BY g.deadline NULLS LAST, g.id', [$uid]);
    foreach ($list as &$g) {
        $rest = max(0, $g['target'] - $g['saved']);
        $months = 1;
        if ($g['deadline']) {
            [$y, $m] = array_map('intval', explode('-', $g['deadline']));
            $months = max(1, ($y - (int)date('Y')) * 12 + $m - (int)date('n') + 1); // inclui o mês atual
        }
        $g['percent'] = min(100, (int)floor($g['saved'] * 100 / $g['target']));
        $g['monthly'] = $g['deadline'] ? (int)ceil($rest / $months) : null;
    }
    return $list;
}
function api_goals(?int $id, string $action, array $d, int $uid, string $method): array {
    if ($method === 'GET') return ['items' => goals_list($uid)];
    if ($method === 'POST' && $action === 'contribute') {
        return tx(function () use ($id, $d, $uid) {
            own('financial_goals', $id, $uid);
            q('SELECT 1 FROM financez.financial_goals WHERE id=? FOR UPDATE', [$id]);
            $amount = money($d, 'amount', false, true);
            if ($amount === 0) fail('Informe um valor.');
            $saved = (int)val('SELECT COALESCE(SUM(amount),0) FROM financez.goal_contributions WHERE goal_id=?', [$id]);
            if ($saved + $amount < 0) fail('A retirada é maior que o valor acumulado.');
            insert_row('goal_contributions', ['user_id' => $uid, 'goal_id' => $id, 'amount' => $amount, 'date' => dt($d, 'date', date('Y-m-d'))]);
            return [];
        });
    }
    if ($method === 'DELETE' && $id) { own('financial_goals', $id, $uid); q('DELETE FROM financez.financial_goals WHERE id=? AND user_id=?', [$id, $uid]); return []; }
    $data = ['name' => s($d, 'name', 80, true), 'target' => money($d, 'target'), 'deadline' => dt($d, 'deadline'), 'icon' => icon($d, 'target'), 'color' => color($d)];
    if ($method === 'PUT' && $id) { own('financial_goals', $id, $uid); update_row('financial_goals', $id, $uid, $data); return []; }
    if ($method === 'POST') return ['id' => insert_row('financial_goals', $data + ['user_id' => $uid])];
    fail('Método não permitido.', 405);
}
