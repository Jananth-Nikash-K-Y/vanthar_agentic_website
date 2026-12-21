/* The owner's page: add clients and their daily numbers. Everything is checked on the server (api/admin.php). */
(async () => {
  const $ = (q, box = document) => box.querySelector(q);
  const note = $('[data-note]'), list = $('[data-clients]'), DAY = 864e5;
  const say = (text = '', state = 'success') => { note.dataset.state = state; note.textContent = text; if (text) note.scrollIntoView({ block: 'nearest' }); };
  const pretty = (day) => new Date(`${day}T00:00:00Z`).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
  const today = () => new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Kolkata' }); // 2026-12-21

  function inside(on) {
    $('[data-login]').hidden = on;
    $('[data-inside]').hidden = $('[data-logout]').hidden = !on;
    if (!on) list.replaceChildren();
  }

  /* Sends one job; shows the error, or draws the new client list. Returns the answer when it worked. */
  let busy = false;
  async function send(data) {
    if (busy) return null;
    busy = true;
    say();
    const r = await fetch('api/admin.php', data && { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data), signal: AbortSignal.timeout(20000) })
      .then(async (r) => ({ status: r.status, ...await r.json() })).catch(() => ({ status: 0, error: 'We can\'t reach the server. Please try again.' }));
    busy = false;
    if (r.status === 401) inside(false);
    if (r.status !== 200) { if (data || r.status !== 401) say(r.error, 'error'); return null; }
    if (r.clients) { inside(true); draw(r.clients); }
    return r;
  }

  function draw(clients) {
    const open = new Set([...list.children].filter((x) => x.open).map((x) => x.dataset.login));
    list.replaceChildren(...clients.map((c) => {
      const box = $('template[data-client]').content.firstElementChild.cloneNode(true), form = $('[data-day]', box), f = form.elements;
      box.dataset.login = c.login;
      box.open = open.has(c.login);
      $('[data-name]', box).textContent = c.name;
      $('[data-state]', box).textContent = `${c.login} · ${!c.active ? 'Login is off' : !c.last ? 'No numbers yet' : `Up to ${pretty(c.last)}${c.days < 7 ? `. Report opens after ${7 - c.days} more day${c.days === 6 ? '' : 's'} in a row` : ''}`}`;
      const next = c.last ? new Date(Date.parse(c.last) + DAY).toISOString().slice(0, 10) : today();
      f.day.max = today();
      f.day.value = next > today() ? today() : next; // the day after the latest one
      form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const day = f.day.value;
        if (await send({ do: 'days', login: c.login, csv: [day, f.phone.value, f.computer.value, f.enquiries.value].join() })) say(`Saved ${pretty(day)} for ${c.name}.`);
      });
      $('[data-file]', box).addEventListener('change', async (e) => {
        const csv = await e.target.files[0]?.text();
        e.target.value = '';
        const r = csv !== undefined && await send({ do: 'days', login: c.login, csv });
        if (r) say(`Saved ${r.saved} days for ${c.name}.`);
      });
      $('[data-password]', box).addEventListener('click', async () => {
        if (!confirm(`Make a new password for ${c.name}? The old one stops working.`)) return;
        const r = await send({ do: 'password', login: c.login });
        if (r) tell(c.name, c.login, r.password);
      });
      const active = $('[data-active]', box);
      active.textContent = c.active ? 'Switch login off' : 'Switch login on';
      active.addEventListener('click', async () => { if (await send({ do: 'active', login: c.login, on: !c.active })) say(`Login for ${c.name} is ${c.active ? 'off' : 'on'}.`); });
      return box;
    }));
    $('[data-add]').open ||= !clients.length;
  }

  const tell = (name, login, password) => say(`${name} can log in now. Login: ${login}  Password: ${password}  Copy it now: it is shown only once.`);

  $('[data-login]').addEventListener('submit', async (e) => {
    e.preventDefault();
    const box = e.target.elements.password, password = box.value;
    box.value = '';
    await send({ do: 'login', password });
  });
  $('[data-add] form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const { login, name } = Object.fromEntries(new FormData(e.target)), r = await send({ do: 'add', login, name });
    if (!r) return;
    e.target.reset();
    $('[data-add]').open = false;
    tell(name, login, r.password);
  });
  $('[data-logout]').addEventListener('click', async () => { if (await send({ do: 'logout' })) { inside(false); say('You are logged out.'); } });
  addEventListener('pageshow', (e) => { if (e.persisted) location.reload(); });
  if (!await send() && $('[data-inside]').hidden) $('[data-login]').hidden = false;
})();
