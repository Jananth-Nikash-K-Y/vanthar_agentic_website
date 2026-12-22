/* A client's monthly report. Only this client's own published numbers arrive here (api/client.php).
   A number that isn't in the report is left out, never shown as 0. The full file opens only when someone asks for it. */
(async () => {
  const $ = (q) => document.querySelector(q);
  $('[data-logout]').addEventListener('click', async () => {
    if (!await fetch('api/auth.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{"do":"logout","area":"client"}' }).then((r) => r.ok).catch(() => false)) return alert('We couldn\'t log you out. Check your internet and try again.');
    location.replace('login#logged-out');
  });
  addEventListener('pageshow', (e) => { if (e.persisted) location.reload(); });

  const r = await fetch('api/client.php', { signal: AbortSignal.timeout(15000) }).catch(() => null);
  if (r?.status === 401) return location.replace('login');
  const me = r?.ok ? await r.json().catch(() => null) : null;
  if (!me) { $('[data-empty]').textContent = 'We can\'t open your report right now. Please try again soon.'; return; }

  /* What each kind of place calls itself, and what an enquiry means to it */
  const KINDS = {
    school: ['School', 'Admission enquiries', 'M3 10l9-5 9 5-9 5zM7 12.500v4c3 2 7 2 10 0v-4M21 10v5'],
    college: ['College', 'Course enquiries', 'M4 20h16M5 20V10M19 20V10M3 10l9-6 9 6zM10 20v-6h4v6'],
    clinic: ['Hospital or clinic', 'Appointment requests', 'M5 4h14v16H5zM12 8v8M8 12h8'],
    shop: ['Shop', 'Customer enquiries', 'M4 9l1.500-5h13L20 9M4 9h16M5 9v11h14V9M10 20v-6h4v6'],
    jeweller: ['Jeweller', 'Customer enquiries', 'M7 4h10l4 5-9 11L3 9zM3 9h18M12 20L8.500 9 12 4l3.500 5z'],
    workshop: ['Workshop', 'Service enquiries', 'M14 7a4 4 0 0 1 5-3l-2.500 2.500 1 1L20 5a4 4 0 0 1-5 5l-8 8-2.500-2.500z'],
    other: ['Business', 'Enquiries', 'M4 20V8l8-4 8 4v12zM9 20v-5h6v5M9 11h.01M15 11h.01'],
  };
  const el = (tag, text = '', className = '') => Object.assign(document.createElement(tag), { textContent: text, className });
  const num = (n) => n.toLocaleString('en-IN');
  const month = (m) => new Date(`${m}-01T00:00:00Z`).toLocaleDateString('en-IN', { month: 'long', year: 'numeric', timeZone: 'UTC' });
  const same = (a, b) => a.toLowerCase() === b.toLowerCase();

  /* One number: {name, label, value, unit, page}, with the change when the month before has it too.
     More ad spend is neither good nor bad, and a lower cost for each enquiry is good. */
  const show = (m) => (m.unit === '%' ? `${num(m.value)}%` : `${m.unit}${num(m.value)}`);
  function tile(m, before, heading, file) {
    const box = el('div', '', 'stat'), p = el('p', '', 'stat__delta'), now = m.value;
    box.append(el(heading, m.label, 'stat__name'), el('p', show(m), 'stat__value'), p);
    if (before != null) {
      const up = now > before, gap = Math.abs(now - before);
      if (now !== before && m.name !== 'spend') { const mark = el('span', up ? '▲ ' : '▼ ', up !== (m.name === 'cost') ? 'is-good' : 'is-low'); mark.setAttribute('aria-hidden', 'true'); p.append(mark); }
      const c = before && m.unit !== '%' ? Math.round(gap / before * 100) : 0;
      p.append(now === before ? 'Same as the month before' : `${c ? `${num(c)}%` : m.unit === '%' ? `${num(Math.round(gap * 100) / 100)} points` : `${m.unit}${num(gap)}`} ${up ? 'more' : 'less'} than the month before`);
    }
    if (file && m.page) box.append(Object.assign(el('a', `See page ${m.page}`, 'stat__from'), { href: `${file}#page=${m.page}`, target: '_blank' }));
    return box;
  }
  const find = (p, name) => p?.numbers.find((m) => m.name === name);
  /* What one enquiry cost: only when both numbers are there. */
  const cost = (spend, asked) => (spend > 0 && asked > 0 ? { name: 'cost', label: 'Cost for each enquiry', value: Math.round(spend / asked), unit: '₹' } : null);
  const costOf = (p) => cost(find(p, 'spend')?.value, find(p, 'enquiries')?.value);

  /* The full report, page by page, so nobody has to open the PDF. Pictures load only when they come near the screen. */
  function pictures(pages, name) {
    const box = el('details', '', 'client-place__pages');
    box.open = true;
    box.append(el('summary', `Full report (${pages.length} page${pages.length === 1 ? '' : 's'})`), ...pages.map((g, i) => {
      const a = Object.assign(el('a'), { href: `api/client.php?page=${g.id}`, target: '_blank' });
      a.append(Object.assign(new Image(g.width, g.height), { loading: 'lazy', decoding: 'async', alt: `${name}, page ${i + 1} of ${pages.length}. Opens larger.`, src: a.href }));
      return a;
    }));
    return box;
  }

  function place(p, before, pages, file) {
    const [kind, enquiries, path] = KINDS[p.kind] || KINDS.other, box = el('section', '', `panel client-place client-place--${p.kind}`), head = el('div', '', 'client-place__head'), words = el('div');
    head.innerHTML = `<svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${path}"/></svg>`; // our own drawing, no client text
    const h2 = el('h2', p.name);
    h2.id = `place-${Math.random().toString(36).slice(2)}`;
    box.setAttribute('aria-labelledby', h2.id);
    words.append(h2, el('p', kind, 'hint'));
    head.append(words);
    const tiles = el('div', '', 'tiles-row');
    tiles.append(...p.numbers.map((m) => tile(m.name === 'enquiries' ? { ...m, label: enquiries } : m, find(before, m.name)?.value, 'h3', file)));
    if (costOf(p)) tiles.append(tile(costOf(p), costOf(before)?.value, 'h3'));
    box.append(head, tiles);
    if (pages?.length) box.append(pictures(pages, p.name));
    if (p.next) { const next = el('p', '', 'client-place__next'); next.append(el('strong', 'What we\'ll do next'), el('span', p.next)); box.append(next); }
    return box;
  }

  function open({ now, before: old }) {
    const m = now.month, file = now.file ? `api/client.php?pdf=${now.id}` : '';
    const typed = (places, key) => places.filter((p) => find(p, key)), add = (places, key) => typed(places, key).reduce((n, p) => n + find(p, key).value, 0);
    $('[data-month]').textContent = month(m);
    document.title = `${month(m)} report · VanaThar Digital`;
    const views = add(now.places, 'views'), asked = add(now.places, 'enquiries');
    $('[data-say]').textContent = now.summary || [views && `Your posts and videos were seen ${num(views)} time${views === 1 ? '' : 's'}.`, asked && `${num(asked)} ${asked === 1 ? 'person' : 'people'} asked about you.`].filter(Boolean).join(' ');
    const many = now.places.length > 1;
    // a total is compared only when the same places were counted in both months
    const fair = (key) => old && typed(now.places, key).length === typed(old.places, key).length && typed(now.places, key).every((p) => typed(old.places, key).some((q) => same(p.name, q.name)));
    const all = [['enquiries', 'All enquiries', ''], ['views', 'All views', ''], ['spend', 'All ad spend', '₹']].filter(([key]) => typed(now.places, key).length);
    const both = (places) => typed(places, 'spend').every((p) => find(p, 'enquiries')) && cost(add(places, 'spend'), add(typed(places, 'spend'), 'enquiries'));
    $('[data-total]').replaceChildren(...(many ? [...all.map(([key, label, unit]) => tile({ name: key, label, unit, value: add(now.places, key) }, fair(key) ? add(old.places, key) : null, 'h2')), ...(both(now.places) ? [tile(both(now.places), fair('spend') && fair('enquiries') && both(old.places) ? both(old.places).value : null, 'h2')] : [])] : []));
    $('[data-total]').hidden = !many;
    const rows = typed(now.places, 'views').map((p) => ({ name: p.name, views: find(p, 'views').value })).sort((a, b) => b.views - a.views);
    $('[data-compare]').hidden = rows.length < 2;
    $('[data-bars]').replaceChildren(...rows.map((p) => {
      const li = el('li'), track = el('span', '', 'bars__track'), bar = el('span', '', 'bars__bar');
      bar.style.width = `${rows[0].views ? p.views / rows[0].views * 100 : 0}%`;
      track.append(bar);
      li.append(el('span', p.name), el('strong', num(p.views)), track);
      return li;
    }));
    $('[data-places]').replaceChildren(...now.places.map((p) => place(p, old?.places.find((q) => same(p.name, q.name)), now.pages.filter((g) => same(g.place, p.name)), now.file === 'pdf' ? file : '')));
    // pages whose place was renamed or removed are still shown, at the end
    const rest = now.pages.filter((g) => !now.places.some((p) => same(g.place, p.name)));
    if (rest.length) { const box = el('section', '', 'panel client-place'); box.append(el('h2', 'More pages'), pictures(rest, month(m))); $('[data-places]').append(box); }
    const pdf = $('[data-pdf]');
    pdf.hidden = !file;
    pdf.textContent = `Open the full report (${now.file === 'docx' ? 'Word' : 'PDF'})`;
    pdf.href = file;
  }

  /* ---------- Questions about the reports ---------- */
  const question = $('[data-question]'), reply = $('[data-reply]');
  question.addEventListener('submit', async (e) => {
    e.preventDefault();
    const button = question.querySelector('[type="submit"]'), asked = question.elements.question.value.trim();
    if (!asked) return;
    question.elements.question.blur(); // closes the phone keyboard
    button.disabled = true;
    reply.hidden = false;
    reply.textContent = 'One moment';
    const a = await fetch('api/client.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ question: asked }), signal: AbortSignal.timeout(40000) }).then(async (x) => ({ status: x.status, ...await x.json() })).catch(() => ({}));
    button.disabled = false;
    if (a.status === 401) return location.replace('login');
    reply.replaceChildren(el('h3', asked), el('p', a.answer || a.error || 'We can\'t answer right now. Please ask us on WhatsApp.'));
    for (const f of a.from || []) {
      const where = `${month(f.month)}, ${f.file === 'docx' ? 'part' : 'page'} ${f.page}`;
      reply.append(f.file === 'pdf' ? Object.assign(el('a', `See ${where}`, 'stat__from'), { href: `api/client.php?pdf=${f.report}#page=${f.page}`, target: '_blank' }) : el('p', `From ${where}`, 'hint'));
    }
    if (a.ai) reply.append(el('p', 'Written by an AI service. It can make mistakes, so check the report.', 'hint'));
  });
  for (const b of question.querySelectorAll('[data-example]')) b.addEventListener('click', () => { question.elements.question.value = b.textContent; question.requestSubmit(); });

  /* ---------- What the client wants to tell us ---------- */
  const ASKS = { idea: 'A suggestion', better: 'Something to improve', problem: 'A problem' };
  const ask = $('[data-ask]'), askNote = $('[data-ask-note]');
  function sent(list) {
    $('[data-sent]').hidden = !list.length;
    $('[data-requests]').replaceChildren(...list.map((q) => {
      const li = el('li');
      li.append(el('strong', q.body), el('span', `${ASKS[q.kind] || ''} · ${new Date(`${q.day}T00:00:00Z`).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' })} · ${q.done ? 'Done' : 'We have it'}`, 'hint'));
      return li;
    }));
  }
  ask.addEventListener('submit', async (e) => {
    e.preventDefault();
    const button = ask.querySelector('[type="submit"]');
    button.disabled = true;
    const a = await fetch('api/client.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(Object.fromEntries(new FormData(ask))), signal: AbortSignal.timeout(15000) }).then(async (x) => ({ status: x.status, ...await x.json() })).catch(() => ({}));
    button.disabled = false;
    if (a.status === 401) return location.replace('login');
    askNote.dataset.state = a.requests ? 'success' : 'error';
    askNote.textContent = a.requests ? 'Thank you. We have your message.' : a.error || 'We couldn\'t send that. Please try again.';
    if (a.requests) { sent(a.requests); ask.reset(); }
  });
  sent(me.requests);

  $('[data-hello]').textContent = `Welcome back, ${me.name}`;
  $('[data-daily]').hidden = me.phone.length < 7;
  const pick = $('[data-months]');
  pick.append(...me.months.map((m) => new Option(month(m), m)));
  const kept = { [me.months[0]]: me.report }; // months already opened
  pick.addEventListener('change', async () => {
    const m = pick.value;
    kept[m] ??= await fetch(`api/client.php?month=${m}`, { signal: AbortSignal.timeout(15000) }).then((x) => (x.ok ? x.json() : null)).catch(() => null);
    if (pick.value !== m) return;
    if (kept[m]) open(kept[m]); else $('[data-say]').textContent = 'We can\'t open that month right now. Please try again.';
  });
  $('[data-pick]').hidden = me.months.length < 2;
  if (me.report) { open(me.report); $('[data-empty]').remove(); }
  else { $('[data-report]').remove(); $('[data-questions]').remove(); $('main').prepend(el('h1', `Welcome, ${me.name}`), Object.assign($('[data-empty]'), { textContent: 'Your first monthly report will be here soon.', className: 'lead' })); }
  $('main').hidden = false;
})();
