/* The closing scene: a desert at dusk. Once it is on screen, rain crosses from right to left,
   a river runs through and a dense forest grows behind the rain. It plays once, at its own slow pace (SECONDS).
   Everything is drawn on a canvas; there are no image files. Reduced motion: the grown forest, as a still. */
(() => {
  const section = document.querySelector('[data-grove]');
  if (!section) return;
  const canvas = section.querySelector('canvas');
  const c = canvas.getContext('2d');
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const SECONDS = 14; // how long the desert takes to become a forest
  const SPREAD = 1.35; // the change crosses the screen as a soft edge, not a hard line
  const TAU = Math.PI * 2;
  const clamp = (x) => Math.min(1, Math.max(0, x));
  const smooth = (a, b, x) => { const t = clamp((x - a) / (b - a)); return t * t * (3 - 2 * t); };
  const mix = (a, b, t) => a.map((v, i) => v + (b[i] - v) * t);
  const css = (v, a = 1) => `rgb(${v[0] | 0} ${v[1] | 0} ${v[2] | 0} / ${a})`;
  let seed = 7;
  const rnd = () => { seed = (seed * 16807) % 2147483647; return (seed - 1) / 2147483646; }; // same forest every time

  /* ---- Trees: five broad-leaf shapes, each painted once per distance, then only scaled ---- */
  const TONES = [ // trunk, shaded leaf, lit leaf: far, middle, near
    [[52, 66, 58], [50, 80, 66], [112, 130, 88]],
    [[38, 40, 28], [26, 56, 36], [104, 132, 58]],
    [[22, 20, 14], [10, 28, 18], [66, 96, 38]],
  ];
  const SPRITE = 260;
  function tree(shape, tone) {
    seed = 101 + shape * 977;
    const el = document.createElement('canvas');
    el.width = el.height = SPRITE;
    const t = el.getContext('2d');
    const tips = [];
    t.strokeStyle = css(tone[0]);
    t.lineCap = 'round';
    (function branch(x, y, angle, len, width, n) {
      const nx = x + Math.cos(angle) * len, ny = y + Math.sin(angle) * len;
      t.lineWidth = width;
      t.beginPath(); t.moveTo(x, y); t.quadraticCurveTo(x + (nx - x) * 0.4 + (rnd() - 0.5) * 6, y + (ny - y) * 0.6, nx, ny); t.stroke();
      if (n < 4) tips.push([nx, ny]);
      if (!n) return;
      const kids = rnd() > 0.45 ? 3 : 2;
      for (let i = 0; i < kids; i++) branch(nx, ny, angle + (i - (kids - 1) / 2) * (0.5 + rnd() * 0.3) + (rnd() - 0.5) * 0.25, len * (0.66 + rnd() * 0.16), width * 0.62, n - 1);
    })(SPRITE / 2, SPRITE, -Math.PI / 2 + (rnd() - 0.5) * 0.12, SPRITE * (0.19 + rnd() * 0.05), 8, 4);
    tips.sort((a, b) => b[1] - a[1]);
    for (let pass = 0; pass < 3; pass++) for (const [x, y] of tips) for (let i = 0; i < 9; i++) {
      const r = 5.5 - pass * 1.2, a = rnd() * TAU, d = rnd() * 19;
      const lx = x + Math.cos(a) * d + pass * 2.5, ly = y + Math.sin(a) * d * 0.75 - pass * 3.5; // light comes from the upper right
      t.fillStyle = css(mix(tone[1], tone[2], clamp(pass * 0.38 + (rnd() - 0.5) * 0.3 + (lx / SPRITE - 0.5) * 0.3)), 0.92);
      t.beginPath(); t.ellipse(lx, ly, r * (0.7 + rnd() * 0.6), r * 0.62, rnd() * 3, 0, TAU); t.fill();
    }
    return el;
  }
  let sprites;

  /* ---- Layout ---- */
  let w = 0, h = 0, horizon = 0, plants = [], blades = [], dry, lush, blend;
  const arrives = (x) => clamp((1 - x / w) / SPREAD); // when the change reaches x: the right edge first
  const riverX = (z) => w * (0.6 + 0.13 * Math.sin(z * 4.4 + 0.5) * (0.35 + z) - 0.1 * z); // z: 0 at the horizon, 1 at the front
  const riverW = (z) => Math.max(2, (0.012 + 0.2 * z * z) * Math.min(w, 1100));
  const ground = (z) => horizon + (h - horizon) * Math.pow(z, 1.35);
  function size() {
    const d = Math.min(devicePixelRatio || 1, w > 900 ? 1.5 : 2);
    w = canvas.clientWidth; h = canvas.clientHeight;
    canvas.width = w * d; canvas.height = h * d;
    c.setTransform(d, 0, 0, d, 0, 0);
    horizon = h * 0.56;
    seed = 4242;
    plants = [];
    const rows = [[0.02, 46, 0], [0.07, 34, 0], [0.15, 26, 0], [0.26, 20, 1], [0.4, 15, 1], [0.57, 11, 1], [0.8, 8, 2], [1.02, 6, 2]]; // depth, trees on a wide screen, tone
    const unit = Math.min(1, 0.55 + w / 2600);
    for (const [z, count, tone] of rows) {
      const n = Math.max(5, Math.round(count * Math.min(1, 0.35 + w / 1700)));
      for (let i = 0; i < n; i++) {
        const x = (i + 0.5 + (rnd() - 0.5) * 0.9) / n * w * 1.06 - w * 0.03;
        const tall = (56 + 400 * z) * unit * (0.78 + rnd() * 0.45);
        const gap = Math.abs(x - riverX(z)) - riverW(z) / 2;
        if (gap < tall * (tone === 2 ? 0.42 : 0.3)) continue; // keep the river open
        plants.push({ x, z, tall, tone, shape: Math.floor(rnd() * 5), flip: rnd() > 0.5 ? 1 : -1, born: arrives(x) + 0.05 + rnd() * 0.06, sway: rnd() * TAU });
      }
    }
    blades = Array.from({ length: Math.round(w / 5) }, () => ({ x: rnd() * w, y: h - rnd() * rnd() * h * 0.2, len: 8 + rnd() * 20, lean: (rnd() - 0.5) * 9, born: 0 }));
    for (const b of blades) b.born = arrives(b.x) + 0.04;
    dry = layer(d, 0); lush = layer(d, 1); blend = layer(d);
  }

  const ridge = (x, a, b, k) => Math.sin(x / w * a + k) * 0.6 + Math.sin(x / w * b + k * 2.3) * 0.4;
  function land(c, top, height, a, b, k, from, to) {
    const g = c.createLinearGradient(0, top - height, 0, top + height * 3);
    g.addColorStop(0, css(from)); g.addColorStop(1, css(to));
    c.fillStyle = g;
    c.beginPath(); c.moveTo(0, h);
    for (let x = 0; x <= w + 10; x += 10) c.lineTo(x, top + ridge(x, a, b, k) * height);
    c.lineTo(w, h); c.fill();
  }

  /* Sky, sun and ground, painted once dry and once green. */
  function layer(d, green) {
    const el = document.createElement('canvas');
    el.width = canvas.width; el.height = canvas.height;
    const c = el.getContext('2d');
    c.setTransform(d, 0, 0, d, 0, 0);
    if (green !== undefined) scenery(c, green);
    return el;
  }
  function scenery(c, green) {
    // sky
    const sky = c.createLinearGradient(0, 0, 0, horizon + 20);
    sky.addColorStop(0, '#12100C'); // the page above
    sky.addColorStop(0.35, css(mix([48, 36, 34], [20, 34, 34], green)));
    sky.addColorStop(0.75, css(mix([128, 78, 46], [70, 98, 84], green)));
    sky.addColorStop(1, css(mix([214, 150, 78], [196, 182, 122], green)));
    c.fillStyle = sky; c.fillRect(0, 0, w, h);
    // low sun
    const sx = w * 0.74, sy = horizon - h * 0.035, r = Math.max(w, h) * 0.4;
    const sun = c.createRadialGradient(sx, sy, 0, sx, sy, r);
    sun.addColorStop(0, 'rgb(255 236 190 / 0.95)'); sun.addColorStop(0.035, 'rgb(255 214 140 / 0.8)'); sun.addColorStop(0.16, 'rgb(250 180 96 / 0.28)'); sun.addColorStop(1, 'rgb(250 180 96 / 0)');
    c.fillStyle = sun; c.fillRect(0, 0, w, h);
    // hills, then the sand that turns to soil and grass
    land(c, horizon - h * 0.02, h * 0.035, 9, 17, 1.2, mix([150, 96, 62], [92, 116, 96], green), mix([120, 74, 46], [60, 88, 68], green));
    land(c, horizon + h * 0.015, h * 0.018, 7, 13, 4, mix([190, 128, 70], [84, 104, 62], green), mix([96, 60, 36], [26, 46, 28], green));
    land(c, horizon + h * 0.12, h * 0.03, 5, 8, 2.2, mix([164, 106, 58], [52, 78, 42], green), mix([70, 44, 28], [16, 32, 20], green));
    land(c, horizon + h * 0.27, h * 0.035, 4, 7, 5.4, mix([120, 76, 44], [30, 52, 30], green), mix([40, 27, 18], [10, 20, 13], green));
    // wind lines in the sand
    if (green < 0.9) {
      c.lineWidth = 1;
      for (let i = 0; i < 22; i++) {
        const z = 0.12 + i / 24, y = ground(z);
        c.strokeStyle = `rgb(240 196 130 / ${0.13 * (1 - green) * (1 - z * 0.5)})`;
        c.beginPath();
        for (let x = 0; x <= w + 20; x += 20) c.lineTo(x, y + Math.sin(x / (60 + z * 130) + i * 1.7) * (2 + z * 6));
        c.stroke();
      }
    }
  }

  function draw(g, s) {
    const green = smooth(0.25, 0.9, g);
    const edge = w * (1 - g * SPREAD); // the change runs leftwards; behind it the ground is green
    c.drawImage(dry, 0, 0, w, h);
    if (g > 0) {
      const b = blend.getContext('2d'), m = b.createLinearGradient(edge, 0, edge + w * (SPREAD - 1), 0);
      m.addColorStop(0, 'rgb(0 0 0 / 0)'); m.addColorStop(1, '#000');
      b.globalCompositeOperation = 'copy'; b.fillStyle = m; b.fillRect(0, 0, w, h);
      b.globalCompositeOperation = 'source-in'; b.drawImage(lush, 0, 0, w, h);
      c.drawImage(blend, 0, 0, w, h);
    }
    // the river runs from the hills to the front
    const reach = smooth(0.2, 0.8, g);
    if (reach > 0) {
      const steps = 46, L = [], R = [];
      for (let i = 0; i <= steps; i++) {
        const z = i / steps * reach, half = riverW(z) / 2 * smooth(0, 0.12, reach - z + 0.03), wob = Math.sin(z * 26) * z * 5;
        L.push([riverX(z) - half + wob, ground(z) + 3]); R.push([riverX(z) + half + wob, ground(z) + 3]);
      }
      const water = c.createLinearGradient(0, horizon, 0, h);
      water.addColorStop(0, css(mix([232, 190, 130], [120, 150, 132], green))); water.addColorStop(0.2, css(mix([196, 156, 108], [96, 136, 126], green))); water.addColorStop(0.6, css(mix([96, 110, 108], [54, 96, 98], green))); water.addColorStop(1, 'rgb(14 34 38)');
      c.fillStyle = water;
      c.beginPath(); L.forEach(([x, y]) => c.lineTo(x, y)); R.reverse().forEach(([x, y]) => c.lineTo(x, y)); c.closePath(); c.fill();
      c.save(); c.clip();
      for (let i = 0; i < 44; i++) { // moving light on the water
        const z = ((i * 0.618 + s * 0.02) % 1) * reach, ww = riverW(z);
        c.fillStyle = `rgb(255 244 214 / ${0.10 + 0.18 * Math.abs(Math.sin(s * 0.8 + i * 2.1))})`;
        c.fillRect(riverX(z) + ((i * 0.37) % 1 - 0.5) * ww, ground(z) + 3, ww * (0.1 + (i % 4) * 0.06), 1 + z * 1.6);
      }
      c.restore();
    }
    // trees, far to near, with a little mist between the rows
    let z = -1;
    for (const t of plants) {
      if (t.z !== z) {
        z = t.z;
        if (green > 0.2 && z > 0.1 && z < 0.6) {
          const y = ground(z) - h * 0.05, m = c.createLinearGradient(0, y - h * 0.05, 0, y + h * 0.05);
          m.addColorStop(0, 'rgb(200 208 170 / 0)'); m.addColorStop(0.5, `rgb(200 208 170 / ${0.09 * green})`); m.addColorStop(1, 'rgb(200 208 170 / 0)');
          c.fillStyle = m; c.fillRect(0, y - h * 0.05, w, h * 0.1);
        }
      }
      const grow = smooth(t.born, t.born + 0.14, g);
      if (grow <= 0) continue;
      const tall = t.tall * grow, wide = tall * (0.75 + 0.25 * grow);
      c.save();
      c.translate(t.x, ground(t.z) + 5 + t.z * 8);
      c.transform(t.flip, 0, Math.sin(s * 0.7 + t.sway) * 0.012, 1, 0, 0);
      c.drawImage(sprites[t.tone][t.shape], -wide / 2, -tall, wide, tall);
      c.restore();
    }
    // grass at the front
    c.lineWidth = 1.4;
    c.strokeStyle = css(mix([96, 110, 46], [42, 74, 32], green));
    c.beginPath();
    for (const b of blades) {
      const k = smooth(b.born, b.born + 0.14, g);
      if (k > 0) { c.moveTo(b.x, b.y); c.quadraticCurveTo(b.x, b.y - b.len * k * 0.6, b.x + b.lean * k + Math.sin(s + b.x) * 1.2, b.y - b.len * k); }
    }
    c.stroke();
    // the rain leads the change across
    const rain = smooth(0, 0.05, g) * (1 - smooth(0.74, 0.86, g));
    if (rain > 0) {
      const shower = edge + w * 0.05, reach = Math.max(160, w * 0.24);
      c.lineWidth = 1;
      for (const strength of [0.12, 0.22, 0.34]) { // three passes: light at the sides, heavy in the middle
        c.strokeStyle = `rgb(214 226 226 / ${strength * rain})`;
        c.beginPath();
        for (let i = 0; i < 90; i++) {
          const side = ((i * 0.7549 + strength * 7) % 1) * 2 - 1, x = shower + side * reach * (1.25 - strength * 2), y = ((i * 0.5698 % 1) * (h + 40) + s * (430 + i % 7 * 25)) % (h + 40) - 40;
          c.moveTo(x, y); c.lineTo(x - 4, y + 20);
        }
        c.stroke();
      }
    }
    // birds come back
    const birds = smooth(0.82, 0.96, g);
    if (birds > 0) {
      c.strokeStyle = `rgb(24 26 20 / ${0.75 * birds})`; c.lineWidth = 1.5;
      for (let i = 0; i < 7; i++) {
        const x = w + 30 - (w * (0.35 + i * 0.045) + s * 10 + (i % 3) * 22) % (w + 60), y = horizon - h * (0.17 + (i % 4) * 0.022) + Math.sin(s * 0.6 + i) * 5, f = Math.sin(s * 4 + i * 1.3) * 4, k = 6 + i % 3;
        c.beginPath(); c.moveTo(x - k, y - f); c.quadraticCurveTo(x - k / 2, y - 3, x, y); c.quadraticCurveTo(x + k / 2, y - 3, x + k, y - f); c.stroke();
      }
    }
    // shade for the words above and the footer below
    const veil = c.createLinearGradient(0, 0, 0, h);
    veil.addColorStop(0, 'rgb(18 16 12 / 1)'); veil.addColorStop(0.1, 'rgb(18 16 12 / 0.7)'); veil.addColorStop(0.42, 'rgb(18 16 12 / 0.5)'); veil.addColorStop(0.56, 'rgb(18 16 12 / 0)'); veil.addColorStop(0.8, 'rgb(12 10 7 / 0)'); veil.addColorStop(1, 'rgb(12 10 7 / 0.9)');
    c.fillStyle = veil; c.fillRect(0, 0, w, h);
  }

  /* ---- Growth plays by itself, once the scene is properly on screen ---- */
  let g = 0, last = 0, near = false, running = false;
  function frame(now) {
    running = false;
    if (!near) return;
    if (reduced.matches) { g = 1; draw(1, 0); return; }
    const box = section.getBoundingClientRect();
    if (box.top < innerHeight * 0.45 && box.bottom > innerHeight * 0.4) g = Math.min(1, g + Math.min(100, now - last) / 1000 / SECONDS);
    last = now;
    draw(g, now / 1000);
    if (!document.hidden) { running = true; requestAnimationFrame(frame); }
  }
  const wake = () => { if (!running) { running = true; requestAnimationFrame(frame); } };
  new IntersectionObserver(([e]) => {
    near = e.isIntersecting;
    if (near && !sprites) sprites = TONES.map((tone) => [0, 1, 2, 3, 4].map((i) => tree(i, tone)));
    if (near && !w) size();
    if (near) wake();
  }, { rootMargin: '30% 0px' }).observe(section);
  addEventListener('resize', () => { if (w && canvas.clientWidth !== w) { size(); wake(); } });
  document.addEventListener('visibilitychange', wake);
  reduced.addEventListener('change', wake);
})();
