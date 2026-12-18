'use strict';
Views.planejamento = async () => {
  const d = await api('budgets?month=' + S.month);
  const b = d.budget;
  const spent = Object.fromEntries(d.spent.map((s) => [s.category_id, s]));
  const total = d.spent.reduce((s, c) => s + c.amount, 0);
  const needs = d.spent.filter((c) => c.bucket === 'need').reduce((s, c) => s + c.amount, 0);
  return () => {
    S.budget = d;
    if (!b) {
      view.innerHTML = `<div class="topbar"><h1>Planejamento</h1></div>${monthNav()}<section class="card">${empty('Nenhum planejamento para este mês.', 'target')}
        <button class="btn primary" data-act="budgetEdit">Criar planejamento</button>${d.previous ? '<button class="btn" data-act="budgetCopy">Copiar o anterior</button>' : ''}</section>`;
      return;
    }
    const income = b.expected_income || d.income;
    const line = (label, value, max, note = '') => `<div class="plan"><div><b>${label}</b><span>${money(value)} de ${money(max)}</span></div>${bar(value, max)}<small>${max > 0 ? Math.round(value * 100 / max) + '%' : 'Não definido'} ${note}</small></div>`;
    const saved = Math.max(0, d.income - total);
    view.innerHTML = `<div class="topbar"><h1>Planejamento</h1><button class="icon-btn" data-act="budgetEdit" aria-label="Editar"><i data-lucide="pencil">Editar</i></button></div>${monthNav()}
      <section class="hero"><span>Renda prevista</span><strong>${money(b.expected_income)}</strong><small>Recebido ou a receber: ${money(d.income)}</small></section>
      <section class="card">${line('Limite geral de despesas', total, b.expense_limit)}${line('Economia (sobra atual)', saved, b.savings)}
        <div class="plan"><div><b>Reserva planejada</b><span>${money(b.reserve)}</span></div></div></section>
      <section class="card"><header class="card-head"><h2>Método ${b.pct_needs}/${b.pct_wants}/${b.pct_savings}</h2></header>
        ${line('Necessidades (essenciais)', needs, Math.round(income * b.pct_needs / 100))}${line('Desejos (não essenciais)', total - needs, Math.round(income * b.pct_wants / 100))}
        ${line('Economia', saved, Math.round(income * b.pct_savings / 100))}</section>
      <section class="card"><header class="card-head"><h2>Limites por categoria</h2></header>
        ${d.limits.map((l) => { const c = S.meta.categories.find((x) => x.id == l.category_id); const used = spent[l.category_id]?.amount || 0;
          return `<div class="item">${badge(c?.icon, c?.color)}<div><b>${esc(c?.name)}</b>${bar(used, l.amount)}<small>${money(used)} de ${money(l.amount)} · ${Math.round(used * 100 / l.amount)}%</small></div></div>`; }).join('') || empty('Nenhum limite por categoria.')}</section>`;
  };
};
Acts.budgetEdit = () => {
  const d = S.budget, b = d.budget || { pct_needs: 50, pct_wants: 30, pct_savings: 20 };
  const limits = Object.fromEntries(d.limits.map((l) => [l.category_id, l.amount]));
  const list = cats('expense');
  formSheet('Planejamento de ' + monthName(S.month), `
    <div class="row">${field('Renda prevista', moneyInput('expected_income', b.expected_income))}${field('Limite de despesas', moneyInput('expense_limit', b.expense_limit))}</div>
    <div class="row">${field('Economia', moneyInput('savings', b.savings))}${field('Reserva', moneyInput('reserve', b.reserve))}</div>
    <h3>Percentuais (somam 100%)</h3><div class="row three">${field('Necessidades %', input('pct_needs', b.pct_needs, 'type="number" min="0" max="100"'))}
    ${field('Desejos %', input('pct_wants', b.pct_wants, 'type="number" min="0" max="100"'))}${field('Economia %', input('pct_savings', b.pct_savings, 'type="number" min="0" max="100"'))}</div>
    <p class="muted">Defina em Categorias quais são essenciais.</p>
    <h3>Limite por categoria</h3>${list.map((c) => field(c.name, moneyInput('cat_' + c.id, limits[c.id]))).join('')}`,
  (data) => api('budgets', 'PUT', { ...data, month: S.month, pct_needs: +data.pct_needs, pct_wants: +data.pct_wants, pct_savings: +data.pct_savings,
    categories: list.map((c) => ({ category_id: c.id, amount: data['cat_' + c.id] })) }));
};
Acts.budgetCopy = () => run(() => api('budgets', 'POST', { month: S.month }), 'Planejamento copiado.');
