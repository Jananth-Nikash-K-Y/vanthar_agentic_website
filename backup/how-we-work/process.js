/* VanaThar Digital: "How we work", made tappable. Pick a business, then fill the glasses step by step; a small picture
   shows what happens at each step. Everything shown is an example, not a real client.
   Without JavaScript the four plain steps in the HTML stay as they are. */
(() => {
  const list = document.querySelector('.process');
  const work = document.querySelector('[data-work]');
  if (!list || !work) return;
  const t = window.t || ((s) => s);
  const el = (tag, className = '', text = '', ...kids) => { const n = Object.assign(document.createElement(tag), { className, textContent: text }); n.append(...kids); return n; };

  const BUSINESS = { // what they tell us, the plan (three steps), what we make [name, line], what we look at
    school: ['School', 'Few new students this year.', ['Put your place on Google Maps', 'Make one simple web page', 'Tell parents before admissions open'], ['Your School', 'Admissions are open. Come and visit.'], 'Parents who called'],
    hospital: ['Hospital or clinic', 'People nearby don\'t know our timings.', ['Put your place on Google Maps', 'Use WhatsApp Business', 'Share health tips and camp dates'], ['Your Clinic', 'Open today. Call to book a visit.'], 'Patients who called'],
    jewellery: ['Jewellery', 'We need more wedding orders.', ['Share real photos every week', 'Ask happy customers for a review', 'Share new designs before wedding season'], ['Your Jewellers', 'New wedding designs. Visit our showroom.'], 'Families who visited'],
    shop: ['Shop or small business', 'New people don\'t find our shop.', ['Put your place on Google Maps', 'Ask happy customers for a review', 'Share festival offers early'], ['Your Shop', 'Festival offers start this week.'], 'Customers who called'],
  };
  const STEPS = [ // what happens, in one line each
    ['You talk. We listen.', 'One short call or WhatsApp chat. No technical words.'],
    ['You get a short plan.', 'Three steps, in simple words. Nothing starts until you say yes.'],
    ['We build it for you.', 'You see everything before your customers do.'],
    ['You see what changed.', 'A simple report. We keep what works and change what doesn\'t.'],
  ];
  let business = 'school', step = 0;

  const SCENES = [
    (b) => el('div', 'scene scene--chat', '', el('p', 'bubble bubble--you', t(b[1])), el('p', 'bubble', t('We can help. When can we call you?'))),
    (b) => { const ol = el('ol', 'scene scene--plan'); ol.setAttribute('role', 'list'); ol.append(...b[2].map((x) => el('li', '', t(x)))); return ol; },
    (b) => el('div', 'scene scene--page', '', el('i', 'scene__photo'), el('strong', '', t(b[3][0])), el('p', '', t(b[3][1])), el('span', 'scene__call', t('Call now'))),
    (b) => { const bars = el('div', 'scene__bars'); bars.append(...[22, 30, 41, 55, 72, 90].map((h, i) => { const n = el('i'); n.style.setProperty('--h', `${h}%`); n.style.setProperty('--i', i); return n; })); return el('div', 'scene scene--bars', '', el('strong', '', t(b[4])), bars); },
  ];

  /* Business choice: the same chips as the helper */
  const chips = el('div', 'chips work__pick');
  chips.setAttribute('role', 'group');
  chips.setAttribute('aria-label', t('What do you run?'));
  for (const [id, b] of Object.entries(BUSINESS)) {
    const button = el('button', 'chip-btn', t(b[0]));
    button.type = 'button';
    button.addEventListener('click', () => { business = id; show(); });
    button.dataset.id = id;
    chips.append(button);
  }
  list.before(chips);

  /* Each glass becomes a button */
  const items = [...list.children];
  const buttons = items.map((li, i) => {
    const h = li.querySelector('h3'), button = el('button', 'process__btn');
    button.type = 'button';
    button.append(...h.childNodes);
    button.addEventListener('click', () => { step = i; show(); });
    h.append(button);
    return button;
  });
  list.classList.add('process--live');

  const title = el('h3'), line = el('p'), next = el('button', 'btn btn--primary', t('Next step'));
  const start = el('a', 'btn btn--primary', t('Start with us'));
  next.type = 'button';
  start.href = 'contact';
  next.addEventListener('click', () => { step++; show(); if (step === 3) start.focus({ preventScroll: true }); });
  const words = el('div', 'work__words', '', title, line);
  words.setAttribute('aria-live', 'polite');
  const picture = el('div', 'work__picture');
  work.append(words, picture, el('div', 'work__go', '', next, start));

  function show() {
    const b = BUSINESS[business];
    for (const c of chips.children) c.setAttribute('aria-pressed', String(c.dataset.id === business));
    items.forEach((li, i) => li.classList.toggle('is-full', i <= step));
    buttons.forEach((x, i) => (i === step ? x.setAttribute('aria-current', 'step') : x.removeAttribute('aria-current')));
    title.textContent = t(STEPS[step][0]);
    line.textContent = t(STEPS[step][1]);
    next.hidden = step === 3;
    start.hidden = step !== 3;
    picture.replaceChildren(el('span', 'work__tag', t('Example')), SCENES[step](b));
  }
  show();
  work.hidden = false;
  document.querySelector('[data-work-hint]').hidden = false;
})();
