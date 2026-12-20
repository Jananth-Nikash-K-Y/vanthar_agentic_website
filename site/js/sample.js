/* VanaThar Digital: sample website. Pick a business, type a name, and tap the numbers to see why each part helps.
   Nothing is sent anywhere; the typed name stays on this page. Every business here is made up. */
(() => {
  const stage = document.querySelector('[data-stage]'), controls = document.querySelector('[data-controls]');
  const t = window.t || ((s) => s);
  const el = (tag, className = '', text = '', ...kids) => { const n = Object.assign(document.createElement(tag), { className, textContent: text }); n.append(...kids); return n; };

  const sky = (a, b) => `<rect width="400" height="220" fill="${a}"/><path d="M0 180q100-26 200-8t200-6v54H0z" fill="${b}"/>`;
  const tree = (x, y, r = 22) => `<path d="M${x} ${y}v-${r * 1.6}" stroke="#6B4A2B" stroke-width="6"/><circle cx="${x}" cy="${y - r * 2}" r="${r}" fill="#4E8A45"/><circle cx="${x + r * 0.6}" cy="${y - r * 1.5}" r="${r * 0.7}" fill="#3C7337"/>`;
  const ART = { // our own drawings
    school: sky('#FBE7C3', '#8DB36B') + '<path d="M90 190v-86h220v86z" fill="#FFF8E9"/><path d="M78 106l122-54 122 54z" fill="#B4532F"/><path d="M182 190v-44a18 18 0 0 1 36 0v44z" fill="#6B3A22"/><g fill="#7FB4C4"><path d="M108 122h28v24h-28zM148 122h22v24h-22zM230 122h22v24h-22zM264 122h28v24h-28z"/></g><circle cx="200" cy="84" r="12" fill="#FFF8E9"/><path d="M200 77v7l5 3M200 52V24" stroke="#6B3A22" stroke-width="3" fill="none"/><path d="M201 24l30 9-30 9z" fill="#E08A2E"/>' + tree(48, 194) + tree(356, 196, 25),
    hospital: sky('#DDF0F2', '#A9CDB2') + '<path d="M70 192V92h96v100zM234 192V92h96v100z" fill="#F4FBFB"/><path d="M150 192V56h100v136z" fill="#fff"/><path d="M190 72h20v16h16v20h-16v16h-20v-16h-16V88h16z" fill="#1F7A86"/><path d="M182 192v-44h36v44z" fill="#1F7A86"/><g fill="#8CC5CC"><path d="M84 108h26v18H84zM122 108h22v18h-22zM84 142h26v18H84zM122 142h22v18h-22zM256 108h26v18h-26zM294 108h22v18h-22zM256 142h26v18h-26zM294 142h22v18h-22z"/></g>' + tree(40, 196) + tree(362, 196),
    jewellery: '<rect width="400" height="220" fill="#4A1526"/><path d="M110 220c0-52 44-70 60-98V70h60v52c16 28 60 46 60 98z" fill="#6E2439"/><path d="M152 112c4 62 92 62 96 0" fill="none" stroke="#E9B949" stroke-width="5"/><path d="M140 116c2 90 118 90 120 0" fill="none" stroke="#E9B949" stroke-width="3" stroke-dasharray="1 8" stroke-linecap="round"/><path d="M200 158l14 18-14 24-14-24z" fill="#F6DC93"/><path d="M200 166l7 10-7 13-7-13z" fill="#C23B4E"/><g fill="#E9B949"><circle cx="160" cy="146" r="6"/><circle cx="240" cy="146" r="6"/><circle cx="177" cy="160" r="5"/><circle cx="223" cy="160" r="5"/></g><g fill="#F6DC93"><path d="M60 50l4 12 12 4-12 4-4 12-4-12-12-4 12-4zM336 80l4 12 12 4-12 4-4 12-4-12-12-4 12-4zM316 30l3 8 8 3-8 3-3 8-3-8-8-3 8-3z"/></g>',
    shop: sky('#FCEBD0', '#D9B27C') + '<path d="M80 194V88h240v106z" fill="#FFF8E9"/><path d="M96 194v-64h136v64z" fill="#7A4A26"/><path d="M104 138h120v18H104zM104 164h120v22H104z" fill="#F3D9A6"/><g fill="#C2542D"><circle cx="120" cy="148" r="7"/><circle cx="138" cy="148" r="7"/><path d="M186 140h14v16h-14z"/></g><g fill="#5E8F3B"><circle cx="160" cy="148" r="7"/><path d="M112 168h16v18h-16zM172 168h16v18h-16z"/></g><g fill="#E0A030"><path d="M140 168h18v18h-18zM202 168h14v18h-14zM206 140h12v16h-12z"/></g><path d="M250 194v-64h52v64z" fill="#5B7F8C"/><path d="M68 92l16-40h232l16 40z" fill="#2F6B35"/><g fill="#FFF8E9"><path d="M112 52h30l-6 40h-34zM170 52h30v40h-34zM230 52h28l10 40h-34zM288 52h28l16 40h-34z"/></g>' + tree(40, 198, 18),
  };
  const BUSINESS = { // name, headline, line, three things people ask [title, text], hours [open, close, days open (0 = Sunday)], what the pictures show
    school: ['School', 'Your School', 'Happy children. Strong learning.', 'Classes from LKG to 12.', [['Admissions', 'Dates, age and papers needed'], ['Fees', 'Ask us for this year\'s fees'], ['School bus', 'Routes and pick-up times']], [9, 16, [1, 2, 3, 4, 5, 6]], ['Classroom', 'Playground', 'Library']],
    hospital: ['Hospital or clinic', 'Your Clinic', 'Good care, close to home.', 'Family doctor, child care and tests.', [['Doctors', 'Who is here, and on which days'], ['Book a visit', 'Choose a time on WhatsApp'], ['Tests', 'What we do, and how to prepare']], [8, 20, [1, 2, 3, 4, 5, 6]], ['Reception', 'Consulting room', 'Pharmacy']],
    jewellery: ['Jewellery', 'Your Jewellers', 'Made for your big day.', 'Wedding, daily wear and gifts.', [['Wedding sets', 'See new designs'], ['Today\'s gold rate', 'Updated every morning'], ['Custom orders', 'Bring your own design']], [10, 21, [0, 1, 2, 3, 4, 5, 6]], ['Necklaces', 'Bangles', 'Showroom']],
    shop: ['Shop or small business', 'Your Shop', 'Fresh things, every day.', 'Groceries, snacks and home needs.', [['Offers', 'What is cheaper this week'], ['Home delivery', 'Send your list on WhatsApp'], ['New today', 'Fresh stock from the morning']], [7, 22, [0, 1, 2, 3, 4, 5, 6]], ['Shelves', 'Fresh stock', 'Counter']],
  };
  const TIPS = [
    ['Say who you are', 'People should know what you do in three seconds.'],
    ['One tap to reach you', 'No typing numbers. They tap, and you get the call.'],
    ['Answer the first questions', 'Put what people ask most at the top. You get fewer repeat calls.'],
    ['Correct timings', 'This shows open or closed by itself, so nobody comes to a locked door.'],
    ['Real photos', 'Your own photos build more trust than any advertisement.'],
    ['Easy to find', 'The same name, address and map on Google bring people to your door.'],
  ];
  let kind = 'school', typed = '', tip = 0, phone = false;

  /* Controls */
  const chips = el('div', 'chips');
  chips.setAttribute('role', 'group');
  chips.setAttribute('aria-label', 'What do you run?');
  for (const id in BUSINESS) {
    const b = el('button', 'chip-btn', BUSINESS[id][0]);
    b.type = 'button'; b.dataset.id = id;
    b.addEventListener('click', () => { kind = id; draw(); });
    chips.append(b);
  }
  const name = Object.assign(el('input'), { id: 'sample-name', type: 'text', maxLength: 40, autocomplete: 'off' });
  name.addEventListener('input', () => { typed = name.value.trim(); stage.querySelectorAll('[data-name]').forEach((n) => { n.textContent = called(); }); });
  const label = el('label', '', 'Type your business name'); label.htmlFor = name.id;
  const size = el('button', 'btn btn--secondary sample__size', 'See it on a phone');
  size.type = 'button';
  size.addEventListener('click', () => { phone = !phone; mock.classList.toggle('mock--phone', phone); size.textContent = t(phone ? 'See it on a computer' : 'See it on a phone'); });
  controls.append(chips, el('div', 'field', '', label, name), size);
  const called = () => typed || t(BUSINESS[kind][1]);

  /* The sample page and the tip beside it */
  const mock = el('div', 'mock'), tour = el('div', 'tour');
  const step = el('p', 'tour__step'), title = el('h2'), text = el('p'), next = el('button', 'btn btn--primary', 'Next tip');
  next.type = 'button';
  next.addEventListener('click', () => pick((tip + 1) % TIPS.length, true));
  const words = el('div', '', '', step, title, text);
  words.setAttribute('aria-live', 'polite');
  tour.append(words, next);
  stage.append(mock, tour);

  function pick(i, move) {
    tip = i;
    mock.querySelectorAll('.spot').forEach((s, n) => { s.classList.toggle('is-on', n === i); s.querySelector('.spot__dot').setAttribute('aria-pressed', String(n === i)); });
    step.textContent = t(`Tip ${i + 1} of ${TIPS.length}`);
    title.textContent = t(TIPS[i][0]);
    text.textContent = t(TIPS[i][1]);
    if (move) { const r = mock.querySelectorAll('.spot')[i].getBoundingClientRect(); scrollTo({ top: scrollY + r.top - 90 }); }
  }
  const pretend = (button, line) => button.addEventListener('click', () => { step.textContent = t('On your real page'); title.textContent = button.textContent; text.textContent = t(line); });

  function openNow([from, to, days]) {
    const now = new Date(Date.now() + 5.5 * 36e5), hour = now.getUTCHours() + now.getUTCMinutes() / 60; // Indian time
    return days.includes(now.getUTCDay()) && hour >= from && hour < to;
  }
  const clock = (h) => `${h % 12 || 12}:00 ${h < 12 ? 'am' : 'pm'}`;

  function draw() {
    const [, , head, line, asks, hours, pictures] = BUSINESS[kind];
    for (const c of chips.children) c.setAttribute('aria-pressed', String(c.dataset.id === kind));
    const site = (className) => { const n = el('span', className, called()); n.dataset.name = ''; return n; };
    const art = el('div', 'mock__art'); art.innerHTML = `<svg viewBox="0 0 400 220" preserveAspectRatio="xMidYMid slice" aria-hidden="true">${ART[kind]}</svg>`; // our own file, never visitor text
    const act = (word, says) => { const b = el('button', 'mock__act', t(word)); b.type = 'button'; pretend(b, says); return b; };
    const open = openNow(hours);
    const status = el('p', `mock__open${open ? ' is-open' : ''}`, t(open ? 'Open now' : 'Closed now'));
    const spots = [
      el('div', 'mock__hero', '', el('div', '', '', site('mock__name'), el('p', 'mock__head', t(head)), el('p', '', t(line))), art),
      el('div', 'mock__acts', '', act('Call now', 'This calls your phone.'), act('WhatsApp', 'This opens a chat with you.'), act('Directions', 'This opens the way to you on the map.')),
      el('div', 'mock__cards', '', ...asks.map(([a, b]) => el('div', 'mock__card', '', el('strong', '', t(a)), el('p', '', t(b))))),
      el('div', 'mock__time', '', status, el('p', '', `${clock(hours[0])} – ${clock(hours[1])}`), el('p', '', t(hours[2].length === 7 ? 'Open every day' : 'Closed on Sunday'))),
      el('div', 'mock__photos', '', ...pictures.map((p) => el('div', 'mock__photo', '', el('span', '', t('Your photo')), el('strong', '', t(p))))),
      el('div', 'mock__map', '', el('div', 'mock__pin'), el('div', '', '', site('mock__name'), el('p', '', t('Your street, your town')))),
    ].map((part, i) => {
      const dot = el('button', 'spot__dot', i + 1);
      dot.type = 'button';
      dot.setAttribute('aria-label', `${t(`Tip ${i + 1} of ${TIPS.length}`)}: ${t(TIPS[i][0])}`);
      dot.addEventListener('click', () => pick(i));
      return el('section', 'spot', '', dot, part);
    });
    mock.dataset.kind = kind;
    mock.replaceChildren(el('div', 'mock__bar', '', el('i'), el('i'), el('i'), el('span', '', `your-${kind === 'hospital' ? 'clinic' : kind}.example`)), ...spots);
    pick(tip);
  }
  draw();
  addEventListener('translated', draw);
})();
