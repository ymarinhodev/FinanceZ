'use strict';
Views.inicio = async () => {
  const d = await api('dashboard?month=' + S.month);
  const kpi = (label, value, cls = '') => `<div class="kpi"><span>${label}</span><strong class="${cls}">${value}</strong></div>`;
  const head = (title, href) => `<header class="card-head"><h2>${title}</h2><a href="#${href}">Ver tudo</a></header>`;
  const spent = [...d.planning.spent].sort((a, b) => b.amount - a.amount);
  const total = spent.reduce((s, c) => s + c.amount, 0);
  const budget = d.planning.budget, limit = budget?.expense_limit || 0;
  return () => {
    view.innerHTML = `<div class="topbar"><h1>Olá, ${esc(S.meta.user.name.split(' ')[0])}</h1>
      <button class="icon-btn" data-act="hide" aria-label="${S.hide ? 'Mostrar' : 'Ocultar'} valores"><i data-lucide="${S.hide ? 'eye-off' : 'eye'}">👁</i></button></div>
      ${monthNav()}
      <section class="hero"><span>Saldo atual</span><strong>${money(d.balance)}</strong><small>Saldo previsto no fim do mês: ${money(d.forecast)}</small></section>
      <div class="kpis">
        ${kpi('Receitas recebidas', money(d.received), 'pos')}${kpi('Receitas previstas', money(d.to_receive), 'pos')}
        ${kpi('Despesas pagas', money(d.paid), 'neg')}${kpi('Despesas pendentes', money(d.pending), 'neg')}
        ${kpi('Total disponível', money(d.available))}${kpi('Total comprometido', money(d.committed))}
        ${kpi('Economia mensal', money(d.savings), d.savings < 0 ? 'neg' : 'pos')}${kpi('Renda utilizada', d.used_percent === null ? '—' : d.used_percent + '%')}
      </div>
      ${d.insights.length ? `<section class="card"><header class="card-head"><h2>Assistente financeiro</h2></header>${d.insights.map((i) => `<div class="insight ${i.level}"><p>${S.hide ? esc(i.text.replace(/R\$\s?[\d.,]*\d/g, 'R$ ••••')) : esc(i.text)}</p><button class="icon-btn" data-act="dismiss" data-key="${esc(i.key)}" aria-label="Dispensar">✕</button></div>`).join('')}</section>` : ''}
      <div class="grid">
      <section class="card">${head('Contas', 'contas')}${d.accounts.filter((a) => !a.archived).map((a) => `<div class="item">${badge(a.icon, a.color)}<div><b>${esc(a.name)}</b><small>${esc(a.bank)}</small></div><strong>${money(a.balance)}</strong></div>`).join('') || empty('Nenhuma conta.')}</section>
      <section class="card">${head('Cartões de crédito', 'cartoes')}${d.cards.filter((c) => !c.archived).map((c) => `<div class="item">${badge('credit-card', c.color)}<div><b>${esc(c.name)}</b><small>Disponível ${money(c.available)}</small>${bar(c.used, c.credit_limit)}</div><strong>${money(c.current ? c.current.total - c.current.paid : 0)}</strong></div>`).join('') || empty('Nenhum cartão cadastrado.', 'credit-card')}</section>
      <section class="card">${head('Despesas por categoria', 'graficos')}${total > 0 ? '<div class=dashboard-donut><canvas id=dashboardDonut aria-label=Despesas></canvas></div>' : ''}${spent.slice(0, 6).map((c) => `<div class="item">${badge(c.icon, c.color)}<div><b>${esc(c.name)}</b>${bar(c.amount, total, c.color)}<small>${Math.round(c.amount * 100 / total)}% das despesas</small></div><strong>${money(c.amount)}</strong></div>`).join('') || empty('Sem despesas neste mês.', 'chart-pie')}</section>
      <section class="card">${head('Planejamento do mês', 'planejamento')}${limit ? `<p>${money(d.paid + d.pending)} de ${money(limit)}</p>${bar(d.paid + d.pending, limit)}<p class="muted">Restam ${money(limit - d.paid - d.pending)}</p>` : empty('Defina um limite de despesas para este mês.', 'target')}</section>
      <section class="card">${head('Metas financeiras', 'metas')}${d.goals.slice(0, 3).map((g) => `<div class="item">${badge(g.icon, g.color)}<div><b>${esc(g.name)}</b>${`<div class="bar"><span style="width:${g.percent}%;background:${esc(g.color)}"></span></div>`}</div><strong>${g.percent}%</strong></div>`).join('') || empty('Nenhuma meta criada.', 'target')}</section>
      <section class="card">${head('Últimas transações', 'transacoes')}${d.recent.map(txRow).join('') || empty('Nenhum lançamento neste mês.')}</section>
      </div>`;
    if (total > 0 && window.Chart) new Chart(document.getElementById('dashboardDonut'), {type:'doughnut', data:{labels:spent.map(c=>c.name),datasets:[{data:spent.map(c=>c.amount/100),backgroundColor:spent.map(c=>c.color),borderWidth:0}]},options:{responsive:true,maintainAspectRatio:false,cutout:'72%',plugins:{legend:{display:false},tooltip:{enabled:!S.hide}}}});
    S.items = d.recent;
  };
};
Acts.dismiss = (el) => run(() => api('dismiss', 'POST', { month: S.month, key: el.dataset.key }));
