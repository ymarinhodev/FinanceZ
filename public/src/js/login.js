'use strict';
const form = document.querySelector('[data-auth]');
if (form) {
  form.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const btn = form.querySelector('button'), err = form.querySelector('.form-error');
    btn.disabled = true; 
    err.textContent = '';
    
    // Captura o token CSRF com segurança caso o meta tag exista na página
    const csrfMeta = document.querySelector('meta[name=csrf]');
    const csrfToken = csrfMeta ? csrfMeta.content : '';

    try {
      const res = await fetch('/api/' + form.dataset.auth, {
        method: 'POST',
        headers: { 
          'Content-Type': 'application/json', 
          'X-CSRF-Token': csrfToken 
        },
        body: JSON.stringify(Object.fromEntries(new FormData(form)))
      });
      const data = await res.json();
      if (!res.ok) throw new Error(data.error || 'Erro na requisição.');
      location.href = data.redirect || '/';
    } catch (e) {
      err.textContent = e.message && !(e instanceof TypeError) ? e.message : 'Sem conexão. Tente novamente.';
      btn.disabled = false;
    }
  });
}

if ('serviceWorker' in navigator) {
  navigator.serviceWorker.register('/service-worker.js').catch(() => {});
}