/* VanaThar Digital: "Ask us anything". Tapped questions use the fixed answers below, with no AI.
   Typed or spoken questions go to the AI when api/ask.php has a key. Replies are text only. */
(() => {
  const chips = document.querySelector('[data-ask-chips]');
  if (!chips) return;
  const t = window.t;
  const form = document.querySelector('[data-ask]');
  const box = document.querySelector('[data-answer]');
  const FIXED = [
    ['Do I need a website?', 'Not to start. A Google Maps listing and WhatsApp can come first.'],
    ['Do I need to know English or marketing?', 'No. We keep every word simple.'],
    ['How much does it cost?', 'It depends on what you need. Tell us, and we will talk it through.'],
    ['How soon will I see results?', 'It takes time. We never promise fixed results.'],
    ['Where do you work?', 'All across India, from Kashmir to Kanyakumari.'],
  ];

  function show(question, answer) {
    const q = Object.assign(document.createElement('h3'), { textContent: question });
    const a = Object.assign(document.createElement('p'), { textContent: answer });
    const link = Object.assign(document.createElement('a'), { textContent: t('Ask more on WhatsApp'), target: '_blank', rel: 'noopener' });
    link.href = `${document.querySelector('.site-footer [data-wa]').href.split('?')[0]}?text=${encodeURIComponent(`${t('Hello VanaThar Digital, I need help.')}\n${question}`)}`;
    const p = document.createElement('p');
    p.append(link);
    box.hidden = false;
    box.replaceChildren(q, a, p);
  }

  for (const [q, a] of FIXED) {
    const b = Object.assign(document.createElement('button'), { type: 'button', className: 'chip-btn', textContent: t(q) });
    b.setAttribute('aria-pressed', 'false');
    b.addEventListener('click', () => {
      chips.querySelectorAll('button').forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
      show(t(q), t(a));
    });
    chips.append(b);
  }

  window.vanaAI.ready.then((on) => {
    if (!on) return;
    form.hidden = false;
    window.vanaAI.mic(form);
  });
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const question = form.elements.question.value.trim();
    const button = form.querySelector('[type="submit"]');
    if (!question || button.disabled) return;
    button.disabled = true;
    box.hidden = false;
    box.textContent = t('One moment');
    chips.querySelectorAll('button').forEach((x) => x.setAttribute('aria-pressed', 'false'));
    const { answer } = await window.vanaAI.send({ lang: document.documentElement.lang.slice(0, 2), question });
    button.disabled = false;
    show(question, answer || t('We can\'t answer that here right now. Please ask us on WhatsApp.'));
  });
})();
