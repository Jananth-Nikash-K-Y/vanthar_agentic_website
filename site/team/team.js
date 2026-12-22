/* The team area. Each page is drawn from api/team.php. Everything from the server is shown as plain text, never as HTML. */
import { pdfPages } from './pdf.js';

const $ = (q, from = document) => from.querySelector(q);
const API = '../api/team.php';
let me = null, turn = 0;

/* ---------- Small helpers ---------- */
function h(tag, props = {}, ...kids) {
  const e = document.createElement(tag);
  for (const [k, v] of Object.entries(props)) {
    if (v == null || v === false) continue;
    if (k.startsWith('on')) e.addEventListener(k.slice(2), v);
    else if (k.startsWith('data-') || k.startsWith('aria-') || k === 'for' || k === 'colspan' || k === 'role') e.setAttribute(k, v === true ? '' : v);
    else e[k] = v;
  }
  e.append(...kids.flat().filter((x) => x != null && x !== false));
  return e;
}
const field = (label, input) => h('label', {}, label, input);
const pick = (name, options, value) => h('select', { name }, options.map(([v, t]) => h('option', { value: v, selected: v === value }, t)));
const num = (n) => Number(n).toLocaleString('en-IN', { maximumFractionDigits: 2 });
const show = (m) => (m.unit === '%' ? `${num(m.value)}%` : m.unit + num(m.value));
const month = (m) => new Date(`${m}-01T00:00:00Z`).toLocaleDateString('en-IN', { month: 'long', year: 'numeric', timeZone: 'UTC' });
const when = (t) => new Date(t.replace(' ', 'T') + '+05:30').toLocaleString('en-IN', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });
const today = () => new Date(Date.now() + 198e5).toISOString().slice(0, 10); // India time
const lastMonth = () => { const d = new Date(`${today().slice(0, 7)}-01T00:00:00Z`); d.setUTCMonth(d.getUTCMonth() - 1); return d.toISOString().slice(0, 7); };
const size = (b) => (b >= 2 ** 30 ? `${num((b / 2 ** 30).toFixed(1))} GB` : b >= 2 ** 20 ? `${num((b / 2 ** 20).toFixed(1))} MB` : `${Math.ceil(b / 1024)} KB`);
const KIND = { school: 'School', college: 'College', clinic: 'Hospital or clinic', shop: 'Shop', jeweller: 'Jeweller', workshop: 'Workshop', other: 'Other' };
const ASKS = { idea: 'Suggestion', better: 'To improve', problem: 'Problem' };
const kinds = (v) => pick('kind', me.kinds.map((k) => [k, KIND[k] || k]), v);
const tag = (text, look = '') => h('span', { className: `tag ${look}` }, text);
const state = (r) => (r.state === 'published' ? tag('Published', 'good') : r.state === 'reading' ? tag('Being read', 'info') : tag(r.review ? `${r.review} to check` : 'Not published', 'warn'));
const empty = (text) => h('p', { className: 'empty' }, text);
const card = (title, ...kids) => h('section', { className: 'card' }, h('h2', {}, title), ...kids);
const wide = (e) => { e.classList.add('wide'); return e; };
const table = (heads, rows, none) => (rows.length ? h('div', { className: 'scroll' }, h('table', { className: 'cards' }, h('thead', {}, h('tr', {}, heads.map((x) => h('th', { scope: 'col' }, x)))), h('tbody', {}, rows))) : empty(none));

function toast(text, bad = false) {
  const t = $('[data-toast]');
  t.dataset.state = bad ? 'error' : '';
  t.textContent = text;
  clearTimeout(toast.t);
  toast.t = setTimeout(() => { t.textContent = ''; }, bad ? 9000 : 4000);
}

async function call(url, options = {}, ms = 30000) {
  const r = await fetch(url, { ...options, signal: AbortSignal.timeout(ms) }).catch(() => null);
  if (!r) throw new Error('We can\'t reach the server. Check your internet and try again.');
  const d = await r.json().catch(() => ({}));
  if (r.status === 401 && me) { me = null; login('You were logged out. Please log in again.'); }
  if (!r.ok) throw new Error(d.error || 'Something went wrong. Please try again.');
  return d;
}
const get = (q, more = {}) => call(`${API}?${new URLSearchParams({ q, ...more })}`);
const act = (body, ms) => call(API, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }, ms);
const auth = (body) => call('../api/auth.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ area: 'team', ...body }) });

/* A form that says what happened, and can't be sent twice. */
function form(job, ...kids) {
  return h('form', { onsubmit: async (e) => {
    e.preventDefault();
    const f = e.currentTarget, b = f.querySelectorAll('button');
    b.forEach((x) => { x.disabled = true; });
    try { await job(Object.fromEntries(new FormData(f)), f); } catch (x) { toast(x.message, true); }
    b.forEach((x) => { x.disabled = false; });
  } }, ...kids);
}
function button(text, job, look = '') {
  return h('button', { type: 'button', className: look, onclick: async (e) => {
    const b = e.currentTarget;
    b.disabled = true;
    try { await job(); } catch (x) { toast(x.message, true); }
    b.disabled = false;
  } }, text);
}
const sure = (text) => { if (!confirm(text)) throw new Error('Nothing was changed.'); };
const secret = (login, password) => h('div', { className: 'callout', role: 'status' }, h('p', {}, `Password for ${login}. It is shown only now, so copy it and give it to the person yourself.`), h('p', { className: 'secret' }, password));

/* ---------- Pages ---------- */
const pages = {
  async ''() {
    const d = await get('home');
    return [h('div', { className: 'head' }, h('h1', {}, 'Today')),
      card('Reports to finish', table(['Client', 'Month', 'State', 'Numbers'], d.waiting.map((r) => h('tr', {}, h('td', {}, h('a', { href: `#/report/${r.id}` }, r.client)), h('td', {}, month(r.month)), h('td', {}, state(r)), h('td', {}, String(r.numbers)))), 'Nothing is waiting.')),
      h('div', { className: 'cols' },
        card(`No published report for ${month(d.month)}`, d.missing.length ? h('ul', { className: 'items' }, d.missing.map((c) => h('li', {}, h('a', { href: `#/client/${c.id}` }, c.name)))) : empty(d.clients ? 'Every client has one.' : 'Add your first client under Clients.')),
        card(`Messages from clients${d.open ? ` (${d.open} open)` : ''}`, messages(d.requests)))];
  },

  async clients(_, params) {
    const search = params.get('search') || '', d = await get('clients', { search, page: params.get('page') || 1 });
    const to = (page) => `#/clients?${new URLSearchParams({ ...(search && { search }), page })}`;
    const out = h('div');
    return [h('div', { className: 'head' }, h('h1', {}, `Clients (${d.total})`), h('form', { className: 'row', role: 'search', onsubmit: (e) => { e.preventDefault(); location.hash = `#/clients?${new URLSearchParams({ search: e.currentTarget.search.value })}`; } }, h('input', { name: 'search', type: 'search', value: search, placeholder: 'Name or login', 'aria-label': 'Search clients', maxLength: 80 }), h('button', {}, 'Search'))),
      h('section', { className: 'card' }, table(['Client', 'Kind', 'Latest report', 'Waiting', 'Messages'], d.clients.map((c) => h('tr', {}, h('td', {}, h('a', { href: `#/client/${c.id}` }, c.name), ' ', !c.active && tag('Off')), h('td', {}, KIND[c.kind]), h('td', {}, c.latest ? month(c.latest) : '–'), h('td', {}, c.waiting ? tag(`${c.waiting} to finish`, 'warn') : '–'), h('td', {}, c.messages ? tag(`${c.messages} open`, 'info') : '–'))), search ? 'No client has that name.' : 'No clients yet. Add the first one below.'),
        d.pages > 1 && h('div', { className: 'row' }, d.page > 1 && h('a', { className: 'button', href: to(d.page - 1) }, 'Back'), h('p', { className: 'muted' }, `Page ${d.page} of ${d.pages}`), d.page < d.pages && h('a', { className: 'button', href: to(d.page + 1) }, 'Next'))),
      card('Add a client', form(async (v, f) => {
        const r = await act({ do: 'client-add', ...v });
        out.replaceChildren(secret(v.login, r.password), h('p', {}, h('a', { href: `#/client/${r.client}` }, `Open ${v.name}`)));
        f.reset();
      }, h('div', { className: 'row' }, field('Client name', h('input', { name: 'name', maxLength: 80, required: true })), field('Kind', kinds('school')), field('Login name', h('input', { name: 'login', pattern: '[A-Za-z0-9._\\-]{3,40}', title: '3 to 40 letters, numbers, dots or dashes', autocapitalize: 'none', required: true })), field('Email (for the ready mail and password reset)', h('input', { name: 'email', type: 'email', maxLength: 200 })), h('button', { className: 'main' }, 'Add client'))), out)];
  },

  async client(id) {
    const c = await get('client', { id }), out = h('div');
    return [h('div', { className: 'head' }, h('h1', {}, c.name, ' ', !c.active && tag('Off')), h('a', { href: `#/log?client=${c.id}` }, 'Change log')),
      upload(c),
      h('div', { className: 'cols' },
        card('Reports', table(['Month', 'State', 'File', 'Published'], c.reports.map((r) => h('tr', {}, h('td', {}, h('a', { href: `#/report/${r.id}` }, month(r.month))), h('td', {}, state(r)), h('td', {}, r.file_type ? r.file_type.toUpperCase() : 'Typed'), h('td', { className: 'muted' }, r.published_at ? `${r.published_by}, ${when(r.published_at)}` : '–'))), 'No reports yet. Upload the first one above.'),
          h('details', {}, h('summary', {}, 'No file? Type a month by hand'), form(async (v) => { const r = await act({ do: 'report-start', client: c.id, month: v.month }); await act({ do: 'place-add', report: r.id, name: c.name, kind: c.kind }); location.hash = `#/report/${r.id}`; }, h('div', { className: 'row' }, field('Month', h('input', { name: 'month', type: 'month', value: lastMonth(), max: today().slice(0, 7), required: true })), h('button', {}, 'Start'))))),
        chat(c),
        wide(card('Logins', table(['Login', 'Name and email', ''], c.logins.map((u) => h('tr', {}, h('td', {}, u.login, ' ', !u.active && tag('Off')), h('td', {}, person(u)), h('td', {}, button('New password', async () => { sure(`Make a new password for ${u.login}? The old one stops working at once.`); out.replaceChildren(secret(u.login, (await act({ do: 'user-password', id: u.id })).password)); })))), 'No logins.'), out,
          h('details', {}, h('summary', {}, 'Add a login for this client'), form(async (v, f) => { out.replaceChildren(secret(v.login, (await act({ do: 'user-add', client: c.id, ...v })).password)); f.reset(); }, h('div', { className: 'row' }, field('Person\'s name', h('input', { name: 'name', maxLength: 80, required: true })), field('Login name', h('input', { name: 'login', pattern: '[A-Za-z0-9._\\-]{3,40}', autocapitalize: 'none', required: true })), field('Email', h('input', { name: 'email', type: 'email', maxLength: 200 })), h('button', {}, 'Add login')))))),
        card('Numbers this client sees', h('p', { className: 'muted' }, 'Nothing ticked means all of them.'), form(async (_, f) => { await act({ do: 'client-metrics', id: c.id, names: [...f.querySelectorAll(':checked')].map((x) => x.value) }); toast('Saved.'); }, h('fieldset', { className: 'cols' }, c.metrics.map((m) => h('label', { className: 'check' }, h('input', { type: 'checkbox', value: m.name, checked: c.chosen.includes(m.name) }), m.label))), h('button', {}, 'Save')),
          c.names.length > 0 && h('details', {}, h('summary', {}, `Names we learned (${c.names.length})`), h('ul', { className: 'items' }, c.names.map((n) => h('li', {}, h('span', {}, `"${n.written}" means ${me.labels[n.name] || n.name}`), button('Forget', async () => { await act({ do: 'name-forget', id: c.id, written: n.written }); draw(); })))))),
        card('Details', form(async (v, f) => { await act({ do: 'client-change', id: c.id, name: v.name, kind: v.kind, active: f.elements.active.checked }); toast('Saved.'); draw(); }, h('div', { className: 'row' }, field('Name', h('input', { name: 'name', value: c.name, maxLength: 80, required: true })), field('Kind', kinds(c.kind)), h('label', { className: 'check' }, h('input', { type: 'checkbox', name: 'active', checked: !!c.active }), 'Can log in'), h('button', {}, 'Save'))),
          h('details', {}, h('summary', {}, `Daily website visits (${c.days.count} days)`), h('p', { className: 'muted' }, 'A CSV file with day,phone,computer,enquiries. Example: 2026-12-01,40,22,3'), form(async (_, f) => { const r = await act({ do: 'days', id: c.id, csv: await f.elements.csv.files[0].text() }); toast(`${r.saved} days saved.`); draw(); }, h('div', { className: 'row' }, field('CSV file', h('input', { name: 'csv', type: 'file', accept: '.csv,text/csv', required: true })), h('button', {}, 'Save days'))))))];
  },

  async report(id) { return report(await get('report', { id })); },

  async log(_, params) {
    const client = params.get('client') || '', page = +(params.get('page') || 1), d = await get('changes', { client, page });
    const to = (p) => `#/log?${new URLSearchParams({ ...(client && { client }), page: p })}`;
    return [h('div', { className: 'head' }, h('h1', {}, 'Change log'), client && h('a', { href: '#/log' }, 'Show all clients')),
      h('section', { className: 'card' }, table(['When', 'Who', 'Client', 'What', 'Before', 'After'], d.changes.map((x) => h('tr', {}, h('td', {}, when(x.at)), h('td', {}, x.who, x.via === 'chat' && [' ', tag('AI chat', 'info')]), h('td', {}, x.client || '–'), h('td', {}, x.what), h('td', { className: 'words' }, x.old_value ?? '–'), h('td', { className: 'words' }, x.new_value ?? '–'))), 'Nothing has been changed yet.'),
        (d.more || page > 1) && h('div', { className: 'row' }, page > 1 && h('a', { className: 'button', href: to(page - 1) }, 'Newer'), d.more && h('a', { className: 'button', href: to(page + 1) }, 'Older')))];
  },

  async website() {
    const d = await get('site');
    const post = (p) => form(async (v, f) => {
      const r = await act({ do: 'post', id: p?.id || 0, title: v.title, body: v.body, day: v.day });
      const file = f.elements.photo.files[0];
      if (file) await call(`${API}?photo=${r.id}`, { method: 'POST', body: await jpeg(file) }, 60000);
      toast(v.day > today() ? 'Saved. It appears on that day.' : 'Your post is on the blog.');
      draw();
    }, h('div', { className: 'stack' }, field('Title', h('input', { name: 'title', value: p?.title || '', maxLength: 120, required: true })), field('Text (an empty line starts a paragraph, "# " a heading, "- " a list)', h('textarea', { name: 'body', rows: 7, value: p?.body || '', maxLength: 20000, required: true })), h('div', { className: 'row' }, field('Day', h('input', { name: 'day', type: 'date', value: p?.day || today(), required: true })), field(p?.photo ? 'Another photo' : 'Photo', h('input', { name: 'photo', type: 'file', accept: 'image/*' })), h('button', { className: 'main' }, 'Save post'), p && button('Delete', async () => { sure(`Delete "${p.title}"? This can't be undone.`); await act({ do: 'post-delete', id: p.id }); draw(); }, 'danger'))));
    return [h('div', { className: 'head' }, h('h1', {}, 'Website')),
      h('div', { className: 'cols' }, card('New blog post', post()), card(`Messages from clients`, messages(d.requests))),
      card('Blog posts', d.posts.length ? h('div', {}, d.posts.map((p) => h('details', {}, h('summary', {}, `${p.title} · ${p.day}`, ' ', p.day > today() && tag('Later', 'info')), post(p)))) : empty('No posts yet.')),
      card('What we achieved, on the home page', h('ul', { className: 'items' }, d.wins.map((w) => h('li', {}, h('span', {}, h('strong', {}, w.name), ` ${w.about}: ${w.body}`), button('Take off', async () => { sure(`Take ${w.name} off the website?`); await act({ do: 'win-delete', id: w.id }); draw(); }, 'danger')))),
        form(async (v, f) => { await act({ do: 'win', name: v.name, about: v.about, body: v.body, allowed: f.elements.allowed.checked }); toast('It is on the home page.'); draw(); }, h('div', { className: 'stack' }, h('div', { className: 'row' }, field('Client name', h('input', { name: 'name', maxLength: 80, required: true })), field('What they are, and where', h('input', { name: 'about', maxLength: 80 }))), field('What we achieved', h('textarea', { name: 'body', rows: 3, maxLength: 400, required: true })), h('label', { className: 'check' }, h('input', { type: 'checkbox', name: 'allowed', required: true }), 'The client said yes to showing this'), h('button', {}, 'Show on the website'))))];
  },

  async people() {
    const d = await get('people'), out = h('div'), roles = (v) => pick('role', [['team', 'Team'], ['admin', 'Admin']], v);
    return [h('div', { className: 'head' }, h('h1', {}, 'People')), h('p', { className: 'muted' }, 'Team: clients, reports, blog. Admin: also people, settings and deleting reports.'), out,
      h('section', { className: 'card' }, table(['Login', 'Details', ''], d.people.map((u) => h('tr', {}, h('td', {}, u.login, ' ', !u.active && tag('Off')), h('td', {}, person(u, roles(u.role))), h('td', {}, button('New password', async () => { sure(`Make a new password for ${u.login}? The old one stops working at once.`); out.replaceChildren(secret(u.login, (await act({ do: 'user-password', id: u.id })).password)); })))), 'Nobody yet.')),
      card('Add a person', form(async (v, f) => { out.replaceChildren(secret(v.login, (await act({ do: 'user-add', ...v })).password)); f.reset(); out.scrollIntoView({ block: 'center' }); }, h('div', { className: 'row' }, field('Name', h('input', { name: 'name', maxLength: 80, required: true })), field('Login name', h('input', { name: 'login', pattern: '[A-Za-z0-9._\\-]{3,40}', autocapitalize: 'none', required: true })), field('Email (for password reset)', h('input', { name: 'email', type: 'email', maxLength: 200 })), field('May do', roles('team')), h('button', { className: 'main' }, 'Add person'))))];
  },

  async settings() {
    const d = await get('settings'), most = (a) => Math.floor(d.limit * d.shares[a]);
    const AREAS = { team: 'Reading reports and team chat', client: 'Clients\' questions', public: 'Public website' };
    return [h('div', { className: 'head' }, h('h1', {}, 'Settings')),
      card('AI for client reports', h('p', {}, d.key ? d.ai ? tag('On', 'good') : tag('Off') : tag('No key on the server', 'warn')),
        h('p', {}, 'Off: reports are read on our own server by fixed rules, and nothing is sent anywhere.'),
        h('p', {}, 'On: the words of uploaded reports, chat messages and clients\' questions go to Groq, an AI service in the United States. Phone numbers, emails and ID numbers are taken out first. Names of people are not, so leave them out of reports. Before you switch it on, turn on "Zero Data Retention" in Groq\'s Data Controls, and make sure your clients agree.'),
        button(d.ai ? 'Switch it off' : 'Switch it on', async () => { if (!d.ai) sure('Send the words of client reports to Groq from now on?'); await act({ do: 'ai', on: !d.ai }); me.ai = !d.ai; draw(); }, d.ai ? '' : 'main')),
      h('div', { className: 'cols' },
        card('AI used today', table(['For', 'Model', 'Requests', 'Tokens'], d.usage.map((u) => h('tr', {}, h('td', {}, AREAS[u.area]), h('td', {}, u.model.split('/').pop()), h('td', {}, `${num(u.requests)} of ${most(u.area)}`), h('td', {}, num(u.tokens)))), 'Nothing yet today.'), h('p', { className: 'muted' }, 'Free plan. When a share is used up, that part waits until tomorrow and everything else goes on.')),
        card('Storage and backup', h('p', {}, `Report files and photos: ${size(d.bytes)}`), h('p', {}, d.backup ? `Last database copy: ${d.backup}. The newest 14 days are kept.` : 'The first database copy is made today.'),
          h('h3', {}, `Reports older than ${d.keep} months`), d.old.length ? h('ul', { className: 'items' }, d.old.map((r) => h('li', {}, h('a', { href: `#/report/${r.id}` }, `${r.client}, ${month(r.month)}`)))) : empty('None. Nothing is ever deleted by itself.')))];
  },

  async me() {
    return [h('h1', {}, 'My password'), h('section', { className: 'card' }, form(async (v, f) => {
      if (v.new !== v.again) throw new Error('The two new passwords are not the same.');
      await act({ do: 'my-password', old: v.old, new: v.new });
      f.reset();
      me = null;
      login('Your new password is saved. Please log in with it.');
    }, h('div', { className: 'row' }, field('Old password', h('input', { name: 'old', type: 'password', autocomplete: 'current-password', required: true })), field('New password (10 or more)', h('input', { name: 'new', type: 'password', autocomplete: 'new-password', minLength: 10, required: true })), field('The new one again', h('input', { name: 'again', type: 'password', autocomplete: 'new-password', required: true })), h('button', { className: 'main' }, 'Save'))))];
  },
};

function person(u, role) {
  return form(async (v, f) => { await act({ do: 'user-change', id: u.id, name: v.name, email: v.email, role: v.role || 'client', active: f.elements.active.checked }); toast('Saved.'); draw(); },
    h('input', { name: 'name', value: u.name, maxLength: 80, required: true, 'aria-label': `Name for ${u.login}` }), h('input', { name: 'email', type: 'email', value: u.email, placeholder: 'No email', 'aria-label': `Email for ${u.login}` }), role, h('label', { className: 'check' }, h('input', { type: 'checkbox', name: 'active', checked: !!u.active }), 'On'), h('button', {}, 'Save'));
}

function messages(list) {
  return list.length ? h('ul', { className: 'items' }, list.map((q) => h('li', {}, h('div', {}, h('strong', {}, q.client), h('p', {}, q.body), h('p', { className: 'muted' }, `${ASKS[q.kind]} · ${q.day}`)), button(q.done ? 'Open again' : 'Mark as done', async () => { await act({ do: 'request-done', id: q.id, on: !q.done }); draw(); })))) : empty('No messages.');
}

/* Photos are made smaller here, so any phone picture works. */
async function jpeg(file) {
  const img = await createImageBitmap(file).catch(() => { throw new Error('That photo can\'t be opened. Try another one.'); });
  const k = Math.min(1, 1600 / Math.max(img.width, img.height)), c = h('canvas', { width: Math.round(img.width * k), height: Math.round(img.height * k) });
  c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
  return new Promise((done) => { c.toBlob(done, 'image/jpeg', 0.85); });
}

/* ---------- Uploading ---------- */
const MONTHS = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];
function monthIn(name) {
  const y = name.match(/20\d\d/)?.[0], a = name.match(/(20\d\d)[-_. ]?(0[1-9]|1[0-2])(?!\d)/), w = MONTHS.findIndex((m) => new RegExp(`(^|[^a-z])${m}`, 'i').test(name));
  const m = a ? `${a[1]}-${a[2]}` : y && w >= 0 ? `${y}-${String(w + 1).padStart(2, '0')}` : '';
  return m && m <= today().slice(0, 7) ? m : lastMonth();
}

function upload(c) {
  const list = h('ul', { className: 'items' }), input = h('input', { type: 'file', multiple: true, accept: '.pdf,.docx,application/pdf' });
  const add = (files) => { for (const f of files) list.append(row(f)); input.value = ''; go.hidden = !list.children.length; };
  const row = (file) => {
    const m = h('input', { type: 'month', value: monthIn(file.name), max: today().slice(0, 7), 'aria-label': `Month of ${file.name}` }), note = h('p', { className: 'note', role: 'status' }), bar = h('progress', { max: 1, value: 0, hidden: true, 'aria-label': `Upload of ${file.name}` });
    const replace = h('input', { type: 'checkbox' }), again = h('label', { className: 'check', hidden: !c.reports.some((r) => r.month === m.value) }, replace, 'Replace that month');
    m.addEventListener('change', () => { again.hidden = !c.reports.some((r) => r.month === m.value); });
    const li = h('li', {}, h('div', { className: 'stack' }, h('strong', {}, `${file.name} (${size(file.size)})`), bar, note), m, again, button('Remove', async () => { li.remove(); go.hidden = !list.children.length; }));
    li.send = async () => {
      if (li.sent) return true;
      const say = (text, look = '') => { note.dataset.state = look; note.textContent = text; };
      try {
        if (!/\.(pdf|docx)$/i.test(file.name)) throw new Error('Use a PDF or a Word file (.docx).');
        if (file.size > me.max_bytes) throw new Error(`This file is ${size(file.size)}. The limit is ${size(me.max_bytes)}.`);
        const pdf = /\.pdf$/i.test(file.name);
        say('Opening the file');
        const text = pdf ? await pdfPages(file, me.max_pages) : null; // too many pages stops here, before anything is sent
        const { id } = await act({ do: 'report-start', client: c.id, month: m.value, replace: replace.checked });
        bar.hidden = false;
        for (let at = 0, step = 1024 * 1024; at < file.size; at += step) {
          await call(`${API}?${new URLSearchParams({ piece: id, at, last: at + step >= file.size ? 1 : 0, name: file.name })}`, { method: 'POST', body: file.slice(at, at + step) }, 120000);
          bar.value = Math.min(1, (at + step) / file.size);
        }
        say('Reading the numbers');
        let r = pdf ? await act({ do: 'report-text', id, pages: text }, 60000) : { done: !me.ai };
        while (!r.done && !r.wait) { r = await act({ do: 'report-read', id }, 170000); say(`Read ${r.read} of ${r.pages} pages`); }
        const words = !pdf || text.join('').trim().length >= 10;
        note.replaceChildren(h('a', { href: `#/report/${id}` }, words ? r.done ? 'Read. Check the numbers' : 'Partly read. Open it to go on' : 'This file is made of pictures, so please type the numbers'));
        note.dataset.state = 'success';
        li.sent = true;
        return true;
      } catch (e) { say(e.message, 'error'); return false; }
    };
    return li;
  };
  const go = button('Upload and read', async () => { let ok = true; for (const li of [...list.children]) ok = await li.send() && ok; const one = list.children.length === 1 && ok && list.querySelector('a'); if (one) location.hash = one.hash; }, 'main');
  go.hidden = true;
  const box = h('div', { className: 'drop stack', ondragover: (e) => { e.preventDefault(); box.dataset.over = ''; }, ondragleave: () => { delete box.dataset.over; }, ondrop: (e) => { e.preventDefault(); delete box.dataset.over; add(e.dataTransfer.files); } }, field(`PDF or Word files, up to ${me.max_pages} pages and ${size(me.max_bytes)} each. You can drop them here.`, input), list, go);
  input.addEventListener('change', () => add(input.files));
  return card('Upload reports', box, h('p', { className: 'muted' }, 'Leave out patient, student and payment details, and people\'s names. The client sees nothing until you publish.'));
}

/* ---------- One report ---------- */
function report(r) {
  const again = (d) => { const y = scrollY; $('main').replaceChildren(...report(d.report)); scrollTo(0, y); };
  const todo = r.places.flatMap((p) => p.numbers).filter((m) => m.state === 'review').length, live = r.state === 'published';
  const source = h('div', { className: 'source', tabIndex: 0, role: 'region', 'aria-label': 'Words of the report' });
  const word = r.file_type === 'docx' ? 'Part' : 'Page';
  const look = (m) => { // the page a number came from, with its line marked
    // the line (or two: a name under its number) that shares the most words with where the number was read
    const lines = r.text.filter((t) => t.page === m.page).flatMap((t) => t.body.split('\n')), bits = (x) => x.toLowerCase().split(/\s+/).filter(Boolean), want = new Set(bits(m.words));
    const score = lines.map((l) => new Set(bits(l).filter((x) => want.has(x))).size), top = Math.max(1, ...score);
    source.replaceChildren(h('h3', {}, `${word} ${m.page}`), ...lines.map((l, i) => (score[i] === top ? h('mark', {}, `${l}\n`) : `${l}\n`)));
    source.querySelector('mark')?.scrollIntoView({ block: 'nearest' });
  };
  const all = () => source.replaceChildren(...(r.text.length ? r.text.map((t) => h('div', {}, h('h3', {}, `${word} ${t.page}`), t.body)) : [r.file_type ? 'This file has no words we can read. It is probably made of pictures.' : 'This month was typed by hand. There is no file.']));
  all();
  const line = (p, m) => {
    const old = r.before.find((q) => q.name.toLowerCase() === p.name.toLowerCase())?.numbers.find((x) => x.name === m.name);
    return h('tr', { 'data-state': m.state },
      h('td', {}, m.label, h('p', { className: 'muted' }, old ? `Month before: ${show(old)}` : '')),
      h('td', {}, form(async (v) => again(await act({ do: 'metric-set', id: m.id, value: v.value })), h('input', { name: 'value', value: String(m.value), inputMode: 'decimal', 'aria-label': `${m.label}, ${p.name}${m.unit ? `, in ${m.unit}` : ''}`, required: true }), h('button', { className: m.state === 'review' ? 'main' : '' }, m.state === 'review' ? 'It\'s right' : 'Save'))),
      h('td', { className: 'words' }, m.state === 'review' && h('p', {}, tag('Needs review', 'warn'), ` ${m.note}`), m.state === 'corrected' && h('p', {}, tag(m.read == null ? 'Typed' : 'Corrected', 'info'), m.read != null && m.read !== m.value && ` The file said ${num(m.read)}`), m.page ? h('button', { type: 'button', onclick: () => look(m) }, `${word} ${m.page}`) : '', m.words && h('p', { className: 'muted' }, m.words)),
      h('td', {}, h('details', {}, h('summary', {}, 'More'), h('div', { className: 'stack' }, form(async (v) => again(await act({ do: 'metric-name', id: m.id, name: v.name })), h('input', { name: 'name', value: m.label, maxLength: 60, 'aria-label': `Name of ${m.label}`, required: true }), h('button', {}, 'Rename')), button('Leave out', async () => again(await act({ do: 'metric-delete', id: m.id })), 'danger')))));
  };
  const place = (p) => card(p.name,
    table(['Number', 'Value', 'Where it is from', ''], p.numbers.map((m) => line(p, m)), 'No numbers yet. Add one below.'),
    form(async (v) => again(await act({ do: 'metric-add', place: p.id, ...v })), h('div', { className: 'row' }, field('Add a number', h('input', { name: 'name', maxLength: 60, placeholder: 'Enquiries', required: true })), field('Value', h('input', { name: 'value', inputMode: 'decimal', required: true })), field('Unit', pick('unit', [['', 'Number'], ['₹', '₹'], ['%', '%']], '')), h('button', {}, 'Add'))),
    h('details', { open: !p.next }, h('summary', {}, 'Name, kind and next step'), form(async (v) => again(await act({ do: 'place-change', id: p.id, name: v.name, kind: v.kind, next: v.next })), h('div', { className: 'stack' }, h('div', { className: 'row' }, field('Place', h('input', { name: 'name', value: p.name, maxLength: 80, required: true })), field('Kind', kinds(p.kind))), field('What we\'ll do next', h('textarea', { name: 'next', rows: 2, value: p.next, maxLength: 300 })), h('div', { className: 'row' }, h('button', {}, 'Save'), button('Take out this place', async () => { sure(`Take out ${p.name} and its numbers?`); again(await act({ do: 'place-delete', id: p.id })); }, 'danger'))))));
  return [h('div', { className: 'head' }, h('h1', {}, h('a', { href: `#/client/${r.client_id}` }, r.client), ` · ${month(r.month)} `, state({ ...r, review: todo })),
    r.file_type && h('a', { className: 'button', href: `${API}?file=${r.id}`, target: '_blank' }, `Open the ${r.file_type === 'pdf' ? 'PDF' : 'Word file'}`),
    live && button('Mail the client', async () => { sure('Mail the client that this report is ready?'); toast(`Mail sent to ${(await act({ do: 'report-mail', id: r.id })).sent} address.`); }),
    live ? button('Hide from the client', async () => again(await act({ do: 'report-publish', id: r.id, on: false }))) : r.state === 'review' && button('Publish', async () => { again(await act({ do: 'report-publish', id: r.id, on: true })); toast('The client can see it now.'); }, 'main')),
  live && h('p', { className: 'callout' }, 'This report is published. The client sees every change at once.'),
  r.state === 'reading' && h('div', { className: 'callout row' }, h('p', {}, `The AI has read ${r.read_to} of ${r.page_count} pages. `), button('Go on reading', async () => { let x; do { x = await act({ do: 'report-read', id: r.id }, 170000); } while (!x.done && !x.wait); if (x.wait) toast(`The free limit is used up. Try again in ${x.wait > 90 ? `${Math.ceil(x.wait / 60)} minutes` : `${x.wait} seconds`}.`, true); again({ report: await get('report', { id: r.id }) }); }, 'main'), button('Finish by hand', async () => again(await act({ do: 'report-stop', id: r.id })))),
  todo > 0 && h('p', { className: 'callout' }, `${todo} number${todo === 1 ? '' : 's'} to check before you can publish. Compare each with its line in the report.`),
  h('div', { className: 'report' },
    h('div', { className: 'stack' },
      card('Summary for the client', form(async (v) => { again(await act({ do: 'report-summary', id: r.id, text: v.text })); toast('Saved.'); }, h('div', { className: 'stack' }, h('textarea', { name: 'text', rows: 3, value: r.summary, maxLength: 1000, 'aria-label': 'Summary', placeholder: 'Two or three simple sentences. You can leave it empty.' }), h('div', { className: 'row' }, h('button', {}, 'Save summary'))))),
      ...r.places.map(place),
      card('Add a place', h('p', { className: 'muted' }, 'A school, clinic, shop or page with its own numbers.'), form(async (v) => again(await act({ do: 'place-add', report: r.id, ...v })), h('div', { className: 'row' }, field('Name', h('input', { name: 'name', maxLength: 80, required: true })), field('Kind', kinds('other')), h('button', {}, 'Add place')))),
      me.role === 'admin' && h('div', { className: 'row' }, button('Delete this report', async () => { sure(`Delete ${r.client}, ${month(r.month)}, with its file? This can't be undone.`); await act({ do: 'report-delete', id: r.id }); location.hash = `#/client/${r.client_id}`; }, 'danger'))),
    h('div', { className: 'stack' }, card('The report\'s own words', source, r.text.length > 0 && h('div', { className: 'row' }, button('Show all pages', async () => all()))), chat({ id: r.client_id, name: r.client })))];
}

/* ---------- AI chat: it suggests, a person confirms ---------- */
function chat(c) {
  if (!me.ai) return card('AI chat', empty('The AI is off for client reports. An admin can switch it on under Settings.'));
  const list = h('ol', { role: 'log', 'aria-label': 'Chat' }), text = h('textarea', { name: 'text', rows: 2, maxLength: 1000, required: true, 'aria-label': `Ask about ${c.name}`, placeholder: 'Compare October and November. Or: change the enquiries for October to 45.' });
  const add = (body, mine) => { const li = h('li', { 'data-mine': mine }, body); list.append(li); list.scrollTop = 1e6; return li; };
  get('chat', { client: c.id }).then((d) => d.messages.forEach((m) => add(m.text, !m.ai))).catch(() => {});
  const offer = (o) => {
    const box = h('div', { className: 'offer' }, h('strong', {}, o.what), h('p', {}, h('del', {}, o.old || 'empty'), ' → ', h('ins', {}, o.new)));
    const end = (yes) => async () => { const r = await act({ do: 'chat-decide', id: o.id, yes }).catch((e) => ({ done: e.message })); box.replaceChildren(r.done); if (yes && location.hash.startsWith('#/report/')) setTimeout(draw, 900); };
    box.append(h('div', { className: 'row' }, button('Confirm', end(true), 'main'), button('No', end(false))));
    return h('li', {}, box);
  };
  return card(`AI chat about ${c.name}`, h('div', { className: 'chat' }, list, form(async (v, f) => {
    add(v.text, true);
    f.reset();
    const wait = add('One moment');
    try { const r = await act({ do: 'chat', client: c.id, text: v.text }, 170000); wait.textContent = r.answer; r.offers.forEach((o) => list.append(offer(o))); list.scrollTop = 1e6; } catch (e) { wait.remove(); text.value = v.text; throw e; }
  }, h('div', { className: 'stack' }, text, h('div', { className: 'row' }, h('button', { className: 'main' }, 'Send'), h('p', { className: 'muted' }, 'It can suggest changes. Nothing happens until you press Confirm.'))))));
}

/* ---------- Start ---------- */
async function draw() {
  if (!me) return;
  const mine = ++turn, [path, query] = location.hash.replace(/^#\/?/, '').split('?'), [name, id] = path.split('/');
  const page = Object.hasOwn(pages, name) ? pages[name] : pages[''], main = $('main');
  for (const a of document.querySelectorAll('nav a')) a.getAttribute('href') === `#/${{ client: 'clients', report: 'clients' }[name] || name}` ? a.setAttribute('aria-current', 'page') : a.removeAttribute('aria-current');
  main.setAttribute('aria-busy', 'true');
  let parts;
  try { parts = await page(id, new URLSearchParams(query)); } catch (e) { parts = [card('This page can\'t be shown', h('p', {}, e.message), button('Try again', draw))]; }
  main.removeAttribute('aria-busy');
  if (mine !== turn || !me) return; // another page was opened meanwhile
  main.replaceChildren(...parts.flat().filter(Boolean));
  document.title = `${$('h1', main)?.textContent.trim() || 'Team area'} · VanaThar Team`;
}
addEventListener('hashchange', async () => { await draw(); scrollTo(0, 0); $('main').focus({ preventScroll: true }); });

function login(note = '') {
  $('[data-app]').hidden = true;
  $('main').replaceChildren();
  $('[data-login]').hidden = false;
  $('[data-login-note]').textContent = note;
  $('[data-login] [name="login"]').focus();
}
async function start() {
  try { me = await get('me'); } catch { return login(); }
  $('[data-login]').hidden = true;
  $('[data-app]').hidden = false;
  $('[data-me]').textContent = me.name;
  for (const a of document.querySelectorAll('[data-admin]')) a.hidden = me.role !== 'admin';
  draw();
}
$('[data-login]').addEventListener('submit', async (e) => {
  e.preventDefault();
  const f = e.currentTarget, b = $('button', f), note = $('[data-login-note]');
  b.disabled = true;
  note.textContent = '';
  try { await auth({ do: 'login', ...Object.fromEntries(new FormData(f)) }); f.reset(); await start(); } catch (x) { note.textContent = x.message; f.elements.password.value = ''; f.elements.password.focus(); }
  b.disabled = false;
});
$('[data-logout]').addEventListener('click', async () => { try { await auth({ do: 'logout' }); me = null; location.hash = ''; login('You are logged out.'); } catch (e) { toast(e.message, true); } });
addEventListener('pageshow', (e) => { if (e.persisted) location.reload(); });
start();
