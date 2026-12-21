/* The owner's page: clients, their monthly reports and daily numbers, and the blog. Everything is checked on the server (api/admin.php). */
(async () => {
  const $ = (q, box = document) => box.querySelector(q);
  const note = $('[data-note]'), list = $('[data-clients]'), DAY = 864e5;
  const say = (text = '', state = 'success') => { note.dataset.state = state; note.textContent = text; if (text) note.scrollIntoView({ block: 'nearest' }); };
  const pretty = (day) => new Date(`${day}T00:00:00Z`).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
  const today = () => new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Kolkata' }); // 2026-12-21

  function inside(on) {
    $('[data-login]').hidden = on;
    $('[data-inside]').hidden = $('[data-logout]').hidden = !on;
    $('h1').textContent = on ? 'Welcome back' : 'Owner login';
    if (!on) list.replaceChildren();
  }

  /* Sends one job; shows the error, or draws the new client list. Returns the answer when it worked. */
  let busy = false;
  async function send(data, file) { // with a file, data is the part after "?"
    if (busy) return null;
    busy = true;
    if (!file) say();
    const r = await fetch(`api/admin.php${file ? `?${new URLSearchParams(data)}` : ''}`, data && { method: 'POST', headers: { 'Content-Type': file ? 'application/octet-stream' : 'application/json' }, body: file || JSON.stringify(data), signal: AbortSignal.timeout(file ? 120000 : 20000) })
      .then(async (r) => ({ status: r.status, ...await r.json() })).catch(() => ({ status: 0, error: 'We can\'t reach the server. Please try again.' }));
    busy = false;
    if (r.status === 401) inside(false);
    if (r.status !== 200) { if (data || r.status !== 401) say(r.error, 'error'); return null; }
    if (r.clients) { inside(true); draw(r.clients); drawPosts(r.posts); }
    return r;
  }

  /* The PDF goes up in 1 MB pieces, so its size doesn't matter to the host. Returns true when all of it is there. */
  async function sendPdf(login, month, pdf) {
    const SIZE = 1024 * 1024;
    for (let at = 0; at < pdf.size; at += SIZE) {
      say(`Saving the PDF: ${Math.floor(at / pdf.size * 100)}%. Please keep this page open.`);
      if (!await send({ pdf: login, month, at, last: at + SIZE >= pdf.size ? 1 : 0 }, pdf.slice(at, at + SIZE))) return false;
    }
    return true;
  }

  const lastMonth = () => { const [y, m] = today().split('-').map(Number); return new Date(Date.UTC(y, m - 2, 1)).toISOString().slice(0, 7); };
  const monthName = (m) => new Date(`${m}-01T00:00:00Z`).toLocaleDateString('en-IN', { month: 'long', year: 'numeric', timeZone: 'UTC' });
  const shown = {}; // the month that is open for each client

  function reportForm(box, c) {
    const form = $('[data-report]', box), f = form.elements, places = $('[data-places]', form), safe = $('[data-safe]', form);
    const saved = () => c.reports.find((r) => r.month === f.month.value);
    const add = (p = {}) => {
      const set = $('template[data-place]').content.firstElementChild.cloneNode(true), name = $('[name="name"]', set);
      for (const x of set.querySelectorAll('[name]')) if (p[x.name] != null) x.value = p[x.name];
      const legend = () => { $('[data-legend]', set).textContent = name.value || 'New place'; };
      name.addEventListener('input', legend);
      legend();
      $('[data-remove]', set).addEventListener('click', () => { if (places.children.length > 1) set.remove(); else say('A report needs at least one place.', 'error'); });
      places.append(set);
      return name;
    };
    const fill = () => {
      const r = saved(), before = c.reports.find((x) => x.month < f.month.value) || c.reports[0];
      shown[c.login] = f.month.value;
      // a new month starts with the same places, ready for the new numbers
      places.replaceChildren();
      (r?.places || before?.places.map(({ name, kind }) => ({ name, kind })) || [{ name: c.name }]).forEach(add);
      $('[data-report-state]', form).textContent = r ? `Saved. The client can see it. ${r.pdf ? 'It has a PDF; choose a new one to replace it.' : 'It has no PDF.'}` : 'Not saved yet. Leave a number empty if you don\'t have it.';
      $('[data-delete-report]', form).hidden = !r;
      f.pdf.value = '';
      safe.hidden = true;
      f.safe.required = f.safe.checked = false;
    };
    f.month.max = today().slice(0, 7);
    f.month.value = shown[c.login] || lastMonth();
    f.month.addEventListener('change', () => { if (/^\d{4}-\d\d$/.test(f.month.value)) fill(); });
    f.pdf.addEventListener('change', () => { safe.hidden = !f.pdf.files.length; f.safe.required = !safe.hidden; });
    $('[data-add-place]', form).addEventListener('click', () => add().focus());
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const month = f.month.value, pdf = f.pdf.files[0];
      const rows = [...places.children].map((set) => Object.fromEntries([...set.querySelectorAll('[name]')].map((x) => [x.name, x.value])));
      if (!await send({ do: 'report', login: c.login, month, places: rows })) return;
      if (pdf && !await sendPdf(c.login, month, pdf)) return say(`The numbers are saved, but the PDF is not. ${note.textContent}`, 'error');
      say(`${c.name} can now see the ${monthName(month)} report.`);
    });
    $('[data-delete-report]', form).addEventListener('click', async () => {
      const month = f.month.value;
      if (confirm(`Delete the ${monthName(month)} report for ${c.name}, with its PDF? This can't be undone.`) && await send({ do: 'report-delete', login: c.login, month })) say(`Deleted the ${monthName(month)} report.`);
    });
    fill();
  }

  /* ---------- Blog ---------- */
  const post = $('[data-post]'), pf = post.elements;
  let editing = 0;
  function edit(p) {
    editing = p?.id || 0;
    post.reset();
    pf.title.value = p?.title || '';
    pf.body.value = p?.body || '';
    pf.day.value = p?.day || today();
    $('[data-post-title]').textContent = p ? 'Change this post' : 'New post';
    $('[type="submit"]', post).textContent = p ? 'Save changes' : 'Publish';
    $('[data-post-stop]').hidden = !p;
  }
  edit();
  $('[data-post-stop]').addEventListener('click', () => edit());

  /* Makes the photo smaller here first. This also removes the place and phone details hidden in it. */
  async function smaller(photo) {
    const img = await createImageBitmap(photo), k = Math.min(1, 1600 / Math.max(img.width, img.height));
    const canvas = Object.assign(document.createElement('canvas'), { width: Math.round(img.width * k), height: Math.round(img.height * k) });
    const pen = canvas.getContext('2d');
    pen.fillStyle = '#fff'; // see-through pictures get a white background
    pen.fillRect(0, 0, canvas.width, canvas.height);
    pen.drawImage(img, 0, 0, canvas.width, canvas.height);
    return new Promise((done) => canvas.toBlob(done, 'image/jpeg', 0.82));
  }

  post.addEventListener('submit', async (e) => {
    e.preventDefault();
    const day = pf.day.value, chosen = pf.photo.files[0], photo = chosen && await smaller(chosen).catch(() => null);
    if (chosen && !photo) return say('That photo can\'t be opened. Try another one.', 'error');
    const r = await send({ do: 'post', post: editing, title: pf.title.value, body: pf.body.value, day });
    if (!r) return;
    editing = r.post; // if the photo fails, trying again changes this post and doesn't add a second one
    if (photo && !await send({ photo: r.post }, photo)) return say(`The post is saved, but the photo is not. ${note.textContent}`, 'error');
    edit();
    say(day > today() ? `Saved. It appears on the blog on ${pretty(day)}.` : 'Your post is on the blog.');
  });

  function drawPosts(posts) {
    $('[data-no-posts]').hidden = posts.length > 0;
    $('[data-posts]').replaceChildren(...posts.map((p) => {
      const li = document.createElement('li'), later = p.day > today();
      const make = (tag, text, more) => { const x = Object.assign(document.createElement(tag), { textContent: text, ...more }); return x; };
      const words = make('p', ''), buttons = make('div', '', { className: 'admin__more' });
      words.append(make('strong', p.title), make('span', `${pretty(p.day)}${later ? ' · Waiting for its day' : ''}`, { className: 'hint' }));
      const change = make('button', 'Change', { type: 'button', className: 'btn btn--secondary' }), gone = make('button', 'Delete', { type: 'button', className: 'btn btn--secondary' });
      change.setAttribute('aria-label', `Change ${p.title}`);
      gone.setAttribute('aria-label', `Delete ${p.title}`);
      change.addEventListener('click', () => { edit(p); pf.title.focus(); });
      gone.addEventListener('click', async () => {
        if (!confirm(`Delete "${p.title}"? This can't be undone.`) || !await send({ do: 'post-delete', post: p.id })) return;
        if (editing === p.id) edit();
        say('Post deleted.');
      });
      if (!later) buttons.append(make('a', 'Read', { href: `blog/${p.slug}`, target: '_blank', className: 'btn btn--secondary', ariaLabel: `Read ${p.title}` }));
      buttons.append(change, gone);
      li.append(words, buttons);
      return li;
    }));
  }
  $('[data-tabs]').addEventListener('change', (e) => document.querySelectorAll('[data-tab]').forEach((x) => { x.hidden = x.dataset.tab !== e.target.value; }));

  function draw(clients) {
    const open = new Set([...list.children].filter((x) => x.open).map((x) => x.dataset.login));
    list.replaceChildren(...clients.map((c) => {
      const box = $('template[data-client]').content.firstElementChild.cloneNode(true), form = $('[data-day]', box), f = form.elements;
      box.dataset.login = c.login;
      box.open = open.has(c.login);
      $('[data-name]', box).textContent = c.name;
      $('[data-state]', box).textContent = `${c.login} · ${!c.active ? 'Login is off' : c.reports[0] ? `Latest report: ${monthName(c.reports[0].month)}` : c.last ? `Daily visits up to ${pretty(c.last)}` : 'No report yet'}`;
      reportForm(box, c);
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
    const { id, password: box } = e.target.elements, password = box.value;
    box.value = '';
    await send({ do: 'login', id: id.value, password });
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
