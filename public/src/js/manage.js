'use strict';
const ACCOUNT_TYPES = [['wallet', 'Carteira física', 'wallet'], ['checking', 'Conta corrente', 'landmark'], ['savings', 'Conta poupança', 'piggy-bank'], ['digital', 'Conta digital', 'smartphone'], ['salary', 'Conta salário', 'briefcase'], ['investment', 'Investimentos', 'trending-up'], ['emergency', 'Reserva de emergência', 'shield']];
const ICONS = ['tag', 'party-popper', 'utensils', 'shirt', 'car', 'gamepad-2', 'plane', 'house', 'heart-pulse', 'graduation-cap', 'ellipsis', 'shopping-cart', 'gift', 'dumbbell', 'paw-print', 'baby', 'book', 'music', 'film', 'coffee', 'bus', 'fuel', 'wrench', 'smartphone', 'laptop', 'briefcase', 'store', 'percent', 'trending-up', 'hand-coins', 'wallet', 'landmark', 'piggy-bank', 'shield'];

/* ---------- Contas ---------- */
Views.contas = async () => () => {
  view.innerHTML = `<div class="topbar"><h1>Contas</h1><button class="btn primary" data-act="accountNew">Nova</button></div>
    <section class="card">${S.meta.accounts.map((a) => `<button class="item ${a.archived ? 'archived' : ''}" data-act="accountEdit" data-id="${a.id}">${badge(a.icon, a.color)}<div><b>${esc(a.name)}</b><small>${esc(a.bank)} · ${ACCOUNT_TYPES.find((t) => t[0] === a.type)?.[1]}${a.archived ? ' · arquivada' : ''}<br>Saldo inicial ${money(a.initial_balance)} em ${brDate(a.initial_date)}</small></div><strong class="${a.balance < 0 ? 'neg' : ''}">${money(a.balance)}</strong></button>`).join('') || empty('Nenhuma conta.')}</section>
    <button class="btn" data-act="new" data-mode="transfer">Transferir entre contas</button>`;
};
function accountForm(a) {
  const v = a || { type: 'digital', bank: 'Nubank', color: '#8954D4', initial_date: S.meta.today };
  formSheet(a ? 'Editar conta' : 'Nova conta', field('Nome', input('name', v.name || '', 'required maxlength="80"')) +
    `<div class="row">${field('Tipo', select('type', ACCOUNT_TYPES.map((t) => [t[0], t[1]]), v.type))}${field('Banco', select('bank', BANKS.map((x) => [x, x]), v.bank))}</div>` +
    `<div class="row">${field('Saldo inicial', moneyInput('initial_balance', v.initial_balance))}${field('Data do saldo inicial', input('initial_date', v.initial_date, 'type="date" required'))}</div>` +
    `<div class="row">${field('Ícone', select('icon', ACCOUNT_TYPES.map((t) => [t[2], t[1]]), v.icon || 'smartphone'))}${field('Cor', input('color', v.color, 'type="color"'))}</div>` +
    (a ? `<label class="check"><input type="checkbox" name="archived" ${a.archived ? 'checked' : ''}>Arquivada</label>` : ''),
  (d) => api(a ? 'accounts/' + a.id : 'accounts', a ? 'PUT' : 'POST', d),
  a ? `<button type="button" class="link danger" data-act="accountDelete" data-id="${a.id}">Excluir conta</button>` : '');
}
Acts.accountNew = () => accountForm();
Acts.accountEdit = (el) => accountForm(S.meta.accounts.find((a) => a.id == el.dataset.id));
Acts.accountDelete = async (el) => { if (confirm('Excluir esta conta?') && await run(() => api('accounts/' + el.dataset.id, 'DELETE', {}), 'Conta excluída.')) closeSheet(); };

/* ---------- Categorias ---------- */
let catKind = 'expense';
Views.categorias = async () => () => {
  const list = S.meta.categories.filter((c) => c.kind === catKind);
  view.innerHTML = `<div class="topbar"><h1>Categorias</h1><button class="btn primary" data-act="catNew">Nova</button></div>
    <div class="row"><button class="btn ${catKind === 'expense' ? 'primary' : ''}" data-act="catKind" data-k="expense">Despesas</button><button class="btn ${catKind === 'income' ? 'primary' : ''}" data-act="catKind" data-k="income">Receitas</button></div>
    ${list.map((c) => `<section class="card ${c.archived ? 'archived' : ''}"><div class="item">${badge(c.icon, c.color)}<div><b>${esc(c.name)}</b><small>${c.kind === 'expense' ? (c.bucket === 'need' ? 'Essencial' : 'Não essencial') : 'Receita'}${c.archived ? ' · arquivada' : ''}</small></div>
      <span class="actions"><button class="icon-btn" data-act="catMove" data-id="${c.id}" data-d="-1" aria-label="Subir">↑</button><button class="icon-btn" data-act="catMove" data-id="${c.id}" data-d="1" aria-label="Descer">↓</button><button class="icon-btn" data-act="catEdit" data-id="${c.id}" aria-label="Editar">✎</button></span></div>
      <div class="chips">${S.meta.subcategories.filter((s) => s.category_id === c.id).map((s) => `<button class="chip ${s.archived ? 'archived' : ''}" data-act="subEdit" data-id="${s.id}">${esc(s.name)}</button>`).join('')}<button class="chip ghost" data-act="subNew" data-cat="${c.id}">+ subcategoria</button></div></section>`).join('')}`;
};
Acts.catKind = (el) => { catKind = el.dataset.k; render(); };
Acts.catMove = (el) => run(() => api(`categories/${el.dataset.id}/move`, 'POST', { dir: +el.dataset.d }));
function catForm(c) {
  const v = c || { color: '#8954D4', icon: 'tag', bucket: 'want' };
  formSheet(c ? 'Editar categoria' : 'Nova categoria', field('Nome', input('name', v.name || '', 'required maxlength="60"')) +
    `<div class="row">${field('Ícone', select('icon', ICONS.map((i) => [i, i]), v.icon))}${field('Cor', input('color', v.color, 'type="color"'))}</div>` +
    (catKind === 'expense' ? field('Classificação', select('bucket', [['need', 'Essencial (necessidade)'], ['want', 'Não essencial (desejo)']], v.bucket)) : '') +
    (c ? `<label class="check"><input type="checkbox" name="archived" ${c.archived ? 'checked' : ''}>Arquivada</label>` : ''),
  (d) => api(c ? 'categories/' + c.id : 'categories', c ? 'PUT' : 'POST', { ...d, kind: catKind }));
}
Acts.catNew = () => catForm();
Acts.catEdit = (el) => catForm(S.meta.categories.find((c) => c.id == el.dataset.id));
Acts.subNew = (el) => formSheet('Nova subcategoria', field('Nome', input('name', '', 'required maxlength="60"')), (d) => api('subcategories', 'POST', { ...d, category_id: +el.dataset.cat }));
Acts.subEdit = (el) => {
  const s = S.meta.subcategories.find((x) => x.id == el.dataset.id);
  formSheet('Editar subcategoria', field('Nome', input('name', s.name, 'required maxlength="60"')) + `<label class="check"><input type="checkbox" name="archived" ${s.archived ? 'checked' : ''}>Arquivada</label>`,
    (d) => api('subcategories/' + s.id, 'PUT', d));
};

/* ---------- Recorrentes ---------- */
Views.recorrentes = async () => {
  const d = await api('recurring');
  return () => {
    S.recurring = d.items;
    view.innerHTML = `<div class="topbar"><h1>Recorrentes</h1><button class="btn primary" data-act="new" data-mode="recurring">Nova</button></div>
      <p class="muted">Os lançamentos são criados como pendentes quando você abre o sistema.</p>
      <section class="card">${d.items.map((r) => `<div class="item ${r.active ? '' : 'archived'}">${badge(r.icon, r.color)}<div><b>${esc(r.description)}</b><small>${FREQ.find((f) => f[0] === r.frequency)[1]} · ${r.active ? 'próxima ' + brDate(r.next_date) : 'pausada'}</small>
        <span class="actions"><button class="link" data-act="recEdit" data-id="${r.id}">Editar</button><button class="link" data-act="recToggle" data-id="${r.id}">${r.active ? 'Pausar' : 'Retomar'}</button><button class="link danger" data-act="recDelete" data-id="${r.id}">Excluir</button></span></div>
        <strong class="${r.type === 'income' ? 'pos' : 'neg'}">${money(r.amount)}</strong></div>`).join('') || empty('Nenhuma recorrência. Cadastre Netflix, aluguel, internet...', 'repeat')}</section>`;
  };
};
Acts.recEdit = (el) => txForm('recurring', S.recurring.find((r) => r.id == el.dataset.id));
Acts.recToggle = (el) => run(() => api('recurring/' + el.dataset.id, 'POST', {}), 'Atualizado.');
Acts.recDelete = (el) => { if (confirm('Excluir a recorrência? Pendências futuras serão removidas.')) run(() => api('recurring/' + el.dataset.id, 'DELETE', {}), 'Excluída.'); };

/* ---------- Mais, configurações, perfil ---------- */
Views.mais = async () => () => {
  const items = [['graficos', 'chart-column', 'Gráficos'], ['contas', 'landmark', 'Contas'], ['cartoes', 'credit-card', 'Cartões de crédito'], ['categorias', 'tags', 'Categorias'], ['metas', 'target', 'Metas financeiras'], ['recorrentes', 'repeat', 'Despesas recorrentes'], ['relatorios', 'file-text', 'Relatórios'], ['configuracoes', 'settings', 'Configurações'], ['perfil', 'user', 'Perfil']];
  view.innerHTML = `<div class="topbar"><h1>Mais</h1></div><div class="menu card">${items.map(([r, i, l]) => `<a href="#${r}"><i data-lucide="${i}"></i>${l}</a>`).join('')}<button data-act="logout"><i data-lucide="log-out"></i>Sair</button></div>`;
};
let installPrompt = null;
window.addEventListener('beforeinstallprompt', (ev) => { ev.preventDefault(); installPrompt = ev; });
Views.configuracoes = async () => () => {
  view.innerHTML = `<div class="topbar"><h1>Configurações</h1></div>
    <section class="card"><h2>Aparência</h2><div class="row"><button class="btn" data-act="theme" data-t="dark">Tema escuro</button><button class="btn" data-act="theme" data-t="light">Tema claro</button></div>
    <button class="btn" data-act="hide">${S.hide ? 'Mostrar' : 'Ocultar'} valores</button></section>
    <section class="card"><h2>Instalar aplicativo</h2><p class="muted">Android: toque em Instalar ou use o menu do Chrome → Instalar app. iPhone: no Safari, toque em Compartilhar → Adicionar à Tela de Início.</p><button class="btn primary" data-act="install">Instalar</button></section>`;
};
Acts.theme = (el) => run(() => api('settings', 'PUT', { theme: el.dataset.t }));
Acts.install = () => { if (installPrompt) { installPrompt.prompt(); installPrompt = null; } else toast('Use o menu do navegador para instalar.'); };
Views.perfil = async () => {
  const u = S.meta.user;
  const users = u.role === 'admin' ? (await api('users')).users : [];
  return () => {
    view.innerHTML = `<div class="topbar"><h1>Perfil</h1></div>
      <section class="card"><form id="profile"><p class="muted">${esc(u.email)}</p>${field('Nome', input('name', u.name, 'required maxlength="100"'))}<button class="btn primary" type="submit">Salvar nome</button></form></section>
      <section class="card"><h2>Alterar senha</h2><form id="password">${field('Senha atual', input('current', '', 'type="password" required autocomplete="current-password"'))}${field('Nova senha', input('password', '', 'type="password" required minlength="8" maxlength="72" autocomplete="new-password"'))}<button class="btn primary" type="submit">Alterar senha</button></form></section>
      ${u.role === 'admin' ? `<section class="card"><h2>Usuários</h2><p class="muted">Somente dados cadastrais. Dados financeiros são privados.</p>${users.map((x) => `<div class="item"><div><b>${esc(x.name)}</b><small>${esc(x.email)} · ${x.role === 'admin' ? 'administrador' : x.active ? 'ativo' : 'bloqueado'}</small>
        ${x.id !== u.id ? `<span class="actions"><button class="link" data-act="userToggle" data-id="${x.id}" data-on="${x.active ? '' : '1'}">${x.active ? 'Bloquear' : 'Ativar'}</button><button class="link danger" data-act="userDelete" data-id="${x.id}">Excluir</button></span>` : ''}</div></div>`).join('')}</section>` : ''}
      <button class="btn" data-act="logout">Sair</button>`;
    onSubmit($('#profile'), (d) => api('profile', 'PUT', d));
    $('#password').addEventListener('submit', async (ev) => {
      ev.preventDefault();
      try { await api('password', 'POST', Object.fromEntries(new FormData(ev.target))); location.reload(); }
      catch (e) { toast(e.message, true); }
    });
    view.querySelectorAll('#profile [type=submit]').forEach((b) => { b.disabled = false; });
  };
};
Acts.userToggle = (el) => run(() => api('users/' + el.dataset.id, 'PUT', { active: !!el.dataset.on }), 'Usuário atualizado.');
Acts.userDelete = (el) => { if (confirm('Excluir o usuário e todos os dados dele? Não há como desfazer.')) run(() => api('users/' + el.dataset.id, 'DELETE', {}), 'Usuário excluído.'); };
