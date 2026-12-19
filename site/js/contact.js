/* ============================================================
   VanaThar Digital: contact form

   SETUP POINT ─ paste your form service URL here to switch on sending, e.g. a
   Formspree endpoint "https://formspree.io/f/xxxxxxx". Any service that accepts a
   POST of form data and answers 2xx works. Until it is set, the form never pretends
   to send: it tells the visitor it isn't connected yet.
   ============================================================ */
const FORM_ENDPOINT = '';

(() => {
  const form = document.querySelector('[data-contact-form]');
  if (!form) return;
  const t = window.t || ((s) => s); // js/i18n.js
  const status = form.querySelector('.form-status');
  const button = form.querySelector('button[type="submit"]');
  const buttonText = button.textContent;
  const messages = {
    name: 'Please enter your name.',
    email: 'Please enter an email address, like name@example.com.',
    message: 'Please tell us a little about what you need.',
  };
  form.noValidate = true; // we show our own, clearer messages

  // Preselect a service when arriving from a service page (contact.html?service=seo).
  const wanted = new URLSearchParams(location.search).get('service');
  if (wanted && form.elements.service) {
    const option = [...form.elements.service.options].find((o) => o.value === wanted);
    if (option) option.selected = true;
  }

  // The helper on the home page leaves a ready message here.
  try {
    const ready = sessionStorage.getItem('message');
    if (ready && !form.elements.message.value) form.elements.message.value = ready;
    sessionStorage.removeItem('message');
  } catch { /* storage blocked: start empty */ }

  const check = (field) => {
    const error = document.getElementById(`${field.id}-error`);
    const ok = field.checkValidity();
    field.setAttribute('aria-invalid', String(!ok));
    if (error) error.textContent = ok ? '' : t(messages[field.name] || field.validationMessage);
    return ok;
  };
  const setStatus = (state, text) => {
    status.dataset.state = state;
    status.textContent = t(text);
    if (text) status.focus();
  };

  form.addEventListener('input', (e) => { if (e.target.getAttribute('aria-invalid') === 'true') check(e.target); });
  form.addEventListener('focusout', (e) => { if (e.target.matches('[required]') && e.target.value) check(e.target); });

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const invalid = [...form.querySelectorAll('[required]')].filter((f) => !check(f));
    if (invalid.length) {
      setStatus('error', 'Please fill the marked boxes.');
      invalid[0].focus();
      return;
    }
    if (form.elements.company_website.value) return; // honeypot filled: almost certainly a bot

    if (!FORM_ENDPOINT) {
      setStatus('setup', 'This form isn\'t connected yet, so your message has not been sent.');
      return;
    }

    button.disabled = true;
    button.classList.add('is-loading');
    button.textContent = t('Sending…');
    try {
      const res = await fetch(FORM_ENDPOINT, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } });
      if (!res.ok) throw new Error(String(res.status));
      form.reset();
      setStatus('success', 'Thank you. Your message has been sent, and we\'ll get back to you by email.');
    } catch {
      setStatus('error', 'Sorry, your message couldn\'t be sent. Your text is still here, so please try again in a moment.');
    } finally {
      button.disabled = false;
      button.classList.remove('is-loading');
      button.textContent = t(buttonText);
    }
  });
})();
