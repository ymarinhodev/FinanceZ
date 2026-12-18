'use strict';
/* Gráficos e relatórios com dados reais do banco */
const R = { period: 'month', from: '', to: '', account_id: '', category_id: '', platform_id: '', payment_method_id: '', kind: 'pie', metric: 'expense_category' };
const PALETTE = ['#8954D4', '#29B6F6', '#FF9800', '#66BB6A', '#EF5350', '#EC407A', '#26C6DA', '#FFCA28', '#5C6BC0', '#8D6E63', '#9CCC65', '#78909C'];
const METRICS = {
  pie: [['expense_category', 'Despesas por categoria'], ['income_category', 'Receitas por categoria'], ['expense_account', 'Despesas por conta'], ['expense_platform', 'Despesas por plataforma'], ['expense_channel', 'Físicas × digitais'], ['expense_method', 'Por forma de pagamento']],
  line: [['balance', 'Evolução do saldo'], ['day', 'Despesas diárias'], ['week', 'Despesas semanais'], ['month', 'Despesas mensais'], ['year', 'Despesas anuais']],
  bar: [['flow', 'Receitas × despesas'], ['compare', 'Comparação entre meses'], ['annual', 'Fluxo de caixa anual'], ['budget', 'Orçamento × gasto real']]
};
let chart = null;

function range() {
  const [y, m] = S.month.split('-').map(Number);
  if (R.period === 'week') {
    const t = new Date(S.meta.today + 'T12:00:00');
    const start = new Date(t); start.setDate(t.getDate() - ((t.getDay() + 6) % 7));
    const end = new Date(start); end.setDate(start.getDate() + 6);
    return [isoDate(start), isoDate(end)];
  }
  if (R.period === 'year') return [`${y}-01-01`, `${y}-12-31`];
  if (R.period === 'custom' && R.from && R.to) return [R.from, R.to];
  return [`${S.month}-01`, isoDate(new Date(y, m, 0))];
}
async function loadReport() {
  const [from, to] = range();
  const p = new URLSearchParams({ from, to });
  ['account_id', 'category_id', 'platform_id', 'payment_method_id'].forEach((k) => { if (R[k]) p.set(k, R[k]); });
  return api('reports?' + p);
}
function filterBar() {
  const m = S.meta;
  const sel = (k, list, all) => `<select data-r="${k}" aria-label="${all}">${opts(list, R[k], all)}</select>`;
  return `<div class="segmented">${[['week', 'Semana'], ['month', 'Mês'], ['year', 'Ano'], ['custom', 'Período']].map(([k, l]) => `<label><input type="radio" name="period" data-r="period" value="${k}" ${R.period === k ? 'checked' : ''}><span>${l}</span></label>`).join('')}</div>
    ${R.period === 'custom' ? `<div class="row"><label class="field"><span>De</span><input type="date" data-r="from" value="${R.from}"></label><label class="field"><span>Até</span><input type="date" data-r="to" value="${R.to}"></label></div>` : R.period === 'week' ? '<p class="muted center">Semana atual</p>' : monthNav()}
    <div class="filters">${sel('account_id', m.accounts.map((a) => [a.id, a.name]), 'Todas as contas')}${sel('category_id', m.categories.map((a) => [a.id, a.name]), 'Todas as categorias')}
    ${sel('platform_id', m.platforms.map((a) => [a.id, a.name]), 'Todas as plataformas')}${sel('payment_method_id', m.methods.map((a) => [a.id, a.name]), 'Todos os pagamentos')}</div>`;
}
function bindFilters() {
  view.querySelectorAll('[data-r]').forEach((el) => el.addEventListener('change', () => {
    R[el.dataset.r] = el.value;
    if (el.dataset.r === 'kind') R.metric = METRICS[R.kind][0][0];
    render();
  }));
}
function breakdown(list) {
  const total = list.reduce((s, i) => s + i.value, 0);
  return list.map((i, n) => `<div class="legend"><i style="background:${esc(i.color || PALETTE[n % PALETTE.length])}"></i><span>${esc(i.label)}</span><b>${money(i.value)}</b><small>${total ? (i.value * 100 / total).toFixed(1).replace('.', ',') : 0}%</small></div>`).join('');
}
const shortLabel = (d, unit) => unit === 'year' ? d.slice(0, 4) : unit === 'month' ? `${d.slice(5, 7)}/${d.slice(2, 4)}` : `${d.slice(8, 10)}/${d.slice(5, 7)}`;

/* Devolve {type, labels, datasets, table} ou null quando não há dados */
function chartData(d) {
  const set = (label, data, color) => ({ label, data, backgroundColor: color, borderColor: color, borderWidth: 2, tension: 0.25 });
  if (R.kind === 'pie') {
    const list = d[R.metric];
    if (!list.length) return null;
    const colors = list.map((i, n) => (R.metric.endsWith('category') && i.color) || PALETTE[n % PALETTE.length]);
    return { type: 'doughnut', labels: list.map((i) => i.label), datasets: [{ data: list.map((i) => i.value), backgroundColor: colors, borderWidth: 0 }],
      table: breakdown(list.map((i, n) => ({ ...i, color: colors[n] }))) };
  }
  if (R.kind === 'line') {
    const list = R.metric === 'balance' ? d.balance : d.series[R.metric];
    if (!list.length) return null;
    const labels = list.map((i) => shortLabel(i.label, R.metric));
    return { type: 'line', labels, datasets: [set(R.metric === 'balance' ? 'Saldo' : 'Despesas', list.map((i) => i.value), R.metric === 'balance' ? '#29B6F6' : '#EF5350')],
      table: list.map((i, n) => `<div class="legend"><span>${labels[n]}</span><b>${money(i.value)}</b></div>`).join('') };
  }
  if (R.metric === 'budget') {
    if (!d.budget.length) return null;
    return { type: 'bar', labels: d.budget.map((i) => i.label), datasets: [set('Orçamento', d.budget.map((i) => i.planned), '#8954D4'), set('Gasto real', d.budget.map((i) => i.spent), '#EF5350')],
      table: d.budget.map((i) => `<div class="legend"><span>${esc(i.label)}</span><b>${money(i.spent)} / ${money(i.planned)}</b><small>${Math.round(i.spent * 100 / i.planned)}%</small></div>`).join('') };
  }
  let list = R.metric === 'annual' ? d.annual : d.flow;
  if (R.metric === 'compare') list = d.annual;
  if (!list.length) return null;
  const labels = list.map((i) => shortLabel(i.label + '-01', 'month'));
  const datasets = R.metric === 'compare'
    ? [set('Despesas', list.map((i) => i.expense), '#EF5350')]
    : [set('Receitas', list.map((i) => i.income), '#66BB6A'), set('Despesas', list.map((i) => i.expense), '#EF5350')];
  if (R.metric === 'annual') datasets.push({ ...set('Resultado', list.map((i) => i.income - i.expense), '#29B6F6'), type: 'line' });
  const table = list.map((i, n) => {
    const prev = list[n - 1]?.expense;
    const change = R.metric === 'compare' && prev ? `${i.expense >= prev ? '+' : ''}${Math.round((i.expense - prev) * 100 / prev)}%` : '';
    return `<div class="legend"><span>${labels[n]}</span><b>${R.metric === 'compare' ? money(i.expense) : `<span class="pos">${money(i.income)}</span> · <span class="neg">${money(i.expense)}</span>`}</b><small>${change}</small></div>`;
  }).join('');
  return { type: 'bar', labels, datasets, table };
}
function draw(c) {
  if (chart) { chart.destroy(); chart = null; }
  if (!c || !window.Chart) return;
  const text = getComputedStyle(document.body).color;
  const pie = c.type === 'doughnut';
  chart = new Chart($('#chart'), { type: c.type, data: { labels: c.labels, datasets: c.datasets }, options: {
    responsive: true, maintainAspectRatio: false,
    plugins: { legend: { display: !pie, labels: { color: text } },
      tooltip: { callbacks: { label: (x) => `${x.dataset.label || x.label}: ${money(pie ? x.raw : x.parsed.y)}` } } },
    scales: pie ? {} : { x: { ticks: { color: text }, grid: { display: false } }, y: { ticks: { color: text, callback: (v) => S.hide ? '••' : (v / 100).toLocaleString('pt-BR') }, grid: { color: '#8884' } } }
  } });
}
Views.graficos = async () => {
  const d = await loadReport();
  return () => {
    const c = chartData(d);
    view.innerHTML = `<div class="topbar"><h1>Gráficos</h1></div>${filterBar()}
      <div class="row"><select data-r="kind" aria-label="Tipo de gráfico">${opts([['pie', 'Circular'], ['line', 'Linha'], ['bar', 'Barras']], R.kind)}</select>
      <select data-r="metric" aria-label="Indicador">${opts(METRICS[R.kind], R.metric)}</select></div>
      <section class="card">${c ? `${window.Chart ? '<div class="chart-box"><canvas id="chart"></canvas></div>' : '<p class="muted">Não foi possível carregar o gráfico. Veja os valores abaixo.</p>'}${c.table}` : empty('Sem dados para este período e filtros.', 'chart-column')}</section>`;
    bindFilters(); draw(c);
  };
};
Views.relatorios = async () => {
  const d = await loadReport();
  return () => {
    const sum = (l) => l.reduce((s, i) => s + i.value, 0);
    const block = (key, title) => `<section class="card"><header class="card-head"><h2>${title}</h2></header>${d[key].length ? breakdown(d[key]) : empty('Sem dados.')}</section>`;
    view.innerHTML = `<div class="topbar"><h1>Relatórios</h1></div>${filterBar()}
      <p class="muted center">${brDate(d.from)} a ${brDate(d.to)}</p>
      <div class="kpis two"><div class="kpi"><span>Receitas</span><strong class="pos">${money(sum(d.income_category))}</strong></div><div class="kpi"><span>Despesas</span><strong class="neg">${money(sum(d.expense_category))}</strong></div></div>
      <div class="row"><button class="btn" data-act="reportCsv">Exportar CSV</button><button class="btn" data-act="print">Imprimir / PDF</button></div>
      <div class="grid">${METRICS.pie.map(([k, t]) => block(k, t)).join('')}</div>`;
    bindFilters();
  };
};
Acts.print = () => window.print();
Acts.reportCsv = async () => {
  const [from, to] = range();
  const p = new URLSearchParams({ from, to });
  ['account_id', 'category_id', 'platform_id', 'payment_method_id'].forEach((k) => { if (R[k]) p.set(k, R[k]); });
  try {
    const r = await api('transactions?' + p);
    const filtered = R.category_id || R.platform_id || R.payment_method_id || R.account_id;
    const items = filtered ? r.items.filter((t) => t.type !== 'transfer') : r.items;
    if (items.length) downloadCsv(items, `financez-${from}-a-${to}.csv`); else toast('Não há dados para exportar.');
  } catch (e) { toast(e.message, true); }
};
