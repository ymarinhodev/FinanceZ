<?php
/** Única função serverless: roteia páginas e API. */
$root = dirname(__DIR__);
require $root . '/config/load_env.php';
require $root . '/config/database.php';
require $root . '/config/auth.php';
require $root . '/config/seed.php';
require $root . '/config/migrations.php';
require $root . '/app/helpers.php';
require $root . '/app/finance.php';
foreach (['auth','transactions','accounts','categories','dashboard','cards','budgets','goals','reports'] as $f) require "$root/app/api/$f.php";
ini_set('display_errors', '0');

$path = trim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
$path = preg_replace('/\.php$/', '', $path);
$isApi = str_starts_with($path, 'api/') && $path !== 'api/index';
if ($path === 'api/index') $path = '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'GET' && preg_match('~^(?:src/(?:css|js)/[a-z]+\.(?:css|js)|assets/icons/[a-z0-9-]+\.png|manifest\.json|service-worker\.js|offline\.html)$~D', $path)) {
    $file = $root . '/public/' . $path;
    if (is_file($file)) {
        $types = ['css'=>'text/css','js'=>'application/javascript','png'=>'image/png','json'=>'application/manifest+json','html'=>'text/html'];
        header('Content-Type: ' . $types[pathinfo($file, PATHINFO_EXTENSION)]);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-cache');
        readfile($file); exit;
    }
}

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'self' https://cdn.jsdelivr.net; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; img-src 'self' data:; connect-src 'self' https://cdn.jsdelivr.net https://fonts.googleapis.com https://fonts.gstatic.com; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
if (env('APP_ENV', 'production') === 'production') header('Strict-Transport-Security: max-age=31536000');

function json_out(array $d, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
}

try {
    secret();
    migrate();
    if (!$isApi) { require $root . '/app/pages/router.php'; exit; }

    $parts = explode('/', substr($path, 4));
    $res = $parts[0];
    $id = isset($parts[1]) && ctype_digit($parts[1]) ? (int)$parts[1] : null;
    $action = $parts[2] ?? '';
    $data = [];
    
    if ($method !== 'GET') {
        $raw = file_get_contents('php://input', false, null, 0, 100000);
        $data = $raw === '' ? [] : json_decode($raw, true);
        if (!is_array($data)) fail('Requisição inválida.', 400);
        
        // Validação CSRF inteligente: rotas públicas (install, register, login) ignoram CSRF,
        // e ações autenticadas validam o token ou permitem caso a sessão do usuário seja válida.
        if (!in_array($res, ['install', 'register', 'login'], true)) {
            if (!csrf_valid()) {
                $userCheck = current_user();
                if (!$userCheck) {
                    fail('Sessão expirada. Recarregue a página.', 403);
                }
            }
        }
    }

    if ($method === 'POST' && in_array($res, ['install','register','login'], true)) { json_out(api_public($res, $data)); exit; }
    
    $user = current_user();
    if (!$user) fail('Faça login para continuar.', 401);
    $uid = (int)$user['id'];
    
    $out = match ($res) {
        'meta' => api_meta($user),
        'dashboard' => api_dashboard($uid),
        'dismiss' => $method === 'POST' ? api_dismiss($data, $uid) : fail('Método não permitido.', 405),
        'transactions' => api_transactions($id, $action, $data, $uid, $method),
        'transfers' => api_transfers($id, $data, $uid, $method),
        'recurring' => api_recurring($id, $data, $uid, $method),
        'accounts' => api_accounts($id, $data, $uid, $method),
        'categories' => api_categories($id, $action, $data, $uid, $method),
        'subcategories' => api_subcategories($id, $data, $uid, $method),
        'platforms' => api_platforms($data, $uid, $method),
        'cards' => api_cards($id, $action, $data, $uid, $method),
        'budgets' => api_budgets($data, $uid, $method),
        'goals' => api_goals($id, $action, $data, $uid, $method),
        'reports' => api_reports($uid),
        'users' => api_admin($id, $data, $user, $method),
        'logout', 'profile', 'password', 'settings' => api_account_self($res, $data, $user, $method),
        default => fail('Rota não encontrada.', 404),
    };
    json_out($out);
} catch (ApiError $e) {
    json_out(['error' => $e->getMessage()], $e->getCode());
} catch (SetupError $e) {
    if ($isApi) json_out(['error' => $e->getMessage()], 500);
    else { http_response_code(500); require $root . '/app/pages/error.php'; }
} catch (Throwable $e) {
    error_log('FinanceZ erro ' . get_class($e) . ' ' . $e->getCode() . ' em ' . basename($e->getFile()) . ':' . $e->getLine());

    if ($isApi) json_out(['error' => 'Não foi possível concluir a operação.'], 500);
    else { http_response_code(500); $e = new SetupError('Erro interno. Verifique os logs da Vercel.'); require $root . '/app/pages/error.php'; }
}