/* VanaThar Digital: shared link to the AI (api/ask.php) for js/planner.js and js/health.js.
   ready: resolves true when the server has a key. send(data): never throws, {} on any failure.
   mic(box): turns on the Speak button inside box; the words go into its textarea. */
window.vanaAI = (() => {
  const t = window.t || ((s) => s);
  const lang = document.documentElement.lang.slice(0, 2);
  const URL_ = 'api/ask.php';
  const ready = fetch(URL_).then((r) => r.json()).then((d) => !!d.ai).catch(() => false);
  const send = (data) => fetch(URL_, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data), signal: AbortSignal.timeout(22000) }).then((r) => r.json()).catch(() => ({}));

  function mic(box) {
    const button = box.querySelector('[data-mic]');
    if (!navigator.mediaDevices || !window.MediaRecorder) return;
    const own = box.querySelector('textarea');
    const label = button.querySelector('[data-mic-label]');
    const note = box.querySelector('[data-mic-status]');
    let recorder, timer;
    button.hidden = false;
    const idle = (text = '') => { button.setAttribute('aria-pressed', 'false'); button.disabled = false; label.textContent = t('Speak'); note.textContent = text; };
    button.addEventListener('click', async () => {
      if (recorder?.state === 'recording') return recorder.stop();
      button.disabled = true;
      let stream;
      try { stream = await navigator.mediaDevices.getUserMedia({ audio: true }); } catch { return idle(t('Please allow the microphone, or type instead.')); }
      const parts = [];
      recorder = new MediaRecorder(stream, { audioBitsPerSecond: 32000 });
      recorder.ondataavailable = (e) => parts.push(e.data);
      recorder.onstop = async () => {
        clearTimeout(timer);
        stream.getTracks().forEach((track) => track.stop());
        button.disabled = true;
        note.textContent = t('Writing it down');
        const body = new FormData();
        body.append('audio', new Blob(parts, { type: recorder.mimeType }), 'speech');
        body.append('lang', lang);
        const text = await fetch(URL_, { method: 'POST', body, signal: AbortSignal.timeout(20000) }).then((r) => r.json()).then((d) => d.text).catch(() => '');
        if (text) own.value = `${own.value.trim()} ${text}`.trim().slice(0, own.maxLength);
        idle(t(text ? 'Check the words, then tap the button.' : 'We couldn\'t hear that. Try again or type.'));
      };
      recorder.start();
      timer = setTimeout(() => recorder.state === 'recording' && recorder.stop(), 30000);
      button.disabled = false;
      button.setAttribute('aria-pressed', 'true');
      label.textContent = t('Stop');
      note.textContent = t('Listening');
    });
  }
  return { ready, send, mic };
})();
