<?php
require __DIR__ . '/layout.php';
$isInstalled = installed();
$user = current_user();
$go = function (string $to) { header('Location: ' . $to, true, 302); exit; };
if (!$isInstalled && $path !== 'install') $go('/install');
if ($isInstalled && $path === 'install') $go('/');
switch ($path) {
    case '': case 'index': if ($user) $go('/home'); require __DIR__ . '/index.php'; break;
    case 'register': if ($user) $go('/home'); require __DIR__ . '/register.php'; break;
    case 'install': require __DIR__ . '/install.php'; break;
    case 'home': if (!$user) $go('/'); require __DIR__ . '/home.php'; break;
    default: $go('/');
}
