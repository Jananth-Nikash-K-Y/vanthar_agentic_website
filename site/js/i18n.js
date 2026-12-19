/* VanaThar Digital: languages. English lives in the HTML and scripts; lang/ta.json and lang/hi.json map each English
   text to its translation (# stands for a number). A text with no translation simply stays in English.
   Change an English text? Change the same text in both files. */
(() => {
  const LANGS = { en: 'English', ta: 'தமிழ்', hi: 'हिन्दी' };
  const root = document.documentElement;
  let lang = new URLSearchParams(location.search).get('lang'); // a link like index.html?lang=ta opens in Tamil
  try {
    if (LANGS[lang]) localStorage.setItem('lang', lang);
    else lang = localStorage.getItem('lang');
  } catch { /* storage blocked: the choice just isn't remembered */ }
  if (!LANGS[lang]) lang = 'en';

  let dict = {};
  const norm = (s) => s.replace(/\s+/g, ' ').trim();
  window.t = (text) => {
    const key = norm(text);
    if (dict[key]) return dict[key];
    const nums = [];
    const hit = dict[key.replace(/\d+(?:\.\d+)?/g, (n) => { nums.push(n); return '#'; })];
    return hit ? hit.replace(/#(\d)?/g, (_, i) => (i ? nums[i - 1] : nums.shift())) : text;
  };

  function translate(node) {
    if (node.nodeType === 3) {
      const key = norm(node.nodeValue);
      if (key && dict[key]) node.nodeValue = node.nodeValue.replace(/\S[\s\S]*\S|\S/, () => dict[key]);
      return;
    }
    if (node.nodeType !== 1 || node.matches('script, style, svg, video, [data-english-only], [data-lang-pick]')) return;
    for (const name of ['placeholder', 'aria-label', 'alt']) {
      const key = node.getAttribute(name);
      if (key && dict[key]) node.setAttribute(name, dict[key]);
    }
    const whole = dict[norm(node.innerHTML)];
    if (whole) node.innerHTML = whole; // our own file, never visitor text
    else node.childNodes.forEach(translate);
  }

  const ready = new Promise((done) => document.addEventListener('DOMContentLoaded', done));
  const base = document.currentScript.src.replace(/js\/i18n\.js.*$/, '');

  if (lang !== 'en') {
    root.lang = lang;
    root.classList.add('lang-wait'); // hides the page for a moment so English doesn't flash first
    const reveal = () => root.classList.remove('lang-wait');
    setTimeout(reveal, 2000);
    Promise.all([fetch(`${base}lang/${lang}.json`).then((r) => r.json()), ready]).then(([d]) => {
      dict = d;
      translate(document.body);
      const english = document.querySelector('[data-english-only]');
      if (english) {
        const note = Object.assign(document.createElement('p'), { className: 'container lang-note', textContent: window.t('This page is in English for now.') });
        note.lang = lang;
        english.prepend(note);
      }
      dispatchEvent(new Event('resize')); // text lengths changed: the film measures itself again
    }).catch(() => { root.lang = 'en-IN'; }).finally(reveal);
  }

  ready.then(() => {
    const pick = document.createElement('select');
    pick.className = 'lang-pick';
    pick.dataset.langPick = '';
    pick.setAttribute('aria-label', 'Language / மொழி / भाषा');
    for (const [code, name] of Object.entries(LANGS)) {
      const o = new Option(name, code, false, code === lang);
      o.lang = code;
      pick.append(o);
    }
    pick.addEventListener('change', () => {
      try { localStorage.setItem('lang', pick.value); } catch { /* the address below still carries it */ }
      const url = new URL(location.href);
      url.searchParams.set('lang', pick.value);
      location.replace(url);
      if (url.href === location.href) location.reload();
    });
    document.querySelector('.site-header__inner .nav-toggle').before(pick);
  });
})();
