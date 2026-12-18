<?php
function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
function page_head(string $title, array $css, string $theme = 'dark'): void {
    $app = e(env('APP_NAME', 'FinanceZ'));
    header('Content-Type: text/html; charset=utf-8'); ?>
<!doctype html>
<html lang="pt-BR" data-theme="<?= e($theme) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf" content="<?= e(csrf_token()) ?>">
<meta name="theme-color" content="#15151A">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="<?= $app ?>">
<link rel="manifest" href="/manifest.json">
<link rel="icon" href="/assets/icons/icon-192.png">
<link rel="apple-touch-icon" href="/assets/icons/apple-touch-icon.png">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
<?php foreach ($css as $c): ?><link rel="stylesheet" href="/src/css/<?= $c ?>.css">
<?php endforeach; ?><title><?= e($title) ?> · <?= $app ?></title>
</head>
<?php }
