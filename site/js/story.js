/* Home film: one real clip per chapter, pinned behind the copy.
   As you scroll, the next clip fades in and each clip slowly pushes in, like a camera move.
   Only one clip plays at a time; the next one is fetched as soon as the current one can play. Nothing loads before the page itself.
   Reduced motion, Data Saver or a 2G-speed connection: still frames (posters) only, no playback, no zoom.

   To change a clip: see tools/make_clips.py, which writes <name>-4k.mp4, <name>-2k.mp4, <name>-tall.mp4 (and .av1.mp4 versions)
   and the still <name>-2k.webp. data-4k marks the clips that have a 4K version. */
(() => {
  const section = document.querySelector('[data-journey]');
  if (!section) return;

  const PUSH_IN = 0.08; // how far each clip zooms while it is on screen (0 turns the camera move off)

  const clips = [...section.querySelectorAll('.journey__clip')];
  const chapters = [...section.querySelectorAll('[data-chapter]')];
  const faders = chapters.map((ch) => ch.querySelector('[data-fade]'));
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const net = navigator.connection;
  const saveData = !!net && (net.saveData || /2g/.test(net.effectiveType)); // not 3G: browsers often report "3g" on ordinary Indian connections
  const tall = matchMedia('(max-aspect-ratio: 5/8)'); // upright phones show only the middle, so they get the 1080x1920 crop
  let centers = [], onScreen = true, loaded = false, queued = false, av1 = false, big = false;
  const slow = !!net && (net.effectiveType === '3g' || net.downlink < 5);
  const moving = () => !reduced.matches && !saveData;

  const clamp01 = (x) => Math.min(1, Math.max(0, x));
  const smooth = (a, b, x) => { const t = clamp01((x - a) / (b - a)); return t * t * (3 - 2 * t); };

  function measure() {
    const y = window.scrollY;
    centers = chapters.map((ch) => { const r = ch.getBoundingClientRect(); return r.top + y + r.height / 2; });
  }
  // 0 at the first chapter's centre, 1 at the second's, and so on.
  function progress() {
    const v = window.scrollY + window.innerHeight / 2;
    if (!centers.length || v <= centers[0]) return 0;
    for (let k = 0; k < centers.length - 1; k++) {
      if (v < centers[k + 1]) return k + (v - centers[k]) / (centers[k + 1] - centers[k]);
    }
    return centers.length - 1;
  }

  // Attach the still, and once the page has loaded (and motion is allowed) start buffering the clip.
  function wake(v) {
    if (v.dataset.poster) { v.poster = v.dataset.poster; delete v.dataset.poster; }
    if (loaded && moving() && v.dataset.src) { v.preload = 'auto'; v.src = (tall.matches ? v.dataset.srcTall : big && '4k' in v.dataset ? v.dataset.src.replace('-2k', '-4k') : v.dataset.src).replace('.mp4', av1 ? '.av1.mp4' : '.mp4'); delete v.dataset.src; }
  }

  function render() {
    queued = false;
    const p = progress();
    const k = Math.min(Math.floor(p), clips.length - 1);
    const mix = smooth(0.3, 0.7, p - k); // the next clip fades in across the middle of the scroll between chapters
    const ahead = clips[k].readyState > 3 ? 2 : 1;
    const live = onScreen && !document.hidden && moving();

    clips.forEach((v, i) => {
      if (i >= k && (i < p + 1 || i < k + ahead)) wake(v); // the current clip, then the next one; clips jumped past never load
      v.style.opacity = i === k ? 1 : i === k + 1 ? mix : 0;
      // Only the stronger clip plays; the other holds its frame while they blend. Two at once drops scrolling below 60 fps.
      if (live && i === (mix < 0.5 ? k : k + 1)) { if (v.paused && v.currentSrc && (!slow || v.readyState > 3 || v.currentTime)) v.play().catch(() => {}); } // slow connection or refused autoplay (e.g. Low Power Mode): the sharp still stays
      else if (!v.paused) v.pause();
      v.style.transform = moving() ? `scale(${(1 + PUSH_IN * clamp01((p - i + 0.7) / 1.4)).toFixed(4)})` : '';
    });

    // Chapter copy fades through the film.
    const mid = window.scrollY + window.innerHeight / 2;
    faders.forEach((el, i) => {
      if (!el) return;
      if (reduced.matches) { el.style.opacity = ''; el.style.transform = ''; return; }
      const d = (centers[i] - mid) / window.innerHeight;
      el.style.opacity = (i === 0 && d > 0 ? 1 : 1 - smooth(0.3, 0.58, Math.abs(d))).toFixed(3);
      el.style.transform = `translate3d(0,${(d * 36).toFixed(1)}px,0)`;
    });
  }
  const queue = () => { if (!queued) { queued = true; requestAnimationFrame(render); } };
  const remeasure = () => { measure(); queue(); };

  window.addEventListener('scroll', queue, { passive: true });
  window.addEventListener('resize', remeasure);
  // 4K only where the screen can show it, the connection can carry it and the device plays it smoothly. Same care for the half-size AV1 files.
  const plays = (codec, width, height, bitrate) => navigator.mediaCapabilities.decodingInfo({ type: 'file', video: { contentType: `video/mp4; codecs="${codec}"`, width, height, bitrate, framerate: 30 } });
  const start = async () => {
    const nav = performance.getEntriesByType('navigation')[0];
    const fast = net ? net.effectiveType === '4g' && net.downlink >= 8 : !!nav && nav.loadEventStart < 2500; // Safari and Firefox don't say, so judge by how quickly the page came
    big = !tall.matches && fast && innerWidth * devicePixelRatio > 1920;
    const size = tall.matches ? [1080, 1920] : big ? [3840, 2160] : [2560, 1440];
    try {
      const q = await plays('av01.0.12M.08', ...size, 6000000);
      av1 = q.supported && q.smooth && (q.powerEfficient || slow);
      if (big && !av1) big = (await plays('avc1.640033', ...size, 12000000)).smooth;
    } catch { big = false; /* older browser: H.264 */ }
    loaded = true;
    remeasure();
  };
  if (document.readyState === 'complete') start(); else window.addEventListener('load', start);

  if (document.fonts) document.fonts.ready.then(remeasure);
  document.addEventListener('visibilitychange', queue);
  reduced.addEventListener('change', queue);
  new IntersectionObserver((entries) => { onScreen = entries[0].isIntersecting; queue(); }).observe(section);
  clips.forEach((v) => ['canplay', 'canplaythrough'].forEach((e) => v.addEventListener(e, queue))); // start a clip as soon as it can play
  clips.forEach((v) => v.addEventListener('waiting', () => { if (v.currentTime > 0.5 && v.readyState < 3) big = false; })); // 4K stalled: the next clips come in 2K

  measure();
  render();
})();
