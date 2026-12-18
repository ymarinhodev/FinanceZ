'use strict';
const F = { search: '', type: '', status: '', category_id: '', account_id: '', card_id: '', channel: '', platform_id: '', payment_method_id: '', sort: 'date_desc', from: '', to: '' };

function txRow(t) {
  const transfer = t.type === 'transfer', pay = t.type === 'invoice_payment';
  const sign = t.type === 'income' ? '+' : transfer ? '' : '−';
  const cls = t.type === 'income' ? 'pos' : transfer ? 'info' : 'neg';
  const sub = transfer ? `${t.account} → ${t.to_account}` : [pay ? 'Fatura' : t.category, t.subcategory, t.card || t.account, t.platform].filter(Boolean).join(' · ');
  const parcel = t.installments > 1 ? ` (${t.installment_no}/${t.installments})` : '';
  return `<button class="item tx" data-act="tx" data-id="${t.id}" data-type="${t.type}">
    ${badge(transfer ? 'arrow-left-right' : pay ? 'receipt' : t.icon, transfer ? '#29B6F6' : pay ? '#8954D4' : t.color)}
    <div><b>${esc((t.description || 'Transferência') + parcel)}</b><small>${esc(sub)}${t.status === 'pending' ? ' · pendente' : ''}</small></div>
    <strong class="${cls}">${sign} ${money(t.amount)}${t.status === 'pending' ? '<i class="dot" title="Pendente"></i>' : ''}</strong></button>`;
}
function query() {
  const p = new URLSearchParams({ month: S.month });
  Object.entries(F).forEach(([k, v]) => { if (v && k !== 'sort') p.set(k, v); });
  return p.toString();
}
function sortItems(list) {
  const key = { date_desc: (a, b) => b.date.localeCompare(a.date) || b.id - a.id, date_asc: (a, b) => a.date.localeCompare(b.date) || a.id - b.id,
    amount_desc: (a, b) => b.amount - a.amount, amount_asc: (a, b) => a.amount - b.amount };
  return [...list].sort(key[F.sort]);
}
function listHtml(items) {
  if (!items.length) return empty('Nenhum lançamento encontrado.');
  const list = sortItems(items);
  if (!F.sort.startsWith('date')) return `<section class="card">${list.map(txRow).join('')}</section>`;
  const groups = {};
  list.forEach((t) => { (groups[t.date] ||= []).push(t); });
  const dates = Object.keys(groups).sort();
  if (F.sort === 'date_desc') dates.reverse();
  return dates.map((d) => `<h3 class="day">${brDate(d)}</h3><section class="card">${groups[d].map(txRow).join('')}</section>`).join('');
}
Views.transacoes = async () => {
  const d = await api('transactions?' + query());
  return () => {
    S.items = d.items;
    const income = d.items.filter((t) => t.type === 'income').reduce((s, t) => s + t.amount, 0);
    const expense = d.items.filter((t) => t.type === 'expense').reduce((s, t) => s + t.amount, 0);
    const active = Object.entries(F).filter(([k, v]) => v && !['sort', 'search'].includes(k)).length;
    view.innerHTML = `<div class="topbar"><h1>Transações</h1><button class="icon-btn" data-act="csv" aria-label="Exportar CSV"><i data-lucide="download">CSV</i></button></div>
      ${F.from ? `<p class="muted center">Período: ${brDate(d.from)} a ${brDate(d.to)}</p>` : monthNav()}
      <div class="toolbar"><input type="search" id="search" placeholder="Pesquisar descrição" value="${esc(F.search)}"><button class="btn" data-act="filters"><i data-lucide="sliders-horizontal"></i>Filtros${active ? ` (${active})` : ''}</button></div>
      <div class="kpis two"><div class="kpi"><span>Receitas</span><strong class="pos">${money(income)}</strong></div><div class="kpi"><span>Despesas</span><strong class="neg">${money(expense)}</strong></div></div>
      <div id="list">${listHtml(d.items)}</div>`;
    let timer;
    $('#search').addEventListener('input', (ev) => {
      clearTimeout(timer);
      timer = setTimeout(async () => {
        F.search = ev.target.value;
        try { const r = await api('transactions?' + query()); S.items = r.items; $('#list').innerHTML = listHtml(r.items); icons(); }
        catch (e) { toast(e.message, true); }
      }, 300);
    });
  };
};
Acts.filters = () => {
  const m = S.meta;
  openSheet('Filtros', `<form>
    <div class="row">${field('Tipo', select('type', [['expense', 'Despesas'], ['income', 'Receitas'], ['transfer', 'Transferências'], ['invoice_payment', 'Pagamentos de fatura']], F.type, 'Todos'))}
    ${field('Situação', select('status', [['paid', 'Pago/recebido'], ['pending', 'Pendente']], F.status, 'Todas'))}</div>
    <div class="row">${field('Categoria', select('category_id', m.categories.map((c) => [c.id, c.name]), F.category_id, 'Todas'))}
    ${field('Conta', select('account_id', m.accounts.map((c) => [c.id, c.name]), F.account_id, 'Todas'))}</div>
    <div class="row">${field('Cartão', select('card_id', m.cards.map((c) => [c.id, c.name]), F.card_id, 'Todos'))}
    ${field('Canal', select('channel', [['physical', 'Física'], ['digital', 'Digital'], ['na', 'Não se aplica']], F.channel, 'Todos'))}</div>
    <div class="row">${field('Plataforma', select('platform_id', m.platforms.map((p) => [p.id, `${p.name} (${p.channel === 'digital' ? 'digital' : 'física'})`]), F.platform_id, 'Todas'))}
    ${field('Pagamento', select('payment_method_id', m.methods.map((p) => [p.id, p.name]), F.payment_method_id, 'Todos'))}</div>
    <div class="row">${field('De', input('from', F.from, 'type="date"'))}${field('Até', input('to', F.to, 'type="date"'))}</div>
    ${field('Ordenar por', select('sort', [['date_desc', 'Mais recentes'], ['date_asc', 'Mais antigas'], ['amount_desc', 'Maior valor'], ['amount_asc', 'Menor valor']], F.sort))}
    <button class="btn primary" type="submit">Aplicar</button><button class="link" type="button" data-act="clearFilters">Limpar filtros</button></form>`);
  $('form', sheet).addEventListener('submit', (ev) => {
    ev.preventDefault();
    new FormData(ev.target).forEach((v, k) => { F[k] = v; });
    if (!F.from) F.to = '';
    closeSheet(); render();
  });
};
Acts.clearFilters = () => { Object.keys(F).forEach((k) => { F[k] = ''; }); F.sort = 'date_desc'; closeSheet(); render(); };

Acts.tx = (el) => {
  const t = S.items.find((x) => x.id == el.dataset.id && x.type === el.dataset.type);
  if (!t) return;
  S.tx = t;
  const label = t.type === 'income' ? (t.status === 'paid' ? 'Marcar como pendente' : 'Marcar como recebido') : (t.status === 'paid' ? 'Marcar como pendente' : 'Marcar como pago');
  const b = (act, icon, text) => `<button data-act="${act}"><i data-lucide="${icon}"></i>${text}</button>`;
  openSheet(t.description || 'Transferência', `<p class="big ${t.type === 'income' ? 'pos' : t.type === 'transfer' ? 'info' : 'neg'}">${money(t.amount)}</p>
    <p class="muted center">${brDate(t.date)}${t.method ? ' · ' + esc(t.method) : ''}${t.category ? ' · ' + esc(t.category) : ''}</p><div class="menu">
    ${t.type !== 'invoice_payment' ? b('txEdit', 'pencil', 'Editar (categoria, conta, valor)') : ''}
    ${['expense', 'income'].includes(t.type) && !t.card_id ? b('txPay', 'circle-check', label) : ''}
    ${['expense', 'income'].includes(t.type) ? b('txCopy', 'copy', 'Duplicar com a data de hoje') : ''}
    ${b('txDelete', 'trash-2', 'Excluir')}</div>`);
};
Acts.txEdit = () => S.tx.type === 'transfer' ? transferForm(S.tx) : txForm(S.tx.card_id ? 'card' : S.tx.type, S.tx);
Acts.txPay = () => { closeSheet(); run(() => api(`transactions/${S.tx.id}/pay`, 'POST', {}), 'Situação atualizada.'); };
Acts.txCopy = () => { closeSheet(); run(() => api(`transactions/${S.tx.id}/duplicate`, 'POST', {}), 'Lançamento duplicado.'); };
Acts.txDelete = () => {
  const t = S.tx;
  if (!confirm(t.installments > 1 ? `Excluir a compra inteira (${t.installments} parcelas)?` : 'Excluir este lançamento?')) return;
  closeSheet();
  run(() => api(`${t.type === 'transfer' ? 'transfers' : 'transactions'}/${t.id}`, 'DELETE', {}), 'Excluído.');
};

function downloadCsv(items, name) {
  const types = { expense: 'Despesa', income: 'Receita', transfer: 'Transferência', invoice_payment: 'Pagamento de fatura' };
  const channels = { physical: 'Física', digital: 'Digital', na: 'Não se aplica' };
  const cell = (v) => {
    let s = String(v ?? '');
    if (/^[=+\-@\t\r]/.test(s) && !/^-\d+,\d\d$/.test(s)) s = "'" + s; // evita fórmulas em planilhas
    return '"' + s.replace(/"/g, '""') + '"';
  };
  const rows = [['Data', 'Tipo', 'Descrição', 'Valor', 'Situação', 'Categoria', 'Subcategoria', 'Conta', 'Cartão', 'Parcela', 'Canal', 'Plataforma', 'Pagamento']];
  items.forEach((t) => rows.push([brDate(t.date), types[t.type], t.description, (['expense', 'invoice_payment'].includes(t.type) ? '-' : '') + centsToInput(t.amount),
    t.status === 'paid' ? 'Efetivado' : 'Pendente', t.category, t.subcategory, t.to_account ? `${t.account} > ${t.to_account}` : t.account, t.card,
    t.installment_no ? `${t.installment_no}/${t.installments}` : '', channels[t.channel], t.platform, t.method]));
  const a = document.createElement('a');
  a.href = URL.createObjectURL(new Blob(['﻿' + rows.map((r) => r.map(cell).join(';')).join('\r\n')], { type: 'text/csv;charset=utf-8' }));
  a.download = name; a.click();
  setTimeout(() => URL.revokeObjectURL(a.href), 1000);
}
Acts.csv = () => S.items.length ? downloadCsv(sortItems(S.items), `financez-${S.month}.csv`) : toast('Não há dados para exportar.');
