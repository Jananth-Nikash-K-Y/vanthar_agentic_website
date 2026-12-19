/* DEMO ONLY. This check runs in the browser and protects nothing: the report holds sample numbers.
   Real client logins must be checked on a server. Never put a real name or password in this file. */
(() => {
  const form = document.querySelector('[data-login]');
  const error = document.getElementById('login-error');
  const out = document.querySelector('[data-out]');
  if (location.hash === '#logged-out') { out.dataset.state = 'success'; out.textContent = 'You are logged out. See you soon!'; }
  form.noValidate = true;
  form.addEventListener('submit', (e) => {
    e.preventDefault();
    const { user, pass } = form.elements;
    const ok = user.value.trim().toLowerCase() === 'demo' && pass.value === 'demo';
    error.textContent = ok ? '' : !user.value.trim() || !pass.value ? 'Please fill both boxes.' : 'That did not match. Use demo and demo.';
    for (const f of [user, pass]) f.setAttribute('aria-invalid', String(!ok));
    if (!ok) { pass.value = ''; return (user.value.trim() ? pass : user).focus(); }
    try { sessionStorage.setItem('demo-login', '1'); } catch { error.textContent = 'Please allow site storage to open the demo.'; return; }
    location.href = 'report.html';
  });
})();
