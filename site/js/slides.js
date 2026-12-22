/* VanaThar Digital: "What happens when people can't find you", one problem at a time.
   Each stays for 10 seconds and only while it is on screen. It waits while someone points at it or uses it, and can be paused.
   Without JavaScript, all of them show as a list. With reduced motion, nothing moves by itself. */
(() => {
  const list = document.querySelector('[data-slides]');
  if (!list) return;
  const SECONDS = 10, slides = [...list.children];
  const bar = document.createElement('div');
  bar.className = 'slides__bar';
  bar.innerHTML = '<button type="button" class="btn btn--secondary" aria-label="Previous problem">←</button><p></p><button type="button" class="btn btn--secondary" aria-label="Next problem">→</button><button type="button" class="btn btn--secondary slides__pause"></button>';
  const [back, next, pause] = bar.querySelectorAll('button'), count = bar.querySelector('p');
  let at = 0, waited = 0, paused = matchMedia('(prefers-reduced-motion: reduce)').matches, seen = false, busy = false;

  function show(i) {
    at = (i + slides.length) % slides.length;
    waited = 0;
    slides.forEach((s, n) => s.classList.toggle('is-on', n === at));
    count.textContent = `${at + 1} of ${slides.length}`;
  }
  function setPaused(on) {
    paused = on;
    pause.textContent = on ? 'Play' : 'Pause';
    count.setAttribute('aria-live', on ? 'polite' : 'off');
  }
  const pick = (step) => { setPaused(true); show(at + step); }; // someone who picks one wants to read it
  back.addEventListener('click', () => pick(-1));
  next.addEventListener('click', () => pick(1));
  pause.addEventListener('click', () => { waited = 0; setPaused(!paused); });

  const calm = () => { busy = list.matches(':hover') || list.contains(document.activeElement); };
  for (const e of ['pointerenter', 'pointerleave', 'focusin', 'focusout']) list.addEventListener(e, () => setTimeout(calm));
  new IntersectionObserver(([e]) => { seen = e.isIntersecting; }, { threshold: 0.4 }).observe(list);
  setInterval(() => { if (!paused && seen && !busy && !document.hidden && ++waited >= SECONDS) show(at + 1); }, 1000);

  list.classList.add('is-slides');
  list.after(bar);
  setPaused(paused);
  show(0);
})();
