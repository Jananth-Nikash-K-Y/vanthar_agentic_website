/* VanaThar Digital: the helper. Tap a business and a need, get three short steps.
   The built-in steps below always work. When api/ask.php has a key, people can also type or speak, and the AI writes
   the steps. If the AI is busy, full or down, the built-in steps are shown instead. Replies are text only. */
(() => {
  const form = document.querySelector('[data-planner]');
  if (!form) return;
  const t = window.t || ((s) => s);
  const lang = document.documentElement.lang.slice(0, 2);
  const box = document.querySelector('[data-planner-output]');
  const status = box.querySelector('[data-status]');
  const plan = box.querySelector('[data-plan]');
  const error = form.querySelector('[data-error]');
  const button = form.querySelector('[type="submit"]');
  const own = form.elements.own;
  const toResult = () => box.scrollIntoView({ block: innerWidth < 896 ? 'start' : 'nearest' });
  const el = (tag, text = '', className = '') => Object.assign(document.createElement(tag), { textContent: text, className });

  const MORE = { school: 'More admissions', college: 'More admissions', hospital: 'More patients', workshop: 'More repair jobs', shop: 'More customers' };
  const STEPS = { // [what to do, why, service id in services.html]
    maps: ['Put your place on Google Maps', 'Add phone, timings and photos. It is free.', 'seo'],
    reviews: ['Ask happy customers for a review', 'Honest reviews help new people trust you.', 'seo'],
    whatsapp: ['Use WhatsApp Business', 'Show your timings and reply faster.', 'social'],
    page: ['Make one simple web page', 'Say what you do, where you are and how to call.', 'websites'],
    photos: ['Share real photos every week', 'Show your work. Ask before using anyone\'s photo.', 'social'],
    ask: ['Ask new people how they found you', 'Write it down. Soon you will see what works.', 'analytics'],
    school: ['Tell parents before admissions open', 'Share dates, fees and how to visit.', 'content'],
    hospital: ['Share health tips and camp dates', 'Useful posts help families remember you.', 'content'],
    workshop: ['Remind customers when service is due', 'A short WhatsApp message is enough.', 'content'],
    shop: ['Share festival offers early', 'People plan before the festival day.', 'content'],
  };
  function builtIn(business, goal) {
    const season = business === 'college' ? 'school' : business;
    const trust = business === 'hospital' ? 'page' : 'reviews'; // no patient reviews for hospitals
    const ids = { found: ['maps', 'page', trust === 'page' ? 'whatsapp' : trust], more: ['maps', season, 'whatsapp'], known: ['photos', season, trust], unsure: ['maps', 'whatsapp', 'ask'] }[goal || 'unsure'];
    return ids.map((id) => ({ title: t(STEPS[id][0]), why: t(STEPS[id][1]), service: STEPS[id][2] }));
  }

  function show(steps) {
    const list = el('ol', '', 'planner__steps');
    for (const s of steps) {
      const li = el('li');
      const a = el('a', '', 'service-link');
      a.href = `services.html#${s.service}`;
      a.append(el('strong', s.title), el('span', s.why));
      li.append(a);
      list.append(li);
    }
    const said = (name) => form.querySelector(`[name="${name}"]:checked`)?.labels[0].textContent.trim();
    const message = [t('Hello VanaThar Digital, I need help.'), [said('business'), said('goal')].filter(Boolean).join(' · '), own.value.trim(), ...steps.map((s, i) => `${i + 1}. ${s.title}`)].filter(Boolean).join('\n');
    const share = el('a', t('Send on WhatsApp'), 'btn btn--primary');
    share.href = `${document.querySelector('.site-footer [data-wa]').href.split('?')[0]}?text=${encodeURIComponent(message)}`;
    share.target = '_blank';
    share.rel = 'noopener';
    const talk = el('a', t('Ask us to do it'), 'btn btn--secondary');
    talk.href = `contact.html?service=${steps[0].service}`;
    talk.addEventListener('click', () => { try { sessionStorage.setItem('message', message); } catch { /* private mode: the form just starts empty */ } });
    const row = el('div', '', 'btn-row');
    row.append(share, talk);
    plan.replaceChildren(list, row);
    box.dataset.state = 'done';
    status.textContent = t('Your 3 steps');
    toResult();
  }

  async function askAi(data) {
    const res = await fetch('api/ask.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data), signal: AbortSignal.timeout(22000) });
    return (await res.json()).steps;
  }

  // "More customers" uses each business's own word.
  const more = form.querySelector('[name="goal"][value="more"]').nextElementSibling;
  form.addEventListener('change', (e) => { if (e.target.name === 'business') more.textContent = t(MORE[e.target.value]); });

  let ai = false;
  form.noValidate = true;
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (button.disabled) return;
    const business = form.elements.business.value;
    const goal = form.elements.goal.value;
    const text = own.value.trim();
    error.textContent = !business ? t('Tap what you run.') : !goal && !text ? t('Tap what you need.') : '';
    if (error.textContent) return form.querySelector(business ? '[name="goal"]' : '[name="business"]').focus();
    let steps;
    if (ai && text) { // taps alone never use the daily AI limit
      button.disabled = true;
      box.dataset.state = 'thinking';
      status.textContent = t('One moment');
      plan.replaceChildren();
      toResult();
      steps = await askAi({ lang, business, goal, text }).catch(() => null);
      button.disabled = false;
    }
    show(steps || builtIn(business, goal));
  });

  /* Typing and speaking appear only when the AI is available. */
  fetch('api/ask.php').then((r) => r.json()).then((d) => {
    if (!d.ai) return;
    ai = true;
    form.querySelector('[data-own]').hidden = false;
    setUpMic();
  }).catch(() => {});

  function setUpMic() {
    const mic = form.querySelector('[data-mic]');
    if (!navigator.mediaDevices || !window.MediaRecorder) return;
    const label = mic.querySelector('[data-mic-label]');
    const note = document.getElementById('own-status');
    let recorder, timer;
    mic.hidden = false;
    const idle = (text = '') => { mic.setAttribute('aria-pressed', 'false'); mic.disabled = false; label.textContent = t('Speak'); note.textContent = text; };
    mic.addEventListener('click', async () => {
      if (recorder?.state === 'recording') return recorder.stop();
      mic.disabled = true;
      let stream;
      try { stream = await navigator.mediaDevices.getUserMedia({ audio: true }); } catch { return idle(t('Please allow the microphone, or type instead.')); }
      const parts = [];
      recorder = new MediaRecorder(stream, { audioBitsPerSecond: 32000 });
      recorder.ondataavailable = (e) => parts.push(e.data);
      recorder.onstop = async () => {
        clearTimeout(timer);
        stream.getTracks().forEach((track) => track.stop());
        mic.disabled = true;
        note.textContent = t('Writing it down');
        const body = new FormData();
        body.append('audio', new Blob(parts, { type: recorder.mimeType }), 'speech');
        body.append('lang', lang);
        const text = await fetch('api/ask.php', { method: 'POST', body, signal: AbortSignal.timeout(20000) }).then((r) => r.json()).then((d) => d.text).catch(() => '');
        if (text) own.value = `${own.value.trim()} ${text}`.trim().slice(0, 500);
        idle(t(text ? 'Check the words, then tap the button.' : 'We couldn\'t hear that. Try again or type.'));
      };
      recorder.start();
      timer = setTimeout(() => recorder.state === 'recording' && recorder.stop(), 30000);
      mic.disabled = false;
      mic.setAttribute('aria-pressed', 'true');
      label.textContent = t('Stop');
      note.textContent = t('Listening');
    });
  }
})();
