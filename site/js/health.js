/* VanaThar Digital: website health check.
   With an AI key (api/ask.php) the results are also explained in plain words, and people can ask about them.
   Sends the typed address to api/check.php, which opens the site and returns findings. All text is shown as plain text. */
(() => {
  const form = document.querySelector('[data-health]');
  if (!form) return;
  const input = form.elements.url;
  const error = document.getElementById('health-error');
  const button = form.querySelector('button');
  const box = document.querySelector('[data-health-output]');
  const status = box.querySelector('[data-status]');
  const log = box.querySelector('[data-log]');
  const result = box.querySelector('[data-result]');
  const t = window.t || ((s) => s);
  const toResult = () => box.scrollIntoView({ block: innerWidth < 896 ? 'start' : 'nearest' });
  const el = (tag, text = '', className = '') => Object.assign(document.createElement(tag), { textContent: text, className });

  const fail = (text) => {
    box.dataset.state = '';
    status.textContent = t('Check not finished');
    log.replaceChildren(el('li', t(text)));
  };
  const invalid = (text) => {
    error.textContent = text && t(text);
    input.setAttribute('aria-invalid', String(!!text));
    if (text) input.focus();
  };

  /* The AI part: explains this result, then answers questions about it. Without a key none of it shows. */
  const ask = box.querySelector('[data-ask]'), answer = box.querySelector('[data-answer]');
  const lang = document.documentElement.lang.slice(0, 2);
  let report = null; // the result on screen
  const about = (question) => window.vanaAI.send({ lang, question, report });

  async function explain() {
    const mine = report;
    ask.hidden = answer.hidden = true;
    if (!await window.vanaAI.ready || mine !== report) return;
    const say = el('p', t('Reading your result'), 'health__say');
    say.setAttribute('role', 'status');
    result.prepend(say);
    const { answer: text } = await about('');
    if (mine !== report) return;
    if (text) say.textContent = text; else say.remove();
    ask.hidden = false;
  }

  /* Google's own test (api/lighthouse.php). Slow, so the quick check shows first. Without a key none of this shows. */
  const google = fetch('api/lighthouse.php').then((r) => r.json()).then((d) => !!d.on).catch(() => false);
  const NAMES = { speed: 'Speed on a phone', search: 'Ready for Google search', easy: 'Easy for everyone to use', safe: 'Safe and up to date' };
  google.then((on) => { if (on) document.getElementById('health-hint').textContent = 'Google tests it for us.'; });

  async function lighthouse(url) {
    const mine = report;
    if (!await google || mine !== report) return;
    const part = el('div', '', 'google'), wait = el('p', 'Google is testing it on a phone. This can take a minute.');
    wait.setAttribute('role', 'status');
    part.append(el('h3', 'Google\'s test', 'health__title'), wait);
    result.querySelector('.health__all').before(part);
    const g = await fetch('api/lighthouse.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ url }), signal: AbortSignal.timeout(80000) }).then((r) => r.json()).catch(() => ({}));
    if (mine !== report) return;
    if (!g.scores) { wait.textContent = 'Google couldn\'t finish its test. The check above still counts.'; return; }
    const list = el('ul', '', 'google__scores');
    list.setAttribute('role', 'list');
    for (const [key, name] of Object.entries(NAMES)) {
      const n = g.scores[key], li = el('li'), track = el('i'), word = n >= 90 ? 'Good' : n >= 50 ? 'Could be better' : 'Needs work';
      track.style.setProperty('--score', `${n}%`);
      li.dataset.level = n >= 90 ? 'good' : n >= 50 ? 'fair' : 'low';
      li.append(el('span', name), el('strong', `${n} out of 100`), track, el('span', word));
      list.append(li);
      report.checks.push({ ok: n >= 90, text: `Google's test, ${name}: ${n} out of 100` });
    }
    if (g.shows) report.checks.push({ ok: g.shows <= 2.5, text: `The main part of the page shows after ${g.shows} seconds on a phone` });
    for (const x of g.fix) report.checks.push({ ok: false, text: `Google suggests: ${x}` });
    wait.textContent = g.shows ? `On a phone, the main part shows after ${g.shows} seconds. Under 2.5 is good.` : '';
    part.append(list);
    if (!await window.vanaAI.ready) return;
    const { answer: text } = await about('What do the scores from Google\'s test mean for my visitors, and what should I fix first?');
    if (text && mine === report) list.before(el('p', text, 'health__say'));
  }

  window.vanaAI.ready.then((on) => on && window.vanaAI.mic(ask));
  const own = ask.elements.question, send = ask.querySelector('[type="submit"]');
  for (const q of ['What should I do first?', 'Can I fix this myself?', 'How does this help my business?']) {
    const b = el('button', t(q), 'chip-btn');
    b.type = 'button';
    b.addEventListener('click', () => { own.value = t(q); ask.requestSubmit(); });
    ask.querySelector('[data-ask-chips]').append(b);
  }
  ask.addEventListener('submit', async (e) => {
    e.preventDefault();
    const question = own.value.trim(), mine = report;
    if (!question || send.disabled) return;
    send.disabled = true;
    answer.hidden = false;
    answer.textContent = t('One moment');
    const { answer: text } = await about(question);
    send.disabled = false;
    if (mine !== report) return;
    answer.replaceChildren(el('h3', question), el('p', text || t('We can\'t answer that here right now. Please ask us on WhatsApp.')));
  });

  function show({ site, scheme, checks, page }, url) {
    report = { site, page, checks: checks.map((c) => ({ ok: c.ok, text: c.text, found: c.found })) };
    const judged = checks.filter((c) => c.ok !== null);
    const fixes = checks.filter((c) => c.ok === false).sort((a, b) => b.weight - a.weight);

    const all = el('ol', '', 'planner__log');
    all.setAttribute('role', 'list');
    all.append(...[...new Set(checks.map((c) => c.area))].map((area) => {
      const mine = checks.filter((c) => c.area === area);
      const li = el('li', t(area));
      if (mine.every((c) => c.ok)) li.dataset.done = '';
      const list = el('ul', '', 'health__list');
      list.setAttribute('role', 'list');
      for (const c of mine) {
        const row = el('li', '', 'health__row');
        row.dataset.ok = String(c.ok);
        row.append(el('span', `${t(c.ok ? 'Good' : c.ok === null ? 'Not sure' : 'To fix')}: `, 'visually-hidden'), t(c.text));
        if (c.found) row.append(el('span', c.found, 'health__found'));
        list.append(row);
      }
      li.append(list);
      return li;
    }));

    const top = fixes.slice(0, 3);
    const parts = [];
    if (top.length) {
      const steps = el('ol', '', 'planner__steps');
      for (const c of top) {
        const li = el('li');
        const a = el('a', '', 'service-link');
        a.href = `services#${c.service}`;
        a.append(el('strong', t(c.text)), el('span', t(c.why)));
        if (c.found) a.append(el('span', `We saw: ${c.found}`, 'health__found'));
        li.append(a);
        steps.append(li);
      }
      parts.push(el('h3', t('Fix first'), 'health__title'), steps);
    } else {
      parts.push(el('h3', t('Nothing urgent to fix'), 'health__title'));
    }
    const cta = el('a', t(top.length ? 'Want us to fix this?' : 'Talk to us'), 'btn btn--primary');
    cta.href = `contact?service=${top.length ? top[0].service : 'strategy'}`;
    const more = el('details', '', 'health__all');
    more.append(el('summary', t(`See all ${checks.length} checks`)), all, el('p', t('A quick look at one page. Not a full check.'), 'planner__note'));
    parts.push(cta, more);
    log.replaceChildren();
    result.replaceChildren(...parts);
    box.dataset.state = 'done';
    explain();
    lighthouse(`${scheme}://${url.replace(/^https?:\/\//i, '')}`);
    status.textContent = `${site}: ${t(`${judged.filter((c) => c.ok).length} of ${judged.length} good`)}`;
  }

  form.noValidate = true;
  input.addEventListener('input', () => { if (error.textContent) invalid(''); });
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (button.disabled) return;
    const url = input.value.trim();
    if (!/^\S+\.\S{2,}$/.test(url)) return invalid('Please enter a website address, like example.com.');
    invalid('');
    input.blur(); // closes the phone keyboard, which would cover the result
    button.disabled = true;
    box.dataset.state = 'thinking';
    status.textContent = t('One moment');
    result.replaceChildren();
    report = null;
    ask.hidden = answer.hidden = true;
    log.replaceChildren(el('li', url));
    toResult();
    try {
      const res = await fetch('api/check.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ url }),
        signal: AbortSignal.timeout(40000),
      });
      const data = await res.json();
      if (res.ok) show(data, url);
      else fail(data.error);
    } catch {
      fail('The check isn\'t available right now. Please try again in a moment.');
    } finally {
      button.disabled = false;
    }
  });
})();
