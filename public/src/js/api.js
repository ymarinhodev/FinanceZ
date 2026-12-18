'use strict';
/* Comunicação com o backend e formatação */
async function api(path, method = 'GET', body) {
  let res;
  try {
    res = await fetch('/api/' + path, {
      method, credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': document.querySelector('meta[name=csrf]').content },
      body: body ? JSON.stringify(body) : undefined
    });
  } catch { throw new Error('Sem conexão. É preciso estar online para sincronizar.'); }
  const data = await res.json().catch(() => ({ error: 'Resposta inválida do servidor.' }));
  if (res.status === 401) { location.href = '/'; }
  if (!res.ok) throw new Error(data.error || 'Erro inesperado.');
  return data;
}
const BRL = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });
const money = (c) => (window.S && S.hide) ? 'R$ ••••' : BRL.format((Number(c) || 0) / 100);
const centsToInput = (c) => c ? (c / 100).toFixed(2).replace('.', ',') : '';
function parseMoney(text) {
  let t = String(text || '').replace(/[^\d.,-]/g, '');
  if (t.includes(',')) t = t.replace(/\./g, '').replace(',', '.');
  else if (!/^-?\d+\.\d{1,2}$/.test(t)) t = t.replace(/\./g, '');
  const n = Math.round(parseFloat(t) * 100);
  return Number.isFinite(n) ? n : 0;
}
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const brDate = (d) => d ? d.slice(0, 10).split('-').reverse().join('/') : '';
const isoDate = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const MONTHS = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
const monthName = (ym) => `${MONTHS[+ym.slice(5, 7) - 1]} de ${ym.slice(0, 4)}`;
