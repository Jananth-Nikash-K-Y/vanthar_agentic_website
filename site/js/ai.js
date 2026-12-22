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
    const LOUD = 0.012; // quietest sound that counts as talking (0 to 1); raise it if noisy rooms are heard as speech
    let recorder;
    button.hidden = false;
    const idle = (text = '') => { button.setAttribute('aria-pressed', 'false'); button.disabled = false; label.textContent = t('Speak'); note.textContent = text; };
    button.addEventListener('click', async () => {
      if (recorder?.state === 'recording') return recorder.stop();
      button.disabled = true;
      const Sound = window.AudioContext || window.webkitAudioContext, sound = Sound && new Sound(); // made during the tap, or iPhones keep it off
      let stream;
      try { stream = await navigator.mediaDevices.getUserMedia({ audio: true }); } catch (e) {
        sound?.close();
        return idle(t(e.name === 'NotFoundError' ? 'We can\'t find a microphone. Please type instead.' : 'Please allow the microphone, or type instead.'));
      }
      await sound?.resume().catch(() => {});
      const parts = [], began = Date.now(), measures = sound?.state === 'running';
      let ear, watch, floor = 1, loud = 0, heard = 0; // heard: when we last heard talking

      /* Listens to the volume: moves the button's ring, notices talking, and stops by itself. */
      function listen() {
        const now = Date.now();
        if (measures) {
          const wave = new Float32Array(ear.fftSize);
          ear.getFloatTimeDomainData(wave);
          const level = Math.hypot(...wave) / Math.sqrt(wave.length);
          floor = Math.min(level, floor * 1.02 + 0.00001); // the room's own noise
          loud = level > Math.max(LOUD, Math.min(floor * 3, 0.05)) ? loud + 1 : 0;
          button.style.setProperty('--loud', Math.min(level * 8, 1).toFixed(2));
          if (loud > 2) { if (!heard) note.textContent = t('We can hear you'); heard = now; } // a click or a bump is shorter
        }
        if (now - began > 30000 || measures && now - (heard || began) > (heard ? 2000 : 8000)) recorder.stop();
      }

      recorder = new MediaRecorder(stream, { audioBitsPerSecond: 32000 });
      recorder.ondataavailable = (e) => parts.push(e.data);
      recorder.onstop = async () => {
        clearInterval(watch);
        stream.getTracks().forEach((track) => track.stop());
        sound?.close();
        button.style.removeProperty('--loud');
        if (measures && !heard) return idle(t('We didn\'t hear anything. Check your microphone, or type instead.')); // silence is never sent
        button.setAttribute('aria-pressed', 'false');
        button.disabled = true;
        note.textContent = t('Writing it down');
        const body = new FormData();
        body.append('audio', new Blob(parts, { type: recorder.mimeType }), 'speech');
        body.append('lang', lang);
        const text = await fetch(URL_, { method: 'POST', body, signal: AbortSignal.timeout(20000) }).then((r) => r.json()).then((d) => d.text).catch(() => '');
        if (text) own.value = `${own.value.trim()} ${text}`.trim().slice(0, own.maxLength);
        idle(t(text ? 'Check the words, then tap the button.' : 'We couldn\'t hear that. Try again or type.'));
      };
      if (measures) { ear = sound.createAnalyser(); ear.fftSize = 2048; sound.createMediaStreamSource(stream).connect(ear); }
      recorder.start();
      watch = setInterval(listen, 80);
      button.disabled = false;
      button.setAttribute('aria-pressed', 'true');
      label.textContent = t('Stop');
      note.textContent = t('Listening. Speak now.');
    });
  }
  return { ready, send, mic };
})();
