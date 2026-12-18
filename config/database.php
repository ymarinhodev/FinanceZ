<?php
/** Conexão PDO com PostgreSQL (Neon). Todas as consultas usam o esquema "financez" explicitamente. */
function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $url = env('DATABASE_URL');
    $p = $url ? parse_url($url) : false;
    if (!$p || empty($p['host']) || empty($p['path'])) throw new SetupError('DATABASE_URL ausente ou inválida.');
    parse_str($p['query'] ?? '', $q);
    $ssl = preg_replace('/[^a-z\-]/', '', $q['sslmode'] ?? 'require');
    $dsn = sprintf('pgsql:host=%s;port=%d;dbname=%s;sslmode=%s;connect_timeout=15',
        $p['host'], $p['port'] ?? 5432, rawurldecode(ltrim($p['path'], '/')), $ssl);
    $user = rawurldecode($p['user'] ?? ''); $pass = rawurldecode($p['pass'] ?? '');
    $opts = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::PGSQL_ATTR_DISABLE_PREPARES => true, // compatível com o pooler da Neon
    ];
    try {
        $pdo = new PDO($dsn, $user, $pass, $opts);
    } catch (PDOException $e) {
        // Clientes libpq sem SNI precisam informar o endpoint da Neon.
        if (str_contains($e->getMessage(), 'Endpoint ID')) {
            $endpoint = str_replace('-pooler', '', explode('.', $p['host'])[0]);
            $pdo = new PDO($dsn . ";options='endpoint=$endpoint'", $user, $pass, $opts);
        } else {
            error_log('FinanceZ: falha de conexão com o banco (código ' . $e->getCode() . ')');
            throw new SetupError('Não foi possível conectar ao banco. Confira a DATABASE_URL.');
        }
    }
    return $pdo;
}
class SetupError extends RuntimeException {}

function q(string $sql, array $params = []): PDOStatement {
    $st = db()->prepare($sql);
    foreach (array_values($params) as $i => $v) {
        $st->bindValue($i + 1, $v, is_int($v) ? PDO::PARAM_INT : (is_bool($v) ? PDO::PARAM_BOOL : ($v === null ? PDO::PARAM_NULL : PDO::PARAM_STR)));
    }
    $st->execute();
    return $st;
}
function rows(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function row(string $sql, array $p = []): ?array { return q($sql, $p)->fetch() ?: null; }
function val(string $sql, array $p = []) { $v = q($sql, $p)->fetchColumn(); return $v === false ? null : $v; }
function tx(callable $fn) {
    $pdo = db();
    if ($pdo->inTransaction()) return $fn();
    $pdo->beginTransaction();
    try { $r = $fn(); $pdo->commit(); return $r; }
    catch (Throwable $e) { $pdo->rollBack(); throw $e; }
}
