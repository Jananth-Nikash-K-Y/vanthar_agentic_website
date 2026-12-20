/* The demo opens with one tap and protects nothing: the report holds public and sample numbers.
   Real client logins must be checked on a server. Never put a real name or password in this file. */
(() => {
  const out = document.querySelector('[data-out]');
  const t = window.t || ((s) => s);
  const say = (state, text) => { out.dataset.state = state; out.textContent = text; };
  const bye = () => { if (location.hash === '#logged-out') say('success', t('You are logged out. See you soon!')); };
  bye();
  addEventListener('translated', bye);
  document.querySelector('[data-demo]').addEventListener('click', () => {
    try { sessionStorage.setItem('demo-login', '1'); } catch { return say('error', t('Please allow site storage to open the demo.')); }
    location.href = 'report';
  });
})();
