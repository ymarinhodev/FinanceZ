<?php
$settings = row('SELECT theme FROM financez.user_settings WHERE user_id=?', [(int)$user['id']]);
page_head('Início', ['app', 'responsive'], $settings['theme'] ?? 'dark');
$nav = [['inicio','house','Início'],['transacoes','arrow-left-right','Transações'],['planejamento','chart-pie','Planejamento'],['graficos','chart-column','Gráficos'],['contas','landmark','Contas'],['cartoes','credit-card','Cartões de crédito'],['categorias','tags','Categorias'],['metas','target','Metas financeiras'],['recorrentes','repeat','Despesas recorrentes'],['relatorios','file-text','Relatórios'],['configuracoes','settings','Configurações'],['perfil','user','Perfil']];
?>
<body>
<div id="offline" hidden>Sem conexão. É preciso estar online para sincronizar os dados.</div>
<aside class="sidebar">
  <div class="brand"><img src="/assets/icons/icon-192.png" alt="" width="34" height="34">FinanceZ</div>
  <button class="btn primary" data-act="quick"><i data-lucide="plus"></i>Adicionar</button>
  <nav><?php foreach ($nav as [$r, $i, $l]): ?><a href="#<?= $r ?>" data-route="<?= $r ?>"><i data-lucide="<?= $i ?>"></i><?= $l ?></a><?php endforeach; ?></nav>
  <button class="link" data-act="logout"><i data-lucide="log-out"></i>Sair</button>
</aside>
<main id="view" aria-live="polite"><div class="spinner"></div></main>
<nav class="bottom" aria-label="Menu principal">
  <a href="#inicio" data-route="inicio"><i data-lucide="house"></i><span>Início</span></a>
  <a href="#transacoes" data-route="transacoes"><i data-lucide="arrow-left-right"></i><span>Transações</span></a>
  <button class="fab" data-act="quick" aria-label="Adicionar"><i data-lucide="plus">+</i></button>
  <a href="#planejamento" data-route="planejamento"><i data-lucide="chart-pie"></i><span>Planejamento</span></a>
  <a href="#mais" data-route="mais"><i data-lucide="menu"></i><span>Mais</span></a>
</nav>
<dialog id="sheet" aria-label="Formulário"></dialog>
<div id="toast" role="status"></div>
<script src="https://cdn.jsdelivr.net/npm/lucide@0.468.0/dist/umd/lucide.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.js"></script>
<?php foreach (['api','app','dashboard','transactions','charts','budgets','cards','goals','manage'] as $js): ?><script src="/src/js/<?= $js ?>.js"></script>
<?php endforeach; ?>
</body></html>
