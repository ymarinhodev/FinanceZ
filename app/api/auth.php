<?php
function password_ok(string $p): string {
    if (strlen($p) < 8 || strlen($p) > 72) fail('A senha deve ter de 8 a 72 caracteres.');
    return $p;
}
function create_user(array $d, string $role): array {
    $name = s($d, 'name', 100, true);
    $email = mb_strtolower(s($d, 'email', 190, true));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail('E-mail inválido.');
    $hash = password_hash(password_ok((string)($d['password'] ?? '')), PASSWORD_DEFAULT);
    $id = val('INSERT INTO financez.users(name,email,password_hash,role) VALUES (?,?,?,?) ON CONFLICT (email) DO NOTHING RETURNING id', [$name, $email, $hash, $role]);
    if (!$id) fail('Este e-mail já está cadastrado.', 409);
    seed_user((int)$id);
    audit((int)$id, 'register');
    return ['id' => (int)$id, 'token_version' => 1];
}
function installed(): bool { return (bool)val("SELECT 1 FROM financez.system_state WHERE key='installed'"); }

function api_public(string $res, array $d): ?array {
    if ($res === 'install') {
        if (installed()) fail('A instalação já foi concluída.', 403);
        $key = throttle('install', client_ip());
        $expected = env('INSTALL_TOKEN', '');
        if (strlen($expected) < 12 || str_starts_with($expected, 'SUBSTITUA')) fail('Configure INSTALL_TOKEN (12 caracteres ou mais) na Vercel.', 500);
        if (!hash_equals($expected, (string)($d['token'] ?? ''))) { q('INSERT INTO financez.login_attempts(key) VALUES (?)', [$key]); fail('Token de instalação incorreto.', 403); }
        tx(function () use ($d) {
            if (!q("INSERT INTO financez.system_state(key,value) VALUES ('installed','1') ON CONFLICT DO NOTHING")->rowCount()) fail('A instalação já foi concluída.', 403);
            create_user($d, 'admin');
        });
        return ['redirect' => '/'];
    }
    if (!installed()) fail('Sistema ainda não instalado.', 403);
    if ($res === 'register') {
        $key = throttle('register', client_ip(), 10);
        q('INSERT INTO financez.login_attempts(key) VALUES (?)', [$key]);
        start_session(tx(fn() => create_user($d, 'user')));
        return ['redirect' => '/home'];
    }
    if ($res === 'login') {
        $email = mb_strtolower(s($d, 'email', 190, true));
        $key = throttle('login', $email . '|' . client_ip());
        throttle('loginip', client_ip(), 30);
        $u = row('SELECT * FROM financez.users WHERE email=?', [$email]);
        $dummy = '$2y$10$abcdefghijklmnopqrstuu6Lw1Wm1xJZ0mJtq3sQvKc8n4m9qP1e2';
        $ok = password_verify((string)($d['password'] ?? ''), $u['password_hash'] ?? $dummy);
        if (!$u || !$ok || !$u['active']) {
            q('INSERT INTO financez.login_attempts(key) VALUES (?),(?)', [$key, 'loginip:' . substr(sign(client_ip()), 0, 40)]);
            fail('E-mail ou senha inválidos.', 401);
        }
        q('DELETE FROM financez.login_attempts WHERE key=?', [$key]);
        start_session($u);
        audit((int)$u['id'], 'login');
        return ['redirect' => '/home'];
    }
    return null;
}

function api_account_self(string $res, array $d, array $user, string $method): array {
    $uid = (int)$user['id'];
    if ($res === 'logout' && $method === 'POST') { q('UPDATE financez.users SET token_version=token_version+1 WHERE id=?', [$uid]); end_session(); audit($uid, 'logout'); return ['redirect' => '/']; }
    if ($res === 'profile' && $method === 'PUT') {
        q('UPDATE financez.users SET name=? WHERE id=?', [s($d, 'name', 100, true), $uid]);
        return [];
    }
    if ($res === 'password' && $method === 'POST') {
        $key = throttle('password', (string)$uid);
        if (!password_verify((string)($d['current'] ?? ''), val('SELECT password_hash FROM financez.users WHERE id=?', [$uid]))) {
            q('INSERT INTO financez.login_attempts(key) VALUES (?)', [$key]);
            fail('Senha atual incorreta.');
        }
        $hash = password_hash(password_ok((string)($d['password'] ?? '')), PASSWORD_DEFAULT);
        $v = val('UPDATE financez.users SET password_hash=?, token_version=token_version+1 WHERE id=? RETURNING token_version', [$hash, $uid]);
        start_session(['id' => $uid, 'token_version' => $v]);
        audit($uid, 'password_change');
        return ['reload' => true];
    }
    if ($res === 'settings' && $method === 'PUT') {
        if (isset($d['theme'])) q('UPDATE financez.user_settings SET theme=? WHERE user_id=?', [oneof((string)$d['theme'], ['dark','light']), $uid]);
        if (isset($d['hide_values'])) q('UPDATE financez.user_settings SET hide_values=? WHERE user_id=?', [(bool)$d['hide_values'], $uid]);
        return [];
    }
    fail('Rota não encontrada.', 404);
}

/** Administração: somente dados cadastrais, nunca dados financeiros. */
function api_admin(?int $id, array $d, array $user, string $method): array {
    if ($user['role'] !== 'admin') fail('Acesso restrito ao administrador.', 403);
    if ($method === 'GET') return ['users' => rows('SELECT id,name,email,role,active,created_at::date AS created FROM financez.users ORDER BY id')];
    if (!$id || $id === (int)$user['id']) fail('Não é possível alterar a própria conta aqui.');
    if ($method === 'PUT') q('UPDATE financez.users SET active=?, token_version=token_version+1 WHERE id=?', [!empty($d['active']), $id]);
    elseif ($method === 'DELETE') tx(function () use ($id) {
        // Remove primeiro o que referencia contas e categorias.
        foreach (['transactions','transfers','recurring_transactions'] as $t) q("DELETE FROM financez.$t WHERE user_id=?", [$id]);
        q('DELETE FROM financez.users WHERE id=?', [$id]);
    });
    else fail('Método não permitido.', 405);
    audit((int)$user['id'], "admin_{$method}_user_$id");
    return [];
}
