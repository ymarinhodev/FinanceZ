<?php
header('Content-Type: text/html; charset=utf-8'); ?>
<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="/src/css/app.css"><link rel="stylesheet" href="/src/css/login.css"><title>Configuração necessária</title></head>
<body class="auth"><main class="auth-card"><h1>Configuração necessária</h1>
<p><?= htmlspecialchars($e->getMessage()) ?></p>
<p>Na Vercel, abra Settings → Environment Variables, ajuste o valor e faça um novo deploy (Redeploy).</p></main></body></html>
