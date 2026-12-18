<?php
/** Sessão em cookie HttpOnly assinado (HMAC-SHA256), CSRF e limite de tentativas. */
const SESSION_TTL = 604800; // 7 dias

function secret(): string {
    $s = env('JWT_SECRET', '');
    if (strlen($s) < 32 || str_starts_with($s, 'SUBSTITUA')) throw new SetupError('JWT_SECRET ausente ou fraca (use 32 caracteres ou mais).');
    return $s;
}
function b64(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function sign(string $data): string { return b64(hash_hmac('sha256', $data, secret(), true)); }
function set_cookie(string $name, string $value, int $expires): void {
    setcookie($name, $value, ['expires' => $expires, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
        'secure' => env('COOKIE_SECURE', 'true') !== 'false']);
}
function start_session(array $user): void {
    $payload = b64(json_encode(['uid' => (int)$user['id'], 'v' => (int)$user['token_version'], 'exp' => time() + SESSION_TTL, 'n' => bin2hex(random_bytes(8))]));
    $token = $payload . '.' . sign($payload);
    set_cookie('fz_session', $token, time() + SESSION_TTL);
    $_COOKIE['fz_session'] = $token;
}
function end_session(): void { set_cookie('fz_session', '', 1); unset($_COOKIE['fz_session']); }

function current_user(): ?array {
    $t = $_COOKIE['fz_session'] ?? '';
    if (!is_string($t) || substr_count($t, '.') !== 1) return null;
    [$payload, $sig] = explode('.', $t);
    if (!hash_equals(sign($payload), $sig)) return null;
    $d = json_decode((string)base64_decode(strtr($payload, '-_', '+/')), true);
    if (!$d || ($d['exp'] ?? 0) < time()) return null;
    return row('SELECT id,name,email,role,token_version FROM financez.users WHERE id=? AND active AND token_version=?', [(int)$d['uid'], (int)$d['v']]);
}
/** Token CSRF ligado à sessão; sem sessão, ligado a um cookie aleatório. */
function csrf_token(): string {
    $base = $_COOKIE['fz_session'] ?? '';
    if ($base === '' || !current_user()) {
        $base = $_COOKIE['fz_anon'] ?? '';
        if (!is_string($base) || strlen($base) !== 32) {
            $base = bin2hex(random_bytes(16));
            set_cookie('fz_anon', $base, time() + 86400);
            $_COOKIE['fz_anon'] = $base;
        }
    }
    return sign('csrf|' . $base);
}
function csrf_valid(): bool {
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $base = current_user() ? $_COOKIE['fz_session'] : ($_COOKIE['fz_anon'] ?? '');
    return is_string($base) && $base !== '' && hash_equals(sign('csrf|' . $base), $sent);
}
function client_ip(): string {
    return trim(explode(',', $_SERVER['HTTP_X_REAL_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '')[0]);
}
function throttle(string $scope, string $id, int $max = 5): string {
    $key = $scope . ':' . substr(sign($id), 0, 40);
    q("DELETE FROM financez.login_attempts WHERE created_at < now() - interval '1 day'");
    if ((int)val("SELECT COUNT(*) FROM financez.login_attempts WHERE key=? AND created_at > now() - interval '15 minutes'", [$key]) >= $max)
        fail('Muitas tentativas. Aguarde 15 minutos.', 429);
    return $key;
}
function audit(?int $uid, string $action): void { q('INSERT INTO financez.audit_logs(user_id,action) VALUES (?,?)', [$uid, $action]); }
