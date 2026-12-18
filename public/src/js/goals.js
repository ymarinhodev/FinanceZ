'use strict';
const GOAL_TYPES = [['Comprar computador', 'monitor'], ['Comprar celular', 'smartphone'], ['Comprar carro', 'car'], ['Viajar', 'plane'], ['Reserva de emergência', 'shield'], ['Quitar dívidas', 'hand-coins'], ['Investir', 'trending-up'], ['Outros', 'target']];
Views.metas = async () => {
  const d = await api('goals');
  return () => {
    S.goals = d.items;
    view.innerHTML = `<div class="topbar"><h1>Metas financeiras</h1><button class="btn primary" data-act="goalNew">Nova</button></div>
      <div class="grid">${d.items.map((g) => `<section class="card"><div class="item">${badge(g.icon, g.color)}<div><b>${esc(g.name)}</b><small>${g.deadline ? 'Até ' + brDate(g.deadline) : 'Sem prazo'}</small></div><strong>${g.percent}%</strong></div>
        <div class="bar"><span style="width:${g.percent}%;background:${esc(g.color)}"></span></div>
        <dl><dt>Acumulado</dt><dd>${money(g.saved)}</dd><dt>Desejado</dt><dd>${money(g.target)}</dd><dt>Necessário por mês</dt><dd>${g.monthly === null ? '—' : money(g.monthly)}</dd></dl>
        <div class="row three"><button class="btn" data-act="goalMove" data-id="${g.id}" data-s="1">Guardar</button><button class="btn" data-act="goalMove" data-id="${g.id}" data-s="-1">Retirar</button><button class="btn" data-act="goalEdit" data-id="${g.id}">Editar</button></div></section>`).join('') || empty('Nenhuma meta criada.', 'target')}</div>`;
  };
};
function goalForm(g) {
  const v = g || { icon: 'target', color: '#8954D4' };
  const form = formSheet(g ? 'Editar meta' : 'Nova meta', (g ? '' : `<div class="chips">${GOAL_TYPES.map(([n, i]) => `<button type="button" class="chip" data-goal="${i}">${n}</button>`).join('')}</div>`) +
    field('Nome', input('name', v.name || '', 'required maxlength="80"')) +
    `<div class="row">${field('Valor desejado', moneyInput('target', v.target, 'required'))}${field('Prazo', input('deadline', v.deadline || '', 'type="date"'))}</div>` +
    `<div class="row">${field('Ícone', select('icon', GOAL_TYPES.map(([n, i]) => [i, n]), v.icon))}${field('Cor', input('color', v.color, 'type="color"'))}</div>`,
  (d) => api(g ? 'goals/' + g.id : 'goals', g ? 'PUT' : 'POST', d),
  g ? `<button type="button" class="link danger" data-act="goalDelete" data-id="${g.id}">Excluir meta</button>` : '');
  form.addEventListener('click', (ev) => {
    const b = ev.target.closest('[data-goal]');
    if (b) { form.elements.name.value = b.textContent; form.elements.icon.value = b.dataset.goal; }
  });
}
Acts.goalNew = () => goalForm();
Acts.goalEdit = (el) => goalForm(S.goals.find((g) => g.id == el.dataset.id));
Acts.goalDelete = (el) => { if (confirm('Excluir esta meta?')) { closeSheet(); run(() => api('goals/' + el.dataset.id, 'DELETE', {}), 'Meta excluída.'); } };
Acts.goalMove = (el) => {
  const sign = +el.dataset.s;
  formSheet(sign > 0 ? 'Guardar na meta' : 'Retirar da meta', field('Valor', moneyInput('amount', 0, 'required')) + field('Data', input('date', S.meta.today, 'type="date" required')) +
    '<p class="muted">A meta é um controle à parte: não altera o saldo das contas nem conta como despesa.</p>',
  (d) => api(`goals/${el.dataset.id}/contribute`, 'POST', { ...d, amount: d.amount * sign }));
};
