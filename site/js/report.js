/* Demo client report. Draws everything from js/report-data.js; nothing is sent anywhere. */
(() => {
  const D = window.reportData, DAY = 864e5, NS = 'http://www.w3.org/2000/svg';
  const first = Date.parse(D.start + 'T00:00:00Z'), count = D.phone.length;
  const $ = (q) => document.querySelector(q);
  const el = (tag, text = '', className = '') => Object.assign(document.createElement(tag), { textContent: text, className });
  const svg = (tag, attrs) => { const e = document.createElementNS(NS, tag); for (const k in attrs) e.setAttribute(k, attrs[k]); return e; };
  const num = (n) => n.toLocaleString('en-IN');
  const date = (i, o = { day: 'numeric', month: 'short' }) => new Date(first + i * DAY).toLocaleDateString('en-IN', { timeZone: 'UTC', ...o });
  const sum = (a) => a.reduce((x, y) => x + y, 0);

  const days = D.phone.map((phone, i) => ({ i, phone, computer: D.computer[i], enquiries: Math.max(1, Math.round((phone + D.computer[i]) * 0.011 + (i * 7 % 5 - 2) * 0.7)) })); // enquiries are made up
  const weeks = [], months = [];
  for (let a = 0; a + 7 <= count; a += 7) weeks.push({ a, b: a + 7, name: `${date(a)} to ${date(a + 6)}` });
  for (let a = 0; a < count;) { // whole months only
    const d = new Date(first + a * DAY), size = new Date(Date.UTC(d.getUTCFullYear(), d.getUTCMonth() + 1, 0)).getUTCDate();
    const left = size - d.getUTCDate() + 1;
    if (d.getUTCDate() === 1 && a + size <= count) months.push({ a, b: a + size, name: date(a, { month: 'long', year: 'numeric' }) });
    a += left;
  }

  const form = $('[data-filters]'), period = form.elements.period;
  const list = () => (form.elements.span.value === 'week' ? weeks : months);
  function fill() {
    period.replaceChildren(...list().map((p, i) => new Option(p.name, i)).reverse());
    show();
  }

  function facts({ a, b }) {
    const d = days.slice(a, b), phone = sum(d.map((x) => x.phone)), computer = sum(d.map((x) => x.computer));
    const w = D.loadTime.slice(Math.floor(a / 7), Math.ceil(b / 7));
    return { d, phone, computer, visits: phone + computer, enquiries: sum(d.map((x) => x.enquiries)), load: sum(w) / w.length };
  }
  const change = (now, before) => Math.round((now - before) / before * 100);

  function tile(label, value, now, before, lowerIsBetter, word) {
    const box = el('div', '', 'stat');
    box.append(el('h2', label), el('p', value, 'stat__value'));
    const p = el('p', '', 'stat__delta');
    if (before === undefined) p.textContent = `No earlier ${word} to compare`;
    else {
      const c = change(now, before), good = c === 0 ? null : (c > 0) !== !!lowerIsBetter;
      const mark = el('span', c === 0 ? '=' : c > 0 ? '▲' : '▼', good === null ? '' : good ? 'is-good' : 'is-low');
      mark.setAttribute('aria-hidden', 'true');
      p.append(mark, ` ${c === 0 ? 'Same as' : `${Math.abs(c)}% ${lowerIsBetter ? (c > 0 ? 'slower than' : 'faster than') : c > 0 ? 'more than' : 'fewer than'}`} the ${word} before`);
    }
    box.append(p);
    return box;
  }

  let current;
  function show() {
    const all = list(), i = +period.value, word = form.elements.span.value;
    const f = current = facts(all[i]), b = i > 0 ? facts(all[i - 1]) : null;
    $('[data-tiles]').replaceChildren(
      tile('Visits', num(f.visits), f.visits, b?.visits, false, word),
      tile('Enquiries', num(f.enquiries), f.enquiries, b?.enquiries, false, word),
      tile('Time to open', `${f.load.toFixed(1)} sec`, f.load, b?.load, true, word),
    );
    const c = b && change(f.visits, b.visits), share = Math.round(f.phone / f.visits * 10);
    $('[data-say]').textContent = `${!b ? `${num(f.visits)} visits this ${word}.` : c === 0 ? `Visits stayed the same as the ${word} before.` : `Visits went ${c > 0 ? 'up' : 'down'} ${Math.abs(c)}% from the ${word} before.`} About ${share} in 10 came from a phone.`;
    for (const key of ['pages', 'sources']) bars(key, f.visits, i);
    table(f.d);
    chart();
  }

  function bars(key, total, shift) {
    const rows = D[key].map(([name, share], n) => [name, Math.round(total * (share + ((shift + n * 2) % 5 - 2) * 0.6) / 100)]);
    rows[0][1] += total - sum(rows.map((r) => r[1])); // the parts always add up to the total
    rows.sort((x, y) => y[1] - x[1]);
    $(`[data-bars="${key}"]`).replaceChildren(...rows.map(([name, n]) => {
      const li = el('li'), track = el('span', '', 'bars__track'), bar = el('span', '', 'bars__bar');
      bar.style.width = `${n / rows[0][1] * 100}%`;
      track.append(bar);
      li.title = `${name}: ${num(n)} visits, ${Math.round(n / total * 100)}%`;
      li.append(el('span', name), el('strong', num(n)), track);
      return li;
    }));
  }

  function table(d) {
    const row = (cells, tag) => { const tr = el('tr'); cells.forEach((x, i) => { const c = el(i && tag === 'td' ? 'td' : 'th', x); c.scope = tag === 'th' ? 'col' : i ? '' : 'row'; if (!c.scope) c.removeAttribute('scope'); tr.append(c); }); return tr; };
    const head = el('thead'), body = el('tbody');
    head.append(row(['Day', 'Phone', 'Computer', 'All visits', 'Enquiries'], 'th'));
    body.append(...d.map((x) => row([date(x.i, { weekday: 'short', day: 'numeric', month: 'short' }), num(x.phone), num(x.computer), num(x.phone + x.computer), num(x.enquiries)], 'td')));
    $('[data-table]').replaceChildren(head, body);
  }

  const holder = $('[data-chart]');
  function chart() {
    const d = current.d, W = holder.clientWidth, H = 260, L = 40, R = 14, T = 14, B = 30;
    const step = 100, top = Math.ceil(Math.max(...d.map((x) => x.phone)) / step) * step;
    const x = (i) => L + i / (d.length - 1) * (W - L - R), y = (v) => T + (1 - v / top) * (H - T - B);
    const s = svg('svg', { width: W, height: H, viewBox: `0 0 ${W} ${H}`, role: 'img', tabindex: 0, 'aria-label': `Line chart of daily visits, ${date(d[0].i)} to ${date(d.at(-1).i)}. Use the arrow keys to read each day, or open the table below.` });
    for (let v = 0; v <= top; v += step) {
      s.append(svg('line', { x1: L, x2: W - R, y1: y(v), y2: y(v), class: 'grid-line' }));
      const t = svg('text', { x: L - 8, y: y(v) + 4, 'text-anchor': 'end' }); t.textContent = v; s.append(t);
    }
    const every = Math.ceil(d.length / Math.max(2, Math.floor((W - L) / 76)));
    d.forEach((p, i) => { if (i % every === 0) { const t = svg('text', { x: x(i), y: H - 8, 'text-anchor': i ? (i === d.length - 1 ? 'end' : 'middle') : 'start' }); t.textContent = date(p.i); s.append(t); } });
    for (const key of ['phone', 'computer']) {
      s.append(svg('path', { d: d.map((p, i) => `${i ? 'L' : 'M'}${x(i).toFixed(1)} ${y(p[key]).toFixed(1)}`).join(''), class: 'line', style: `stroke: var(--series-${key})` }));
      s.append(svg('circle', { cx: x(d.length - 1), cy: y(d.at(-1)[key]), r: 4.5, class: 'dot', style: `fill: var(--series-${key})` }));
    }
    const hair = svg('line', { y1: T, y2: H - B, class: 'hair' }), dots = ['phone', 'computer'].map((k) => svg('circle', { r: 5, class: 'dot', style: `fill: var(--series-${k})` }));
    const tip = el('div', '', 'tip');
    tip.setAttribute('role', 'status');
    const on = svg('g', {}); on.append(hair, ...dots); on.style.display = 'none'; s.append(on); tip.hidden = true;
    let at = -1;
    const point = (i) => {
      at = i; const p = d[i];
      on.style.display = ''; tip.hidden = false;
      hair.setAttribute('x1', x(i)); hair.setAttribute('x2', x(i));
      ['phone', 'computer'].forEach((k, n) => { dots[n].setAttribute('cx', x(i)); dots[n].setAttribute('cy', y(p[k])); });
      tip.replaceChildren(el('p', date(p.i, { weekday: 'short', day: 'numeric', month: 'short' })), ...['phone', 'computer'].map((k) => { const r = el('p'), key = el('i'); key.style.setProperty('--c', `var(--series-${k})`); r.append(key, el('strong', num(p[k])), ` ${k === 'phone' ? 'Phone' : 'Computer'}`); return r; }));
      tip.style.left = `${Math.min(Math.max(0, x(i) + 12 + tip.offsetWidth > W ? x(i) - 12 - tip.offsetWidth : x(i) + 12), W - tip.offsetWidth)}px`;
    };
    const off = () => { on.style.display = 'none'; tip.hidden = true; at = -1; };
    const near = (e) => point(Math.min(d.length - 1, Math.max(0, Math.round((e.clientX - s.getBoundingClientRect().left - L) / (W - L - R) * (d.length - 1)))));
    s.addEventListener('pointermove', near); s.addEventListener('pointerdown', near); s.addEventListener('pointerleave', off); s.addEventListener('blur', off);
    s.addEventListener('keydown', (e) => {
      const go = { ArrowRight: at + 1, ArrowLeft: at < 0 ? d.length - 1 : at - 1, Home: 0, End: d.length - 1 }[e.key];
      if (e.key === 'Escape') off();
      if (go === undefined) return;
      e.preventDefault(); point(Math.min(d.length - 1, Math.max(0, go)));
    });
    holder.replaceChildren(s, tip);
  }

  form.addEventListener('submit', (e) => e.preventDefault());
  form.addEventListener('change', (e) => (e.target.name === 'span' ? fill() : show()));
  let wide = holder.clientWidth;
  addEventListener('resize', () => { if (holder.clientWidth !== wide) { wide = holder.clientWidth; chart(); } });
  // coming back with the browser's Back button after logging out must not show the report
  addEventListener('pageshow', (e) => { if (e.persisted && !sessionStorage.getItem('demo-login')) location.replace('login.html'); });
  $('[data-logout]').addEventListener('click', () => { sessionStorage.removeItem('demo-login'); location.replace('login.html#logged-out'); });
  fill();
})();
