/* The website report. A logged-in client sees their own numbers from api/client.php, and the demo-only parts are hidden.
   In the demo, visits come from api/report.php (live, public Wikipedia numbers), or from js/report-data.js when that
   can't be reached. The opening speed is measured here, on the visitor's connection. The rest is sample data. */
(async () => {
  const t = window.t || ((s) => s);
  const good = (d) => d && /^\d{4}-\d\d-\d\d$/.test(d.start) && [d.phone, d.computer].every((a) => Array.isArray(a) && a.length === 98 && a.every(Number.isFinite));
  const $ = (q) => document.querySelector(q);
  let demo = false;
  try { demo = !!sessionStorage.getItem('demo-login'); } catch { /* storage blocked: no demo */ }
  const leave = () => location.replace('login');
  $('[data-logout]').addEventListener('click', async () => {
    if (demo) sessionStorage.removeItem('demo-login');
    else if (!await fetch('api/client.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{"logout":true}' }).then((r) => r.ok).catch(() => false)) return alert('We couldn\'t log you out. Check your internet and try again.');
    location.replace('login#logged-out');
  });
  // coming back with the browser's Back button after logging out must not show the report
  addEventListener('pageshow', (e) => { if (e.persisted) location.reload(); });
  let mine = null;
  if (!demo) {
    const r = await fetch('api/client.php', { signal: AbortSignal.timeout(15000) }).catch(() => null);
    if (r?.status === 401) return leave();
    mine = r?.ok ? await r.json().catch(() => null) : null;
    if (!mine) { $('[data-empty]').textContent = 'We can\'t open your report right now. Please try again soon.'; return; }
    if (mine.phone.length < 7 && mine.reports.length) return location.replace('monthly');
    if (mine.phone.length < 7) { $('[data-empty]').textContent = `Welcome, ${mine.name}. Your report opens once we have a full week of numbers.`; return; }
    document.querySelectorAll('[data-demo-only]').forEach((x) => x.remove());
    $('[data-hello]').textContent = `Welcome back, ${mine.name}`;
    $('[data-monthly]').hidden = !mine.reports.length;
  }
  $('[data-empty]').remove();
  $('main').hidden = false;
  const live = mine ? null : await fetch('api/report.php', { signal: AbortSignal.timeout(12000) }).then((r) => r.json()).then((d) => (good(d) ? d : null)).catch(() => null);
  const D = mine || { ...window.reportData, ...live }, DAY = 864e5, NS = 'http://www.w3.org/2000/svg';
  const first = Date.parse(D.start + 'T00:00:00Z'), count = D.phone.length;
  const el = (tag, text = '', className = '') => Object.assign(document.createElement(tag), { textContent: text, className });
  const svg = (tag, attrs) => { const e = document.createElementNS(NS, tag); for (const k in attrs) e.setAttribute(k, attrs[k]); return e; };
  const num = (n) => n.toLocaleString('en-IN');
  const date = (i, o = { day: 'numeric', month: 'short' }) => new Date(first + i * DAY).toLocaleDateString(`${document.documentElement.lang.slice(0, 2)}-IN`, { timeZone: 'UTC', ...o });
  const sum = (a) => a.reduce((x, y) => x + y, 0);

  const days = D.phone.map((phone, i) => ({ i, phone, computer: D.computer[i], enquiries: mine ? D.enquiries[i] : Math.max(1, Math.round((phone + D.computer[i]) * 0.011 + (i * 7 % 5 - 2) * 0.7)) })); // the demo's enquiries are made up
  const weeks = [], months = [];
  for (let a = count % 7; a + 7 <= count; a += 7) weeks.push({ a, b: a + 7 });
  for (let a = 0; a < count;) { // whole months only
    const d = new Date(first + a * DAY), size = new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth() + 1, 0)).getUTCDate();
    if (d.getUTCDate() === 1 && a + size <= count) months.push({ a, b: a + size });
    a += size - d.getUTCDate() + 1;
  }

  const form = $('[data-filters]'), garden = $('[data-garden]');
  const isWeek = () => form.elements.span.value === 'week';
  const list = () => (isWeek() ? weeks : months);
  const name = ({ a, b }) => (isWeek() ? `${date(a)} – ${date(b - 1)}` : date(a, { month: 'long', year: 'numeric' }));
  let at = 0; // the plant that is open
  function plant() {
    const all = list().map((p) => facts(p).visits), top = Math.max(1, ...all);
    at = all.length - 1;
    garden.replaceChildren(...list().map((p, i) => {
      const b = el('button', '', 'plant'), stem = el('span', '', 'plant__stem');
      b.type = 'button';
      stem.style.setProperty('--h', `${all[i] / top * 100}%`);
      stem.style.setProperty('--i', i);
      b.setAttribute('aria-label', `${name(p)}: ${num(all[i])} ${t('Visits')}`);
      b.append(stem, el('span', date(p.a, isWeek() ? undefined : { month: 'short' }), 'plant__name'));
      b.addEventListener('click', () => { at = i; show(); });
      return b;
    }));
    show();
    garden.scrollLeft = garden.scrollWidth;
  }

  function facts({ a, b }) {
    const d = days.slice(a, b), phone = sum(d.map((x) => x.phone)), computer = sum(d.map((x) => x.computer));
    return { d, phone, computer, visits: phone + computer, enquiries: sum(d.map((x) => x.enquiries)) };
  }
  const change = (now, before) => Math.round((now - before) / before * 100);

  const calm = matchMedia('(prefers-reduced-motion: reduce)');
  function number(key, now, before) {
    const box = $(`[data-${key}]`), p = $(`[data-${key}-delta]`), word = isWeek() ? 'week' : 'month', from = performance.now();
    const run = box.run = (time) => { // count up to the number
      if (box.run !== run) return;
      const k = calm.matches ? 1 : Math.min(1, Math.max(0, (time - from) / 700));
      box.textContent = num(Math.round(now * (1 - (1 - k) ** 3)));
      if (k < 1) requestAnimationFrame(run);
    };
    run(from);
    if (!before) return p.replaceChildren(t(`No earlier ${word} to compare`));
    const c = change(now, before), mark = el('span', c === 0 ? '=' : c > 0 ? '▲' : '▼', c === 0 ? '' : c > 0 ? 'is-good' : 'is-low');
    mark.setAttribute('aria-hidden', 'true');
    p.replaceChildren(mark, ` ${t(c === 0 ? `Same as the ${word} before` : `${Math.abs(c)}% ${c > 0 ? 'more' : 'fewer'} than the ${word} before`)}`);
  }

  /* Questions about the numbers on screen, answered by the AI only when asked. Only real numbers are sent, never the demo's sample ones */
  const aiText = $('[data-ai-text]'), own = $('[data-ai-own]'), chips = $('[data-ai-chips]');
  window.vanaAI.ready.then((on) => { $('[data-ai]').hidden = !on; if (on) window.vanaAI.mic(own); });
  async function ask(question) {
    const asked = current, totals = list().slice(0, at + 1).map((p) => facts(p).visits), buttons = $('[data-ai]').querySelectorAll('.chip-btn, [type="submit"]');
    buttons.forEach((b) => { b.disabled = true; });
    aiText.hidden = false;
    aiText.textContent = 'One moment';
    const { answer } = await window.vanaAI.send({ lang: 'en', question, visits: { period: isWeek() ? 'week' : 'month', total: asked.visits, before: totals.at(-2) || null, phone: asked.phone, busy: busiest(),
      days: asked.d.map((x) => [new Date(first + x.i * DAY).toISOString().slice(0, 10), x.phone, x.computer]), past: totals.slice(0, -1), ...(mine && { enquiries: asked.enquiries }) } });
    buttons.forEach((b) => { b.disabled = false; });
    if (asked === current) aiText.textContent = answer || 'We can\'t answer that here right now. Please ask us on WhatsApp.';
  }
  for (const [label, question] of [['Explain this to me', ''], ['Which day was best?'], ['How can I get more visits?']]) {
    const b = el('button', label, 'chip-btn');
    b.type = 'button';
    b.addEventListener('click', () => ask(question ?? label));
    chips.append(b);
  }
  const other = el('button', 'Ask something else', 'chip-btn');
  other.type = 'button';
  other.setAttribute('aria-expanded', 'false');
  other.addEventListener('click', () => { own.hidden = !own.hidden; other.setAttribute('aria-expanded', String(!own.hidden)); if (!own.hidden) own.elements.question.focus(); });
  chips.append(other);
  own.addEventListener('submit', (e) => { e.preventDefault(); const q = own.elements.question.value.trim(); if (q) ask(q); });

  let current;
  function show() {
    const all = list(), word = isWeek() ? 'week' : 'month';
    const f = current = facts(all[at]), b = at > 0 ? facts(all[at - 1]) : null;
    [...garden.children].forEach((x, i) => x.setAttribute('aria-pressed', String(i === at)));
    if (demo) $('[data-from]').textContent = `${t(live ? 'Live public numbers, up to' : 'Saved public numbers, up to')} ${date(count - 1)}.`;
    $('[data-when]').textContent = name(all[at]);
    number('visits', f.visits, b?.visits);
    number('enquiries', f.enquiries, b?.enquiries);
    const c = b?.visits ? change(f.visits, b.visits) : 0, share = f.visits ? Math.round(f.phone / f.visits * 10) : 0;
    $('[data-say]').textContent = `${!b?.visits ? '' : `${t(c === 0 ? `Visits stayed the same as the ${word} before.` : `Visits went ${c > 0 ? 'up' : 'down'} ${Math.abs(c)}% from the ${word} before.`)} `}${t(`About ${share} in 10 came from a phone.`)}`;
    advice(c, share);
    aiText.hidden = true; // it was about other numbers
    if (demo) for (const key of ['pages', 'sources']) bars(key, f.visits, at);
    table(f.d);
    chart();
  }

  /* The busiest weekday of all the days together: one week is too short to find it. 0 is Sunday */
  const busiest = () => {
    const by = Array(7).fill(0);
    days.forEach((x) => { by[new Date(first + x.i * DAY).getUTCDay()] += x.phone + x.computer; });
    return by.indexOf(Math.max(...by));
  };

  /* Three plain tips, worked out from the numbers on screen */
  function advice(c, share) {
    const busy = busiest(), day = new Date(Date.UTC(2026, 1, 1 + busy)).toLocaleDateString(`${document.documentElement.lang.slice(0, 2)}-IN`, { weekday: 'long', timeZone: 'UTC' }); // 1 February 2026 is a Sunday
    const tips = [
      [`${t('Busiest day')}: ${day}`, t('Share your news the evening before.')],
      [t(`${share} in 10 use a phone`), t('Look at your page on a phone first.')],
      c < 0 ? [t('Visits went down'), t('Share one new photo this week.')] : [t('Visits are steady or growing'), t('Keep doing what you did.')],
    ];
    $('[data-next]').replaceChildren(...tips.map(([a, b]) => { const li = el('li'); li.append(el('strong', a), el('span', b)); return li; }));
  }

  /* How fast this website's home page arrives, here and now: the middle of three tries */
  const again = $('[data-again]');
  async function speed() {
    const box = $('[data-speed]'), word = $('[data-speed-word]'), times = [];
    again.disabled = true;
    box.textContent = '…';
    word.textContent = t('Testing');
    try {
      for (let i = 0; i < 3; i++) {
        const from = performance.now(), r = await fetch(`./?speed=${Date.now()}`, { cache: 'no-store', signal: AbortSignal.timeout(15000) });
        await r.text();
        if (!r.ok) throw 0;
        times.push((performance.now() - from) / 1000);
      }
      const s = times.sort((a, b) => a - b)[1];
      box.textContent = `${s < 0.1 ? '< 0.1' : s.toFixed(1)} ${t('sec')}`;
      word.textContent = t(s < 1 ? 'Fast. People stay.' : s < 2.5 ? 'Fine, but could be faster.' : 'Slow on this connection.');
    } catch { box.textContent = '–'; word.textContent = t('We couldn\'t test this now.'); }
    again.disabled = false;
  }
  if (demo) again.addEventListener('click', speed);

  function bars(key, total, shift) {
    const rows = D[key].map(([name, share], n) => [name, Math.round(total * (share + ((shift + n * 2) % 5 - 2) * 0.6) / 100)]);
    rows[0][1] += total - sum(rows.map((r) => r[1])); // the parts always add up to the total
    rows.sort((x, y) => y[1] - x[1]);
    $(`[data-bars="${key}"]`).replaceChildren(...rows.map(([name, n]) => {
      const li = el('li'), track = el('span', '', 'bars__track'), bar = el('span', '', 'bars__bar');
      bar.style.width = `${n / rows[0][1] * 100}%`;
      track.append(bar);
      li.append(el('span', t(name)), el('strong', num(n)), track);
      return li;
    }));
  }

  function table(d) {
    const row = (cells, tag) => { const tr = el('tr'); cells.forEach((x, i) => { const c = el(i && tag === 'td' ? 'td' : 'th', x); c.scope = tag === 'th' ? 'col' : i ? '' : 'row'; if (!c.scope) c.removeAttribute('scope'); tr.append(c); }); return tr; };
    const head = el('thead'), body = el('tbody');
    head.append(row(['Day', 'Phone', 'Computer', 'All visits', 'Enquiries'].map(t), 'th'));
    body.append(...d.map((x) => row([date(x.i, { weekday: 'short', day: 'numeric', month: 'short' }), num(x.phone), num(x.computer), num(x.phone + x.computer), num(x.enquiries)], 'td')));
    $('[data-table]').replaceChildren(head, body);
  }

  const holder = $('[data-chart]');
  function chart() {
    const d = current.d, W = holder.clientWidth, H = 260, L = 40, R = 14, T = 14, B = 30;
    const most = Math.max(4, ...d.map((x) => Math.max(x.phone, x.computer))), size = 10 ** Math.floor(Math.log10(most / 4));
    const step = [1, 2, 5, 10].map((k) => k * size).find((k) => most / k <= 5), top = Math.ceil(most / step) * step;
    const x = (i) => L + i / (d.length - 1) * (W - L - R), y = (v) => T + (1 - v / top) * (H - T - B);
    const s = svg('svg', { width: W, height: H, viewBox: `0 0 ${W} ${H}`, role: 'img', tabindex: 0, 'aria-label': `${t('Visits each day')}, ${date(d[0].i)} – ${date(d.at(-1).i)}. ${t('Use the arrow keys to read each day, or open the table below.')}` });
    for (let v = 0; v <= top; v += step) {
      s.append(svg('line', { x1: L, x2: W - R, y1: y(v), y2: y(v), class: 'grid-line' }));
      const t = svg('text', { x: L - 8, y: y(v) + 4, 'text-anchor': 'end' }); t.textContent = v; s.append(t);
    }
    const every = Math.ceil(d.length / Math.max(2, Math.floor((W - L) / 76)));
    d.forEach((p, i) => { if (i % every === 0) { const t = svg('text', { x: x(i), y: H - 8, 'text-anchor': i ? (i === d.length - 1 ? 'end' : 'middle') : 'start' }); t.textContent = date(p.i); s.append(t); } });
    for (const key of ['phone', 'computer']) {
      s.append(svg('path', { d: d.map((p, i) => `${i ? 'L' : 'M'}${x(i).toFixed(1)} ${y(p[key]).toFixed(1)}`).join(''), class: 'line', pathLength: 1, style: `stroke: var(--series-${key})` }));
      s.append(svg('circle', { cx: x(d.length - 1), cy: y(d.at(-1)[key]), r: 4.5, class: 'dot', style: `fill: var(--series-${key})` }));
    }
    const hair = svg('line', { y1: T, y2: H - B, class: 'hair' }), dots = ['phone', 'computer'].map((k) => svg('circle', { r: 5, class: 'dot', style: `fill: var(--series-${k})` }));
    const tip = el('div', '', 'tip');
    tip.setAttribute('role', 'status');
    const on = svg('g', {}); on.append(hair, ...dots); on.style.display = 'none'; s.append(on); tip.hidden = true;
    let spot = -1;
    const point = (i) => {
      spot = i; const p = d[i];
      on.style.display = ''; tip.hidden = false;
      hair.setAttribute('x1', x(i)); hair.setAttribute('x2', x(i));
      ['phone', 'computer'].forEach((k, n) => { dots[n].setAttribute('cx', x(i)); dots[n].setAttribute('cy', y(p[k])); });
      tip.replaceChildren(el('p', date(p.i, { weekday: 'short', day: 'numeric', month: 'short' })), ...['phone', 'computer'].map((k) => { const r = el('p'), key = el('i'); key.style.setProperty('--c', `var(--series-${k})`); r.append(key, el('strong', num(p[k])), ` ${t(k === 'phone' ? 'Phone' : 'Computer')}`); return r; }));
      tip.style.left = `${Math.min(Math.max(0, x(i) + 12 + tip.offsetWidth > W ? x(i) - 12 - tip.offsetWidth : x(i) + 12), W - tip.offsetWidth)}px`;
    };
    const off = () => { on.style.display = 'none'; tip.hidden = true; spot = -1; };
    const near = (e) => point(Math.min(d.length - 1, Math.max(0, Math.round((e.clientX - s.getBoundingClientRect().left - L) / (W - L - R) * (d.length - 1)))));
    s.addEventListener('pointermove', near); s.addEventListener('pointerdown', near); s.addEventListener('pointerleave', off); s.addEventListener('blur', off);
    s.addEventListener('keydown', (e) => {
      const go = { ArrowRight: spot + 1, ArrowLeft: spot < 0 ? d.length - 1 : spot - 1, Home: 0, End: d.length - 1 }[e.key];
      if (e.key === 'Escape') off();
      if (go === undefined) return;
      e.preventDefault(); point(Math.min(d.length - 1, Math.max(0, go)));
    });
    holder.replaceChildren(s, tip);
  }

  form.addEventListener('submit', (e) => e.preventDefault());
  form.addEventListener('change', plant);
  let wide = holder.clientWidth;
  addEventListener('resize', () => { if (holder.clientWidth !== wide) { wide = holder.clientWidth; chart(); } });
  if (!months.length) form.hidden = true; // no whole month yet: weeks only
  plant();
  if (demo) speed();
})();
