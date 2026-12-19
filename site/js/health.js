/* VanaThar Digital: website health check.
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
  const t = window.t || ((s) => s); // js/i18n.js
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

  function show({ site, checks }) {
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
        a.href = `services.html#${c.service}`;
        a.append(el('strong', t(c.text)), el('span', t(c.why)));
        li.append(a);
        steps.append(li);
      }
      parts.push(el('h3', t('Fix first'), 'health__title'), steps);
    } else {
      parts.push(el('h3', t('Nothing urgent to fix'), 'health__title'));
    }
    const cta = el('a', t(top.length ? 'Want us to fix this?' : 'Talk to us'), 'btn btn--primary');
    cta.href = `contact.html?service=${top.length ? top[0].service : 'strategy'}`;
    const more = el('details', '', 'health__all');
    more.append(el('summary', t(`See all ${checks.length} checks`)), all, el('p', t('A quick look at one page. Not a full check.'), 'planner__note'));
    parts.push(cta, more);
    log.replaceChildren();
    result.replaceChildren(...parts);
    box.dataset.state = 'done';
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
    button.disabled = true;
    box.dataset.state = 'thinking';
    status.textContent = t('One moment');
    result.replaceChildren();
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
      if (res.ok) show(data);
      else fail(data.error);
    } catch {
      fail('The check isn\'t available right now. Please try again in a moment.');
    } finally {
      button.disabled = false;
    }
  });
})();
