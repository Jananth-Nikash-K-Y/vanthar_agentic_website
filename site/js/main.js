/* VanaThar Digital: shared behaviour for every page (scroll reveal, WhatsApp greeting, footer year). */
(() => {
  const root = document.documentElement;
  root.classList.add('js');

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
