<?php
function api_categories(?int $id, string $action, array $d, int $uid, string $method): array {
    if ($method === 'POST' && $action === 'move') {
        $c = own('categories', $id, $uid);
        $list = array_column(rows('SELECT id FROM financez.categories WHERE user_id=? AND kind=? ORDER BY sort,id', [$uid, $c['kind']]), 'id');
        $i = array_search($c['id'], $list); $j = $i + ((int)($d['dir'] ?? 0) < 0 ? -1 : 1);
        if (isset($list[$j])) [$list[$i], $list[$j]] = [$list[$j], $list[$i]];
        tx(function () use ($list, $uid) { foreach ($list as $n => $cid) update_row('categories', (int)$cid, $uid, ['sort' => $n]); });
        return [];
    }
    if ($method === 'DELETE' && $id) fail('Categorias são arquivadas, não excluídas.');
    if ($method === 'PUT' && $id) $old = own('categories', $id, $uid);
    $data = ['name' => s($d, 'name', 60, true), 'color' => color($d), 'icon' => icon($d, 'tag'),
        'bucket' => oneof(s($d, 'bucket', 5) ?: 'want', ['need','want']), 'archived' => !empty($d['archived'])];
    if ($method === 'PUT' && $id) { update_row('categories', $id, $uid, $data); return []; }
    if ($method === 'POST') {
        $kind = oneof(s($d, 'kind', 7), ['expense','income']);
        $sort = (int)val('SELECT COALESCE(MAX(sort),0)+1 FROM financez.categories WHERE user_id=? AND kind=?', [$uid, $kind]);
        return ['id' => insert_row('categories', $data + ['user_id' => $uid, 'kind' => $kind, 'sort' => $sort])];
    }
    fail('Método não permitido.', 405);
}
function api_subcategories(?int $id, array $d, int $uid, string $method): array {
    $name = s($d, 'name', 60, true);
    if ($method === 'PUT' && $id) {
        own('subcategories', $id, $uid);
        update_row('subcategories', $id, $uid, ['name' => $name, 'archived' => !empty($d['archived'])]);
        return [];
    }
    if ($method === 'POST') {
        $c = own('categories', $d['category_id'] ?? 0, $uid);
        $sort = (int)val('SELECT COALESCE(MAX(sort),0)+1 FROM financez.subcategories WHERE category_id=?', [(int)$c['id']]);
        return ['id' => insert_row('subcategories', ['user_id' => $uid, 'category_id' => (int)$c['id'], 'name' => $name, 'sort' => $sort])];
    }
    fail('Método não permitido.', 405);
}
function api_platforms(array $d, int $uid, string $method): array {
    if ($method !== 'POST') fail('Método não permitido.', 405);
    return ['id' => insert_row('purchase_platforms', ['user_id' => $uid, 'channel' => oneof(s($d, 'channel', 10), ['physical','digital']), 'name' => s($d, 'name', 60, true)])];
}
/** Dados de apoio dos formulários. */
function api_meta(array $user): array {
    $uid = (int)$user['id'];
    generate_recurring($uid, date('Y-m-t'));
    return [
        'user' => ['id' => $uid, 'name' => $user['name'], 'email' => $user['email'], 'role' => $user['role']],
        'settings' => row('SELECT theme, hide_values FROM financez.user_settings WHERE user_id=?', [$uid]),
        'categories' => rows('SELECT * FROM financez.categories WHERE user_id=? ORDER BY sort,id', [$uid]),
        'subcategories' => rows('SELECT * FROM financez.subcategories WHERE user_id=? ORDER BY sort,id', [$uid]),
        'platforms' => rows('SELECT id,channel,name FROM financez.purchase_platforms WHERE user_id IS NULL OR user_id=? ORDER BY id', [$uid]),
        'methods' => rows('SELECT * FROM financez.payment_methods ORDER BY id'),
        'accounts' => accounts_with_balance($uid),
        'cards' => cards_summary($uid),
        'recent' => array_column(rows("SELECT amount FROM financez.transactions WHERE user_id=? AND type<>'invoice_payment' GROUP BY amount ORDER BY MAX(id) DESC LIMIT 5", [$uid]), 'amount'),
        'today' => date('Y-m-d'),
    ];
}
