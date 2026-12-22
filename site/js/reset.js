/* Ask for a new password, or choose one with the link from the mail. The code is after the # so it is never sent in an address. */
(() => {
  const $ = (q) => document.querySelector(q);
  const code = /^#[0-9a-f]{64}$/.test(location.hash) ? location.hash.slice(1) : '';
  if (code) history.replaceState(null, '', location.pathname);
  $('[data-ask]').hidden = !!code;
  $('[data-new]').hidden = !code;
  if (code) $('h1').textContent = 'Choose a new password';
  const send = (body) => fetch('api/auth.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body), signal: AbortSignal.timeout(20000) })
    .then((r) => r.json()).catch(() => ({ error: 'We can\'t reach the server. Check your internet and try again.' }));
  const on = (form, job) => form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const button = form.querySelector('[type="submit"]'), note = form.querySelector('[role="status"]');
    const say = (state, text) => { note.dataset.state = state; note.textContent = text; };
    button.disabled = true;
    await job(Object.fromEntries(new FormData(form)), say);
    button.disabled = false;
  });
  on($('[data-ask]'), async ({ who }, say) => {
    const r = await send({ do: 'forgot', who });
    say(r.ok ? 'success' : 'error', r.ok ? 'If we know that login and have an email for it, a link is on its way. It works for 30 minutes. No mail? Ask us on WhatsApp.' : r.error);
  });
  on($('[data-new]'), async ({ password, again }, say) => {
    if (password !== again) return say('error', 'The two passwords are not the same.');
    const r = await send({ do: 'reset', code, password });
    if (!r.role) return say('error', r.error || 'That didn\'t work. Please try again.');
    say('success', 'Your new password is saved. Taking you to the login page.');
    setTimeout(() => location.replace(r.role === 'client' ? 'login' : 'team/'), 1500);
  });
})();
