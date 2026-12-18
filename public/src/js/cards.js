'use strict';
const BANKS = ['Nubank', 'Inter', 'Banco do Brasil', 'Caixa', 'Itaú', 'Bradesco', 'Santander', 'Banrisul', 'PicPay', 'Mercado Pago', 'C6 Bank', 'Outros'];
const invoiceStatus = (i) => {
  if (i.total > 0 && i.paid >= i.total) return ['Paga', 'pos'];
  if (i.due_date < S.meta.today && i.total > i.paid) return ['Vencida', 'neg'];
  if (i.closing_date <= S.meta.today) return ['Fechada', 'info'];
  return ['Aberta', ''];
};
Views.cartoes = async () => {
  const id = +location.hash.split('/')[1] || 0;
  const card = S.meta.cards.find((c) => c.id === id);
  if (card) return cardDetail(card);
  return () => {
    view.innerHTML = `<div class="topbar"><h1>Cartões de crédito</h1><button class="btn primary" data-act="cardNew">Novo</button></div>
      <div class="grid">${S.meta.cards.map((c) => `<a class="card ${c.archived ? 'archived' : ''}" href="#cartoes/${c.id}">
        <div class="item">${badge('credit-card', c.color)}<div><b>${esc(c.name)}</b><small>${esc(c.brand)} · ${esc(c.bank)} · fecha ${c.closing_day}, vence ${c.due_day}</small></div></div>
        ${bar(c.used, c.credit_limit)}<dl><dt>Limite total</dt><dd>${money(c.credit_limit)}</dd><dt>Utilizado</dt><dd>${money(c.used)}</dd><dt>Disponível</dt><dd>${money(c.available)}</dd>
        <dt>Fatura atual</dt><dd>${money(c.current ? c.current.total - c.current.paid : 0)}</dd></dl></a>`).join('') || empty('Nenhum cartão cadastrado.', 'credit-card')}</div>`;
  };
};
async function cardDetail(card) {
  const d = await api('cards/' + card.id);
  return () => {
    S.card = card; S.invoices = d.invoices;
    const row = (t) => `<div class="legend"><span>${brDate(t.date)} · ${esc(t.description)}${t.installments > 1 ? ` (${t.installment_no}/${t.installments})` : ''}</span>
      <b class="${t.type === 'invoice_payment' ? 'pos' : 'neg'}">${money(t.amount)}</b>${t.type === 'invoice_payment' ? `<button class="link" data-act="payDelete" data-id="${t.id}">Estornar</button>` : ''}</div>`;
    const block = (i, open) => { const [label, cls] = invoiceStatus(i);
      return `<details class="card" ${open ? 'open' : ''}><summary><b>${monthName(i.month)}</b><span class="${cls}">${label}</span><strong>${money(i.total)}</strong></summary>
        <p class="muted">Fechamento ${brDate(i.closing_date)} · vencimento ${brDate(i.due_date)} · pago ${money(i.paid)}</p>
        ${d.items.filter((t) => t.invoice_id === i.id).map(row).join('')}
        ${i.total > i.paid ? `<button class="btn primary" data-act="pay" data-id="${i.id}">Pagar fatura</button>` : ''}</details>`; };
    const current = card.current?.id;
    const upcoming = d.invoices.filter((i) => i.total > i.paid);
    const past = d.invoices.filter((i) => i.total <= i.paid).reverse();
    view.innerHTML = `<div class="topbar"><a href="#cartoes" class="icon-btn" aria-label="Voltar">‹</a><h1>${esc(card.name)}</h1><button class="icon-btn" data-act="cardEdit" aria-label="Editar"><i data-lucide="pencil">Editar</i></button></div>
      <section class="card">${bar(card.used, card.credit_limit)}<dl><dt>Limite total</dt><dd>${money(card.credit_limit)}</dd><dt>Utilizado</dt><dd>${money(card.used)}</dd><dt>Disponível</dt><dd>${money(card.available)}</dd></dl>
      <button class="btn" data-act="new" data-mode="card">Lançar compra</button></section>
      <h3>Fatura atual e próximas</h3>${upcoming.map((i) => block(i, i.id === current)).join('') || empty('Nenhuma fatura em aberto.')}
      <h3>Histórico</h3>${past.map((i) => block(i, false)).join('') || '<p class="muted">Sem faturas pagas.</p>'}`;
  };
}
function cardForm(c) {
  const v = c || { color: '#8954D4', brand: 'Mastercard', bank: 'Nubank', closing_day: 1, due_day: 10 };
  const days = Array.from({ length: 31 }, (_, i) => [i + 1, i + 1]);
  formSheet(c ? 'Editar cartão' : 'Novo cartão', field('Nome', input('name', v.name || '', 'required maxlength="80"')) +
    `<div class="row">${field('Bandeira', select('brand', ['Visa', 'Mastercard', 'Elo', 'American Express', 'Hipercard', 'Outra'].map((x) => [x, x]), v.brand))}${field('Banco', select('bank', BANKS.map((x) => [x, x]), v.bank))}</div>` +
    `<div class="row">${field('Limite total', moneyInput('credit_limit', v.credit_limit))}${field('Cor', input('color', v.color, 'type="color"'))}</div>` +
    `<div class="row">${field('Dia de fechamento', select('closing_day', days, v.closing_day))}${field('Dia de vencimento', select('due_day', days, v.due_day))}</div>` +
    (c ? `<label class="check"><input type="checkbox" name="archived" ${c.archived ? 'checked' : ''}>Arquivado</label>` : ''),
  (d) => api(c ? 'cards/' + c.id : 'cards', c ? 'PUT' : 'POST', { ...d, closing_day: +d.closing_day, due_day: +d.due_day }),
  c ? '<button type="button" class="link danger" data-act="cardDelete">Excluir cartão</button>' : '');
}
Acts.cardNew = () => cardForm();
Acts.cardEdit = () => cardForm(S.card);
Acts.cardDelete = async () => {
  if (!confirm('Excluir este cartão?')) return;
  if (await run(() => api('cards/' + S.card.id, 'DELETE', {}), 'Cartão excluído.')) { closeSheet(); location.hash = 'cartoes'; }
};
Acts.pay = (el) => {
  const i = S.invoices.find((x) => x.id == el.dataset.id);
  if (!accountOptions().length) return toast('Cadastre uma conta primeiro.');
  formSheet('Pagar fatura', field('Valor (total ou parcial)', moneyInput('amount', i.total - i.paid, 'required')) +
    field('Conta', select('account_id', accountOptions(), store.get('account'))) + field('Data', input('date', S.meta.today, 'type="date" required')),
  (d) => api(`cards/${S.card.id}/pay`, 'POST', { ...d, invoice_id: i.id }));
};
Acts.payDelete = (el) => { if (confirm('Estornar este pagamento?')) run(() => api('transactions/' + el.dataset.id, 'DELETE', {}), 'Pagamento estornado.'); };
