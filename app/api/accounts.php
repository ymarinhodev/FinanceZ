<?php
function api_accounts(?int $id, array $d, int $uid, string $method): array {
    if ($method === 'GET') return ['items' => accounts_with_balance($uid)];
    if ($method === 'DELETE' && $id) {
        own('accounts', $id, $uid);
        $used = val('SELECT 1 FROM financez.transactions WHERE account_id=? UNION ALL SELECT 1 FROM financez.transfers WHERE from_account_id=? OR to_account_id=?
            UNION ALL SELECT 1 FROM financez.recurring_transactions WHERE account_id=? LIMIT 1', [$id, $id, $id, $id]);
        if ($used) fail('Esta conta tem movimentações. Arquive em vez de excluir.');
        q('DELETE FROM financez.accounts WHERE id=? AND user_id=?', [$id, $uid]);
        return [];
    }
    $data = ['name' => s($d, 'name', 80, true), 'type' => oneof(s($d, 'type', 20), ['wallet','checking','savings','digital','salary','investment','emergency']),
        'bank' => s($d, 'bank', 60) ?: 'Outros', 'color' => color($d), 'icon' => icon($d, 'landmark'),
        'initial_balance' => money($d, 'initial_balance', false, true), 'initial_date' => dt($d, 'initial_date', date('Y-m-d')), 'archived' => !empty($d['archived'])];
    if ($method === 'PUT' && $id) { own('accounts', $id, $uid); update_row('accounts', $id, $uid, $data); return []; }
    if ($method === 'POST') return ['id' => insert_row('accounts', $data + ['user_id' => $uid])];
    fail('Método não permitido.', 405);
}
