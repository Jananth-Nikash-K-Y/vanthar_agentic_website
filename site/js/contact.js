/* ============================================================
   VanaThar Digital: contact form
   Nothing is sent to a server: the form opens WhatsApp with the message typed in.
   The WhatsApp number is in the HTML footer ([data-wa]).
   ============================================================ */
(() => {
  const form = document.querySelector('[data-contact-form]');
  if (!form) return;
  const t = window.t || ((s) => s); // js/i18n.js
  const status = form.querySelector('.form-status');
  const messages = {
    name: 'Please enter your name.',
    message: 'Please tell us a little about what you need.',
  };
  form.noValidate = true; // we show our own, clearer messages

  // Preselect a service when arriving from a service page (contact.html?service=seo).
  const wanted = new URLSearchParams(location.search).get('service');
  if (wanted) {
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
    const ok = field.value.trim() !== '';
    field.setAttribute('aria-invalid', String(!ok));
    document.getElementById(`${field.id}-error`).textContent = ok ? '' : t(messages[field.name]);
    return ok;
  };
  const setStatus = (state, text) => {
    status.dataset.state = state;
    status.textContent = t(text);
    status.focus();
  };

  form.addEventListener('input', (e) => { if (e.target.getAttribute('aria-invalid') === 'true') check(e.target); });

  form.addEventListener('submit', (e) => {
    e.preventDefault();
    const invalid = [...form.querySelectorAll('[required]')].filter((f) => !check(f));
    if (invalid.length) {
      setStatus('error', 'Please fill the marked boxes.');
      invalid[0].focus();
      return;
    }
    const { name, business, service, message } = form.elements;
    const hello = t('Hello VanaThar Digital, I need help.');
    const text = [
      hello,
      [name.value.trim(), business.value.trim()].filter(Boolean).join(' · '),
      service.value && service.selectedOptions[0].textContent.trim(),
      message.value.replace(hello, '').trim(), // the helper's message already has the greeting
    ].filter(Boolean).join('\n');
    const url = `${document.querySelector('.site-footer [data-wa]').href.split('?')[0]}?text=${encodeURIComponent(text)}`;
    const tab = window.open(url, '_blank');
    if (tab) tab.opener = null;
    else location.href = url; // new tabs blocked
    setStatus('success', 'Tap Send in WhatsApp to finish.');
  });
})();
