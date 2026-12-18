<?php
/** Em produção usa as variáveis da Vercel; .env é opcional (uso local) e nunca sobrescreve. */
function env(string $key, ?string $default = null): ?string {
    $v = getenv($key);
    if ($v === false) $v = $_ENV[$key] ?? $_SERVER[$key] ?? null;
    return ($v === null || $v === '') ? $default : (string)$v;
}
(function () {
    $file = __DIR__ . '/../.env';
    if (!is_readable($file)) return;
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if ($line[0] === '#' || !str_contains($line, '=')) continue;
        [$k, $v] = array_map('trim', explode('=', $line, 2));
        if (env($k) === null) putenv($k . '=' . trim($v, "\"'"));
    }
})();
date_default_timezone_set(env('APP_TIMEZONE', 'America/Sao_Paulo'));
