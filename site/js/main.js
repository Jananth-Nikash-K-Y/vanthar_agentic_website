/* VanaThar Digital: shared behaviour for every page (mobile menu, scroll reveal, footer year). */
(() => {
  const root = document.documentElement;
  root.classList.add('js');

  /* Mobile menu: aria-expanded on the button, Esc closes and returns focus to it. */
  const header = document.querySelector('.site-header');
  const toggle = header && header.querySelector('.nav-toggle');
  if (toggle) {
    const setOpen = (open) => {
      toggle.setAttribute('aria-expanded', String(open));
      header.classList.toggle('is-open', open);
    };
    toggle.addEventListener('click', () => setOpen(toggle.getAttribute('aria-expanded') !== 'true'));
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && header.classList.contains('is-open')) { setOpen(false); toggle.focus(); }
    });
    header.querySelector('.site-nav').addEventListener('click', (e) => { if (e.target.closest('a')) setOpen(false); });
    matchMedia('(min-width: 53.75em)').addEventListener('change', (e) => { if (e.matches) setOpen(false); });
  }

  /* Scroll reveal: only hides content if it can reveal it again. */
  const items = document.querySelectorAll('.reveal');
  if (items.length && 'IntersectionObserver' in window && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
    root.classList.add('reveal-ready');
    const io = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) { entry.target.classList.add('is-in'); io.unobserve(entry.target); }
      });
    }, { rootMargin: '0px 0px -8% 0px' });
    items.forEach((el) => io.observe(el));
  }

  /* WhatsApp links open the chat with a greeting already typed. The number itself is in the HTML. */
  document.querySelectorAll('[data-wa]').forEach((link) => link.addEventListener('click', () => {
    link.href = `${link.href.split('?')[0]}?text=${encodeURIComponent(window.t('Hello VanaThar Digital, I need help.'))}`;
  }));

  document.querySelectorAll('[data-year]').forEach((el) => { el.textContent = new Date().getFullYear(); });
})();
