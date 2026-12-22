/* The demo opens with one tap and protects nothing: the report holds public and sample numbers.
   Client logins are checked on the server (api/auth.php). Never put a real name or password in this file. */
(() => {
  const out = document.querySelector('[data-out]');
  const t = window.t || ((s) => s);
  const say = (state, text) => { out.dataset.state = state; out.textContent = text; };
  const bye = () => { if (location.hash === '#logged-out') say('success', t('You are logged out. See you soon!')); };
  bye();
  document.querySelector('[data-demo]').addEventListener('click', () => {
    try { sessionStorage.setItem('demo-login', '1'); } catch { return say('error', t('Please allow site storage to open the demo.')); }
    location.href = 'report';
  });

  const form = document.querySelector('[data-client]'), error = form.querySelector('[data-error]'), button = form.querySelector('button');
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    button.disabled = true;
    error.textContent = '';
    const r = await fetch('api/auth.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ do: 'login', area: 'client', ...Object.fromEntries(new FormData(form)) }), signal: AbortSignal.timeout(15000) })
      .then((r) => r.json()).catch(() => ({}));
    button.disabled = false;
    if (r.ok) {
      try { sessionStorage.removeItem('demo-login'); } catch { /* storage blocked: there is no demo to end */ }
      location.href = 'report';
      return;
    }
    error.dataset.state = 'error';
    error.textContent = r.error || 'We can\'t log you in right now. Please try again soon.';
    form.elements.password.value = '';
    form.elements.password.focus();
  });
})();
