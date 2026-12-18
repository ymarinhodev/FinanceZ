'use strict';
/* Núcleo: estado, rotas, formulários e cadastro rápido */
const S = { meta: null, hide: false, month: isoDate(new Date()).slice(0, 7) };
window.S = S;
const Views = {}, Acts = {};
const $ = (sel, root = document) => root.querySelector(sel);
const view = $('#view'), sheet = $('#sheet');

const store = {
  get(k) { try { return localStorage.getItem('fz_' + k); } catch { return null; } },
  set(k, v) { try { localStorage.setItem('fz_' + k, v); } catch { /* armazenamento indisponível */ } }
};
function icons() { if (window.lucide) lucide.createIcons(); }
function toast(msg, error) {
  const t = $('#toast');
  t.textContent = msg; t.className = 'show' + (error ? ' error' : '');
  clearTimeout(t.timer); t.timer = setTimeout(() => { t.className = ''; }, 3500);
}
async function loadMeta() {
  S.meta = await api('meta');
  S.hide = S.meta.settings.hide_values;
  document.documentElement.dataset.theme = S.meta.settings.theme;
}
const route = () => (location.hash.slice(1).split('/')[0] || 'inicio');
let renderSeq = 0;
async function render() {
  const name = Views[route()] ? route() : 'inicio', seq = ++renderSeq;
  document.querySelectorAll('[data-route]').forEach((a) => a.classList.toggle('active', a.dataset.route === name));
  view.classList.add('loading');
  try {
    const paint = await Views[name]();
    if (seq !== renderSeq) return;
    paint(); icons();
  } catch (e) {
    if (seq === renderSeq) { view.innerHTML = `<div class="empty"><p>${esc(e.message)}</p><button class="btn" data-act="retry">Tentar novamente</button></div>`; }
  } finally { if (seq === renderSeq) view.classList.remove('loading'); }
}
async function refresh() { await loadMeta(); await render(); }
/* Executa uma ação que altera dados e atualiza a tela */
async function run(fn, msg) {
  try { await fn(); await refresh(); if (msg) toast(msg); return true; }
  catch (e) { toast(e.message, true); return false; }
}

/* ---------- Componentes ---------- */
function openSheet(title, html) {
  sheet.innerHTML = `<header><h2>${esc(title)}</h2><button type="button" class="icon-btn" data-act="close" aria-label="Fechar"><i data-lucide="x">✕</i></button></header><div class="sheet-body">${html}</div>`;
  if (!sheet.open) sheet.showModal();
  sheet.scrollTop = 0; icons();
}
const closeSheet = () => sheet.open && sheet.close();
const opts = (list, value, empty) => (empty !== undefined ? `<option value="">${esc(empty)}</option>` : '') +
  list.map((o) => `<option value="${esc(o[0])}"${String(o[0]) === String(value ?? '') ? ' selected' : ''}>${esc(o[1])}</option>`).join('');
const field = (label, input) => `<label class="field"><span>${esc(label)}</span>${input}</label>`;
const input = (name, value = '', attrs = 'type="text"') => `<input name="${name}" value="${esc(value)}" ${attrs}>`;
const moneyInput = (name, cents, attrs = '') => input(name, centsToInput(cents), `type="text" inputmode="decimal" placeholder="0,00" data-money ${attrs}`);
const select = (name, list, value, empty) => `<select name="${name}">${opts(list, value, empty)}</select>`;
const empty = (text, icon = 'inbox') => `<div class="empty"><i data-lucide="${icon}"></i><p>${esc(text)}</p></div>`;
const bar = (value, max, color) => {
  const p = max > 0 ? Math.round(value * 100 / max) : 0;
  const level = p >= 100 ? 'bad' : p >= 90 ? 'high' : p >= 75 ? 'warn' : p >= 50 ? 'mid' : '';
  return `<div class="bar ${level}" role="progressbar" aria-valuenow="${p}" aria-valuemin="0" aria-valuemax="100"><span style="width:${Math.min(100, Math.max(0, p))}%;${color ? 'background:' + esc(color) : ''}"></span></div>`;
};
const badge = (icon, color) => `<span class="badge" style="background:${esc(color || '#8954D4')}"><i data-lucide="${esc(icon || 'circle')}"></i></span>`;
const monthNav = () => `<div class="month-nav"><button class="icon-btn" data-act="month" data-d="-1" aria-label="Mês anterior"><i data-lucide="chevron-left">‹</i></button><strong>${monthName(S.month)}</strong><button class="icon-btn" data-act="month" data-d="1" aria-label="Próximo mês"><i data-lucide="chevron-right">›</i></button></div>`;

/* Formulário genérico: converte campos de dinheiro para centavos e evita envio duplo */
function onSubmit(form, handler) {
  form.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const btn = form.querySelector('[type=submit]');
    if (btn.disabled) return;
    btn.disabled = true;
    const data = {};
    new FormData(form).forEach((v, k) => { data[k] = v; });
    form.querySelectorAll('[data-money]').forEach((i) => { data[i.name] = parseMoney(i.value); });
    form.querySelectorAll('input[type=checkbox]').forEach((i) => { data[i.name] = i.checked; });
    try { await handler(data); } catch (e) { toast(e.message, true); btn.disabled = false; return; }
    closeSheet(); toast('Salvo com sucesso.');
    try { await refresh(); } catch (e) { toast('Salvo, mas não foi possível atualizar a tela.', true); }
  });
}
function formSheet(title, html, handler, extra = '') {
  openSheet(title, `<form>${html}<button class="btn primary" type="submit">Salvar</button>${extra}</form>`);
  const form = $('form', sheet);
  onSubmit(form, handler);
  return form;
}

/* ---------- Lançamentos ---------- */
const accountOptions = (current) => S.meta.accounts.filter((a) => !a.archived || a.id == current).map((a) => [a.id, a.name]);
const cardOptions = (current) => S.meta.cards.filter((c) => !c.archived || c.id == current).map((c) => [c.id, c.name]);
const cats = (kind, current) => S.meta.categories.filter((c) => c.kind === kind && (!c.archived || c.id == current));

function amountPad(cents) {
  const quick = [1, 10, 25, 50, 100, 200, 500, 1000];
  return `<div class="amount-box"><span>R$</span><input name="amount" class="amount" data-money type="text" inputmode="decimal" placeholder="0,00" value="${centsToInput(cents)}" aria-label="Valor" autocomplete="off"></div>
  <div class="chips quick">${quick.map((v) => `<button type="button" class="chip" data-add="${v * 100}">+ R$ ${v.toLocaleString('pt-BR')}</button>`).join('')}</div>
  <div class="chips"><button type="button" class="chip ghost" data-undo>↶ Desfazer</button><button type="button" class="chip ghost" data-zero>Zerar</button>
  ${S.meta.recent.map((v) => `<button type="button" class="chip recent" data-set="${v}">${BRL.format(v / 100)}</button>`).join('')}</div>`;
}
function bindPad(form) {
  const el = $('.amount', form), history = [];
  const put = (c) => { history.push(el.value); el.value = centsToInput(c); };
  form.addEventListener('click', (ev) => {
    const b = ev.target.closest('button');
    if (!b) return;
    if (b.dataset.add) put(parseMoney(el.value) + +b.dataset.add);
    else if (b.dataset.set) put(+b.dataset.set);
    else if ('zero' in b.dataset) put(0);
    else if ('undo' in b.dataset && history.length) el.value = history.pop();
  });
}

/* mode: expense | income | card | recurring ; item: edição */
function txForm(mode, item = null) {
  const recurring = mode === 'recurring';
  let type = mode === 'income' ? 'income' : 'expense';
  if (item) type = item.type;
  const onCard = mode === 'card' || !!item?.card_id;
  if (mode === 'card' && !item && !cardOptions().length) { toast('Cadastre um cartão primeiro.'); location.hash = 'cartoes'; closeSheet(); return; }
  if (!onCard && !accountOptions().length) { toast('Cadastre uma conta primeiro.'); location.hash = 'contas'; closeSheet(); return; }
  const v = item || {
    category_id: store.get('cat_' + type), account_id: store.get('account'), payment_method_id: S.meta.methods[0].id,
    date: S.meta.today, channel: 'na', status: 'paid'
  };
  const methods = () => S.meta.methods.filter((m) => m.code !== 'credit' || recurring).map((m) => [m.id, m.name]);
  const fixed = item && item.installments > 1;
  const titles = { expense: 'Nova despesa', income: 'Nova receita', card: 'Compra no cartão', recurring: 'Lançamento recorrente' };

  let html = fixed ? `<p class="muted">Compra parcelada em ${item.installments}x. As alterações de classificação valem para todas as parcelas.</p>` : amountPad(v.amount);
  if (recurring) html += `<div class="row">${field('Tipo', select('type', [['expense', 'Despesa'], ['income', 'Receita']], type))}${field('Frequência', select('frequency', FREQ, v.frequency || 'monthly'))}</div>`;
  html += `<div class="cat-grid"></div><input type="hidden" name="category_id" value="${esc(v.category_id || '')}">
    <div class="row"><label class="field"><span>Subcategoria</span><select name="subcategory_id"></select></label>`;
  if (onCard && !recurring) {
    html += field('Cartão', item ? `<input value="${esc(item.card)}" disabled><input type="hidden" name="card_id" value="${item.card_id}">` : select('card_id', cardOptions(), store.get('card')));
  } else {
    html += field('Conta', select('account_id', accountOptions(v.account_id), v.account_id));
  }
  html += '</div><div class="row">';
  if (!fixed) html += field(recurring ? 'Data inicial' : onCard ? 'Data da compra' : 'Data', input('date', v.start_date || v.date, `type="date" required ${recurring && item ? 'disabled' : ''}`));
  if (onCard && !recurring && !item) html += field('Parcelas', select('installments', Array.from({ length: 48 }, (_, i) => [i + 1, `${i + 1}x`]), 1));
  if (!onCard) html += field('Pagamento', select('payment_method_id', methods(), v.payment_method_id, 'Não informado'));
  html += '</div>';
  if (recurring) html += `<div class="row">${field('Termina em (opcional)', input('end_date', v.end_date || '', 'type="date"'))}${field('Cartão (opcional)', select('card_id', cardOptions(v.card_id), v.card_id, 'Nenhum'))}</div>`;
  if (!onCard && !recurring) html += `<div class="segmented status">${['paid', 'pending'].map((s) => `<label><input type="radio" name="status" value="${s}" ${v.status === s ? 'checked' : ''}><span data-status="${s}"></span></label>`).join('')}</div>`;
  html += `${field('Descrição', input('description', v.description || '', 'type="text" maxlength="160" placeholder="Ex.: Memória RAM"'))}
    <details open class="purchase"><summary>Origem da compra</summary>
    <div class="row">${field('Canal', select('channel', [['na', 'Não se aplica'], ['physical', 'Física'], ['digital', 'Digital']], v.channel))}
    <label class="field"><span>Plataforma / local</span><select name="platform_id"></select></label></div>
    <button type="button" class="link" data-new-platform>+ Nova plataforma</button></details>`;

  const form = formSheet(item ? 'Editar lançamento' : titles[mode], html, async (data) => {
    const body = { ...data, type: recurring ? data.type : type };
    if (fixed) body.amount = item.amount;
    store.set('cat_' + body.type, body.category_id);
    if (body.account_id) store.set('account', body.account_id);
    if (body.card_id) store.set('card', body.card_id);
    const res = recurring ? 'recurring' : 'transactions';
    await api(item ? `${res}/${item.id}` : res, item ? 'PUT' : 'POST', body);
  });
  if (!fixed) bindPad(form);

  const f = (n) => form.elements[n];
  const currentType = () => recurring ? f('type').value : type;
  function drawSubs() {
    const list = S.meta.subcategories.filter((s) => s.category_id == f('category_id').value && (!s.archived || s.id == v.subcategory_id));
    f('subcategory_id').innerHTML = opts(list.map((s) => [s.id, s.name]), v.subcategory_id, 'Nenhuma');
  }
  function drawCats() {
    const list = cats(currentType(), v.category_id);
    if (!list.some((c) => c.id == f('category_id').value)) f('category_id').value = list[0]?.id || '';
    $('.cat-grid', form).innerHTML = list.map((c) => `<button type="button" class="cat${c.id == f('category_id').value ? ' on' : ''}" data-cat="${c.id}">${badge(c.icon, c.color)}<span>${esc(c.name)}</span></button>`).join('');
    drawSubs(); icons();
    const income = currentType() === 'income';
    const labels = { paid: income ? 'Recebido' : 'Pago', pending: 'Pendente' };
    form.querySelectorAll('[data-status]').forEach((s) => { s.textContent = labels[s.dataset.status]; });
    $('.purchase', form).hidden = income;
  }
  function drawPlatforms(selected = v.platform_id) {
    const list = S.meta.platforms.filter((p) => p.channel === f('channel').value);
    f('platform_id').innerHTML = opts(list.map((p) => [p.id, p.name]), selected, list.length ? 'Selecione' : '—');
  }
  form.addEventListener('click', async (ev) => {
    const c = ev.target.closest('[data-cat]');
    if (c) {
      f('category_id').value = c.dataset.cat;
      form.querySelectorAll('.cat').forEach((b) => b.classList.toggle('on', b === c));
      drawSubs();
    }
    if (ev.target.closest('[data-new-platform]')) {
      const channel = f('channel').value;
      if (channel === 'na') return toast('Escolha o canal físico ou digital.');
      const name = prompt('Nome da plataforma ou local:');
      if (!name) return;
      try {
        const r = await api('platforms', 'POST', { channel, name });
        S.meta.platforms.push({ id: r.id, channel, name });
        drawPlatforms(r.id);
      } catch (e) { toast(e.message, true); }
    }
  });
  f('channel').addEventListener('change', () => drawPlatforms(''));
  if (recurring) f('type').addEventListener('change', drawCats);
  drawCats(); drawPlatforms();
  if (!item && type === 'expense' && !recurring) {
    const shortcuts = ['Lazer','Roupas','Comida','Uber','Gasolina','Jogos','Viagens'];
    const panel = document.createElement('div'); panel.className = 'fast-expenses';
    panel.innerHTML = '<small>Gastos rápidos</small><div class="chips">' + shortcuts.map(n => `<button type="button" class="chip" data-fast="${esc(n)}">${esc(n)}</button>`).join('') + '</div>';
    $('.cat-grid', form).before(panel);
    panel.addEventListener('click', ev => {
      const name = ev.target.closest('[data-fast]')?.dataset.fast; if (!name) return;
      const sub = !cats('expense').some(c => c.name === name) && S.meta.subcategories.find(s => s.name === name && !s.archived && cats('expense').some(c => c.id == s.category_id));
      const cat = sub ? cats('expense').find(c => c.id == sub.category_id) : cats('expense').find(c => c.name === name);
      if (!cat) return;
      f('category_id').value = cat.id; drawCats(); if (sub) f('subcategory_id').value = sub.id;
      f('description').value = name;
    });
  }
}

function transferForm(item = null) {
  if (accountOptions().length < 2) { toast('Cadastre pelo menos duas contas.'); location.hash = 'contas'; closeSheet(); return; }
  const list = accountOptions();
  const v = item || { from_account_id: list[0][0], to_account_id: list[1][0], date: S.meta.today };
  const form = formSheet('Transferência', amountPad(v.amount) +
    `<div class="row">${field('De', select('from_account_id', list, v.from_account_id))}${field('Para', select('to_account_id', list, v.to_account_id))}</div>` +
    field('Data', input('date', v.date, 'type="date" required')) + field('Descrição', input('description', v.description || '')),
    (d) => api(item ? `transfers/${item.id}` : 'transfers', item ? 'PUT' : 'POST', d));
  bindPad(form);
}

const FREQ = [['daily', 'Diária'], ['weekly', 'Semanal'], ['biweekly', 'Quinzenal'], ['monthly', 'Mensal'], ['bimonthly', 'Bimestral'], ['quarterly', 'Trimestral'], ['semiannual', 'Semestral'], ['yearly', 'Anual']];

/* ---------- Ações globais ---------- */
Acts.quick = () => !S.meta ? toast('Aguarde o carregamento dos dados.') : openSheet('Adicionar', `<div class="menu">
  <button data-act="new" data-mode="expense">${badge('trending-down', '#EF5350')}Nova despesa</button>
  <button data-act="new" data-mode="income">${badge('trending-up', '#66BB6A')}Nova receita</button>
  <button data-act="new" data-mode="transfer">${badge('arrow-left-right', '#29B6F6')}Transferência</button>
  <button data-act="new" data-mode="card">${badge('credit-card', '#8954D4')}Compra no cartão</button>
  <button data-act="new" data-mode="recurring">${badge('repeat', '#FF9800')}Despesa recorrente</button></div>`);
Acts.new = (el) => el.dataset.mode === 'transfer' ? transferForm() : txForm(el.dataset.mode);
Acts.close = () => closeSheet();
Acts.retry = () => refresh().catch((e) => toast(e.message, true));
Acts.month = (el) => {
  const [y, m] = S.month.split('-').map(Number);
  S.month = isoDate(new Date(y, m - 1 + +el.dataset.d, 1)).slice(0, 7);
  render();
};
Acts.hide = () => run(() => api('settings', 'PUT', { hide_values: !S.hide }));
Acts.logout = async () => {
  try { await api('logout', 'POST', {}); location.href = '/'; } catch (e) { toast(e.message, true); }
};
document.addEventListener('click', (ev) => {
  const el = ev.target.closest('[data-act]');
  if (el && Acts[el.dataset.act]) { ev.preventDefault(); Acts[el.dataset.act](el); }
});
window.addEventListener('hashchange', () => { closeSheet(); window.scrollTo(0, 0); render(); });
const net = () => { $('#offline').hidden = navigator.onLine; };
window.addEventListener('online', net);
window.addEventListener('offline', net);
window.addEventListener('DOMContentLoaded', () => {
  net(); icons();
  refresh().catch((e) => { view.innerHTML = `<div class="empty"><p>${esc(e.message)}</p><button class="btn" data-act="retry">Tentar novamente</button></div>`; });
  if ('serviceWorker' in navigator) navigator.serviceWorker.register('/service-worker.js');
});
