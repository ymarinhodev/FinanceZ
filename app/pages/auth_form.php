<?php
/** @var string $mode  login | register | install */
$titles = ['login' => ['Entrar', 'Entrar'], 'register' => ['Criar conta', 'Cadastrar'], 'install' => ['Instalação inicial', 'Criar administrador']];
[$title, $button] = $titles[$mode];
page_head($title, ['app', 'login']); ?>
<body class="auth">
<main class="auth-card">
  <img src="/assets/icons/icon-192.png" alt="" width="72" height="72">
  <h1><?= e(env('APP_NAME', 'FinanceZ')) ?></h1>
  <p><?= $mode === 'install' ? 'Crie a conta do administrador usando o token de instalação.' : 'Seu dinheiro organizado, no seu bolso.' ?></p>
  <form data-auth="<?= $mode ?>" method="post" action="/api/<?= $mode ?>">
    <?php if ($mode === 'install'): ?><label>Token de instalação<input name="token" type="password" required autocomplete="off"></label><?php endif; ?>
    <?php if ($mode !== 'login'): ?><label>Nome<input name="name" required maxlength="100" autocomplete="name"></label><?php endif; ?>
    <label>E-mail<input name="email" type="email" required maxlength="190" autocomplete="email"></label>
    <label>Senha<input name="password" type="password" required <?= $mode === 'login' ? 'autocomplete="current-password"' : 'minlength="8" maxlength="72" autocomplete="new-password"' ?>></label>
    <div class="form-error" role="alert"></div>
    <button class="btn primary" type="submit"><?= $button ?></button>
  </form>
  <?php if ($mode === 'login'): ?><a href="/register">Criar uma conta</a><?php elseif ($mode === 'register'): ?><a href="/">Já tenho conta</a><?php endif; ?>
</main>
<script src="/src/js/login.js"></script>
</body></html>
