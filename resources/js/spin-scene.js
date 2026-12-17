// Mesin 360°
import { createMorph } from './spin-morph.js';

const clamp = (v, a, b) => Math.min(b, Math.max(a, v));
const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
const sets = new Map();

// Muat kasar dulu
const loadOrder = (n) => {
  const order = [];
  for (let stride = 16; stride >= 1; stride /= 2) {
    for (let i = 0; i < n; i += stride) if (!order.includes(i)) order.push(i);
  }
  return order;
};

function frameSet(urls, onFrame) {
  const key = urls.join('|');
  if (sets.has(key)) {
    sets.get(key).listeners.add(onFrame);
    return sets.get(key);
  }
  const set = { frames: new Array(urls.length).fill(null), listeners: new Set([onFrame]) };
  sets.set(key, set);
  const order = loadOrder(urls.length);
  let next = 0;
  const loadOne = () => {
    if (next >= order.length) return;
    const i = order[next++];
    const img = new Image();
    // Decode luar thread
    img.onload = () => img.decode().catch(() => {}).then(() => {
      set.frames[i] = img;
      set.listeners.forEach((fn) => fn());
      loadOne();
    });
    img.onerror = loadOne;
    img.src = urls[i];
  };
  for (let k = 0; k < 4; k++) loadOne();
  return set;
}

// Kotak isi gambar
const boxes = new WeakMap();
const boxOf = (img) => {
  if (boxes.has(img)) return boxes.get(img);
  let box = { x: 0, y: 0, w: 1, h: 1 };
  try {
    const w = 320;
    const h = Math.max(1, Math.round((w * img.naturalHeight) / img.naturalWidth));
    const c = document.createElement('canvas');
    Object.assign(c, { width: w, height: h });
    const g = c.getContext('2d', { willReadFrequently: true });
    g.drawImage(img, 0, 0, w, h);
    const px = g.getImageData(0, 0, w, h).data;
    let [x0, y0, x1, y1] = [w, h, -1, -1];
    for (let y = 0; y < h; y++) {
      for (let x = 0; x < w; x++) {
        const k = (y * w + x) * 4;
        if (px[k + 3] > 10 && px[k] + px[k + 1] + px[k + 2] > 45) {
          x0 = Math.min(x0, x); y0 = Math.min(y0, y); x1 = Math.max(x1, x); y1 = Math.max(y1, y);
        }
      }
    }
    if (x1 > x0 && y1 > y0) box = { x: x0 / w, y: y0 / h, w: (x1 - x0 + 1) / w, h: (y1 - y0 + 1) / h };
  } catch { /* Gambar lintas domain */ }
  boxes.set(img, box);
  return box;
};

const nearest = (frames, i) => {
  const n = frames.length;
  for (let d = 0; d < n; d++) {
    const a = frames[(i + d) % n];
    if (a) return a;
    const b = frames[(i - d + n) % n];
    if (b) return b;
  }
  return null;
};

export function spin(root) {
  const tabs = JSON.parse(root.dataset.tabs || '[]');
  if (!tabs.length) return null;
  const mode = root.dataset.spin;
  const canvas = root.querySelector('[data-spin-canvas]');
  const poster = root.querySelector('[data-spin-poster]');
  const text = root.querySelector('[data-spin-text]');
  const name = root.querySelector('[data-spin-name]');
  const plans = root.querySelector('[data-spin-plans]');
  const buttons = [...root.querySelectorAll('[data-spin-tab]')];
  const steps = [...root.querySelectorAll('[data-spin-step]')];
  const tilts = [...root.querySelectorAll('[data-spin-tilt]')]; // Kamera atas
  const pin = root.querySelector('[data-spin-pin]'); // Isi tertahan gulir
  // Indikator dan detail
  const spot = root.querySelector('[data-spin-spot]');
  const zoomLayer = root.querySelector('[data-spin-zoom]');
  const detail = root.querySelector('[data-spin-detail]');
  const tabList = root.querySelector('[data-spin-tabs]');
  const keepTabs = detail?.hasAttribute('data-spin-keep'); // Tab tetap zoom
  const back = root.querySelector('[data-spin-back]');
  const ctx = canvas.getContext('2d');
  const same = (a, b) => a.frames.join('|') === b.frames.join('|');
  // Potongan jadi putaran
  const joined = tabs.length > 1
    && tabs.every((t, k) => t.frames.length > 1 && (k === tabs.length - 1 || t.frames[t.frames.length - 1] === tabs[k + 1].frames[0]));
  if (joined) {
    const ring = [...tabs[0].frames];
    const starts = [0];
    for (const t of tabs.slice(1)) {
      starts.push(ring.length - 1);
      ring.push(...t.frames.slice(1));
    }
    tabs.forEach((t, k) => Object.assign(t, { frames: ring, frame: starts[k] }));
  }
  // Putaran bersama
  const together = tabs.length > 1 && tabs[0].frames.length > 1 && tabs.every((t) => same(t, tabs[0]));
  let active = 0;
  let seg = 0; // Bagian gulir
  let offset = 0; // Drag dalam frame
  let glideId = 0; // Animasi antar tab
  let drawn = '';
  let queued = false;
  let inView = false;
  let top = 0;
  let range = 0;
  let W = 0;
  let H = 0;

  const tab = () => tabs[active];
  // Sudut dari atas
  let lift = 0; // 0 datar, naik bertingkat
  let liftId = 0;
  let highReady = false; // Tingkat atas dimuat
  let hurry = false; // Putaran cepat per frame
  const high = () => tab().high || [];
  const tops = () => high().length; // Tingkat tertinggi
  const set = () => frameSet(tab().frames, request);
  const levelSet = (k) => (k > 0 ? frameSet(high()[k - 1], request) : set());

  // Ukur sekali saja
  const measure = () => {
    W = canvas.clientWidth;
    H = canvas.clientHeight;
    // Maks resolusi sumber
    const ratio = Math.min(devicePixelRatio || 1, 2, Math.max(1, (tab().width || W) / Math.max(W, 1)));
    canvas.width = Math.max(1, Math.round(W * ratio));
    canvas.height = Math.max(1, Math.round(H * ratio));
    if (mode === 'scroll') {
      top = root.getBoundingClientRect().top + window.scrollY;
      range = Math.max(1, root.offsetHeight - (pin ? pin.offsetHeight : window.innerHeight));
    }
    drawn = '';
    request();
  };

  // Frame dari gulir
  const scrolled = () => {
    const count = tabs.length;
    const p = clamp((window.scrollY - top) / range, 0, 0.9999);
    const k = Math.min(count - 1, Math.floor(p * count));
    if (k !== seg) {
      seg = k;
      if (offset) glide(); // Kembali ke sudut
      if (!together) {
        active = k;
        label();
      }
    }
    const n = tabs[k].frames.length;
    // Rentang putaran tab
    const span = together ? (((((k + 1 < count ? tabs[k + 1].frame : n) - tabs[k].frame) % n) + n) % n || n) : n;
    return Math.floor(tabs[k].frame + (p * count - k) * span) % n;
  };

  // Tab pemilik sudut
  const owner = (at) => {
    let k = tabs.length - 1;
    tabs.forEach((t, i) => { if (t.frame <= at) k = i; });
    return k;
  };

  const frameIndex = () => {
    if (mode === 'scroll') {
      const base = scrolled() + Math.floor(offset); // Gulir ditambah geseran
      const n = tabs[seg].frames.length;
      const at = ((base % n) + n) % n;
      if (together && owner(at) !== active) {
        active = owner(at);
        label();
      }
      return at;
    }
    const n = tab().frames.length;
    return ((Math.floor(tab().frame + offset) % n) + n) % n;
  };

  // Posisi di antara frame
  const fraction = () => {
    if (mode === 'scroll' || tab().frames.length < 2 || hurry) return 0;
    const f = offset - Math.floor(offset);
    return f < 0.02 || f > 0.98 ? 0 : f;
  };

  // Gerak antar gambar
  const morph = reduced ? null : createMorph(() => request());
  /** Siapkan pasangan terdekat */
  const prepare = (i) => {
    if (!morph || morph.busy || mode === 'scroll') return;
    const total = tab().frames.length;
    if (total < 2) return;
    const pair = (a, b) => {
      if (!a || !b || a === b || morph.has(a, b)) return false;
      morph.prepare(a, b, boxOf(a), boxOf(b));
      return true;
    };
    const at = (k, j) => {
      const list = levelSet(k).frames;
      return list[Math.round((j * list.length) / total) % list.length];
    };
    const now = Math.round(lift);
    // Naik turun dulu
    if (inView && highReady) {
      for (const k of [now, now - 1, now + 1, now - 2]) if (k >= 0 && k < tops() && pair(at(k, i), at(k + 1, i))) return;
    }
    for (let d = 0; d <= total / 2; d++) {
      for (const j of [(i + d) % total, (i - d - 1 + total) % total]) if (pair(at(now, j), at(now, (j + 1) % total))) return;
    }
  };

  function draw() {
    queued = false;
    if (!inView) return;
    const i = frameIndex();
    updateSpot(i);
    const total = set().frames.length;
    // Sudut sama tiap tingkat
    const pick = (k, at) => {
      const list = levelSet(k).frames;
      const j = Math.round((at * list.length) / total) % list.length;
      return list[j] || nearest(list, j);
    };
    const level = Math.floor(lift);
    const img = pick(level, i) || pick(0, i);
    if (!img) return;
    // Pasangan tujuan gerak
    const rise = lift - level;
    const turn = rise > 0 ? 0 : fraction();
    const next = rise > 0 ? pick(level + 1, i) : turn > 0 ? pick(level, (i + 1) % total) : null;
    const t = next && next !== img ? rise || turn : 0;
    const key = `${t.toFixed(3)}:${img.src}:${next?.src}:${t > 0 && Boolean(morph?.has(img, next))}:${canvas.width}`;
    prepare(i);
    if (key === drawn) return;
    drawn = key;
    // Penuh atau utuh
    const fit = tab().frames.length > 1 ? Math.max : Math.min;
    // Posisi gambar penuh
    const place = (pic) => {
      const s = fit(canvas.width / pic.naturalWidth, canvas.height / pic.naturalHeight);
      const w = pic.naturalWidth * s;
      const h = pic.naturalHeight * s;
      const box = boxOf(pic);
      const [x, y] = [(canvas.width - w) / 2, (canvas.height - h) / 2];
      return { x: x + box.x * w, y: y + box.y * h, w: box.w * w, h: box.h * h, box };
    };
    const a = place(img);
    const b = t > 0 ? place(next) : a;
    const mix = (p, q) => p + (q - p) * t;
    const goal = { x: mix(a.x, b.x), y: mix(a.y, b.y), w: mix(a.w, b.w), h: mix(a.h, b.h) };
    // Bangunan bergerak, bukan memudar
    const between = t > 0 ? morph?.render(canvas.width, canvas.height, img, next, a.box, b.box, goal, t) : null;
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    if (between) ctx.drawImage(between, 0, 0);
    else {
      // Cadangan sebelum siap
      const pic = t < 0.5 ? img : next;
      const { box } = t < 0.5 ? a : b;
      const spot = rise > 0 ? goal : t < 0.5 ? a : b;
      const [w, h] = [spot.w / box.w, spot.h / box.h];
      ctx.drawImage(pic, spot.x - box.x * w, spot.y - box.y * h, w, h);
    }
    if (poster) poster.hidden = true;
  }

  function request() {
    if (queued) return;
    queued = true;
    requestAnimationFrame(draw);
  }

  // Putar jalur terpendek
  const glide = () => {
    const n = tab().frames.length;
    offset = ((offset % n) + n) % n;
    if (offset > n / 2) offset -= n;
    const from = offset;
    const id = ++glideId;
    if (reduced || Math.abs(from) < 0.5) {
      offset = 0;
      return;
    }
    const t0 = performance.now();
    const ms = clamp(Math.abs(from) * 20, 500, 1400);
    const step = (now) => {
      if (id !== glideId) return;
      const k = Math.min(1, (now - t0) / ms);
      const e = k < 0.5 ? 4 * k * k * k : 1 - Math.pow(-2 * k + 2, 3) / 2;
      offset = from * (1 - e);
      request();
      if (k < 1) requestAnimationFrame(step);
    };
    requestAnimationFrame(step);
  };

  // Gambar lama memudar
  let ghost = null;
  const crossfade = () => {
    if (reduced || !canvas.width || !canvas.animate) return;
    ghost ??= document.createElement('canvas');
    ghost.setAttribute('aria-hidden', 'true');
    ghost.width = canvas.width;
    ghost.height = canvas.height;
    ghost.getContext('2d').drawImage(canvas, 0, 0);
    ghost.style.cssText = `position:absolute;left:${canvas.offsetLeft}px;top:${canvas.offsetTop}px;width:${canvas.clientWidth}px;height:${canvas.clientHeight}px;pointer-events:none;`;
    canvas.after(ghost);
    const layer = ghost;
    layer.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 600, easing: 'ease' }).finished.then(() => layer.remove(), () => {});
  };

  // Kartu tab bergeser
  const parts = buttons.map((b) => b.closest('.tph__part')).filter(Boolean);
  let pressed = active;

  // Teks tab aktif
  const label = () => {
    const tops = pressed !== active && !reduced ? parts.map((part) => part.getBoundingClientRect().top) : null;
    pressed = active;
    buttons.forEach((b, k) => b.setAttribute('aria-pressed', String(k === active)));
    tops?.forEach((top, k) => {
      const shift = top - parts[k].getBoundingClientRect().top;
      if (shift) parts[k].animate([{ transform: `translateY(${shift}px)` }, { transform: 'none' }], { duration: 550, easing: 'cubic-bezier(0.16, 1, 0.3, 1)' });
    });
    if (text) {
      text.textContent = tab().text;
      text.hidden = !tab().text;
    }
    if (name) name.textContent = tab().name;
    // Denah ikut tab
    if (plans) {
      const own = plans.querySelector(`[data-spin-plan="${active}"]`);
      const rest = plans.querySelector('[data-spin-plan-rest]');
      plans.querySelectorAll('[data-spin-plan]').forEach((plan) => { plan.hidden = plan !== own; });
      if (rest) rest.hidden = Boolean(own);
      plans.hidden = !own && !rest;
    }
    canvas.setAttribute('aria-label', canvas.getAttribute('aria-label').replace(/, [^:]+:/, `, ${tab().name}:`));
    still();
  };

  // Indikator tab zoom
  const SPOT_FADE = 300; // Sama transisi CSS
  let spotAt = null; // Tab indikator
  let spotFading = 0;
  const atStart = (i) => {
    const n = tab().frames.length;
    const d = Math.abs(i - tab().frame) % n;
    return Math.min(d, n - d) <= 1;
  };
  const moveSpot = () => {
    spotAt = active;
    // Posisi dari CMS
    spot.parentElement.style.setProperty('--spot-x', `${tab().x ?? 50}%`);
    spot.parentElement.style.setProperty('--spot-y', `${tab().y ?? 50}%`);
    spot.querySelector('.spot__label').textContent = tab().name;
    spot.setAttribute('aria-label', `Lihat ${tab().name}`);
  };
  const updateSpot = (i) => {
    if (!spot) return;
    if (spotAt !== active) {
      if (spotFading) return;
      // Pudar dulu, pindah
      if (!spot.classList.contains('is-off')) {
        spot.classList.add('is-off');
        spotFading = setTimeout(() => { spotFading = 0; request(); }, reduced ? 0 : SPOT_FADE);
        return;
      }
      moveSpot();
    }
    spot.classList.toggle('is-off', !tab().zoom || !atStart(i));
  };
  if (spot) {
    spot.classList.add('is-off');
    spot.hidden = false;
  }

  const show = (index) => {
    if (index === active) return;
    const before = tab();
    const shown = frameIndex();
    active = index;
    offset = 0;
    lift = Math.min(Math.round(lift), tops());
    // Lanjut sudut sekarang
    if (mode === 'drag' && same(before, tab())) {
      offset = shown - tab().frame;
      glide();
    } else {
      glideId++;
      crossfade();
    }
    label();
    measure();
  };
  buttons.forEach((b, k) => b.addEventListener('click', () => {
    if (zoomed !== null && k !== active) closeZoom();
    if (mode !== 'scroll') return show(k);
    // Gulir ke tab
    if (offset) glide();
    window.scrollTo({ top: top + (k / tabs.length) * range + 2, behavior: reduced ? 'auto' : 'smooth' });
  }));

  // Geser ganti tab
  const follow = () => {
    if (!together || mode === 'scroll') return 0; // Gulir diatur frameIndex
    const n = tab().frames.length;
    const k = owner((((tab().frame + offset) % n) + n) % n);
    if (k === active) return 0;
    // Acuan ikut pindah
    const shift = tab().frame - tabs[k].frame;
    offset += shift;
    active = k;
    label();
    return shift;
  };

  // Gambar diam
  const still = () => {
    const fixed = tab().frames.length < 2;
    steps.forEach((b) => { b.hidden = fixed; });
    canvas.classList.toggle('is-still', fixed);
    canvas.style.touchAction = tops() > 1 ? 'none' : ''; // Dome butuh geser vertikal
    // Tombol kamera
    tilts.forEach((b) => { b.hidden = !high().length || (b.dataset.spinTilt === '1') === (lift >= tops() / 2); });
  };
  still();

  // Pindah tinggi kamera
  const setLift = (value) => {
    lift = clamp(value, 0, tops());
    still();
    request();
  };
  const tilt = (to) => {
    if (!tops()) return;
    const from = lift;
    const target = clamp(to, 0, tops());
    levelSet(target);
    const id = ++liftId;
    if (reduced || from === target) return setLift(target);
    const t0 = performance.now();
    const ms = (tops() > 1 ? 800 : 1400) * Math.abs(target - from);
    const step = (now) => {
      if (id !== liftId) return;
      const k = Math.min(1, (now - t0) / ms);
      const e = k < 0.5 ? 4 * k * k * k : 1 - Math.pow(-2 * k + 2, 3) / 2;
      setLift(from + (target - from) * e);
      if (k < 1) requestAnimationFrame(step);
    };
    requestAnimationFrame(step);
  };
  tilts.forEach((b) => b.addEventListener('click', () => {
    tilt(b.dataset.spinTilt === '1' ? tops() : 0);
    // Fokus ke pasangan
    tilts.find((other) => !other.hidden)?.focus({ preventScroll: true });
  }));
  // Muat sudut atas
  const preloadHigh = () => {
    highReady = true;
    high().forEach((_, k) => levelSet(k + 1));
    request();
  };

  // Drag dan tombol
  let startX = null;
  let startY = 0;
  let startLift = 0;
  let axis = null; // Kunci arah geser
  let startOffset = 0;
  const perPixel = () => tab().frames.length / Math.max(W, 1);
  // Putaran mengejar jari
  const CHASE_MS = 90;
  let aim = 0;
  let speed = 0; // Frame per milidetik
  let movedAt = 0;
  const chase = () => {
    const id = ++glideId;
    hurry = false;
    let before = performance.now();
    const step = (now) => {
      if (id !== glideId) return;
      const gap = aim - offset;
      const done = startX === null && Math.abs(gap) < 0.03;
      hurry = Math.abs(gap) > 4;
      offset = done ? aim : offset + gap * (1 - Math.exp(-(now - before) / CHASE_MS));
      before = now;
      const shift = follow();
      aim += shift;
      startOffset += shift;
      request();
      if (!done) requestAnimationFrame(step);
    };
    requestAnimationFrame(step);
  };
  canvas.addEventListener('pointerdown', (e) => {
    glideId++; // Geser menghentikan animasi
    hurry = false;
    startX = e.clientX;
    startY = e.clientY;
    startLift = lift;
    axis = null;
    liftId++;
    startOffset = offset;
    preloadHigh();
    canvas.setPointerCapture(e.pointerId);
  });
  canvas.addEventListener('pointermove', (e) => {
    if (startX === null) return;
    const dx = e.clientX - startX;
    const dy = e.clientY - startY;
    if (!axis && Math.hypot(dx, dy) > 8) {
      axis = high().length && Math.abs(dy) > Math.abs(dx) ? 'y' : 'x';
      if (axis === 'y') offset = Math.round(offset); // Tepat di frame
      else if (!reduced) {
        aim = offset;
        chase();
      }
    }
    // Geser vertikal naikkan kamera
    if (axis === 'y') return setLift(startLift + (dy * tops()) / Math.max(H * (tops() > 1 ? 0.7 : 0.5), 1));
    if (axis !== 'x') return;
    const to = startOffset - dx * perPixel();
    if (reduced) {
      offset = to;
      startOffset += follow();
      request();
      return;
    }
    const now = performance.now();
    speed = 0.6 * speed + (0.4 * (to - aim)) / Math.max(now - movedAt, 8);
    movedAt = now;
    aim = to;
  });
  const stop = () => {
    if (startX !== null && axis === 'y') tilt(Math.round(lift)); // Mendarat ke tingkat
    if (startX !== null && axis === 'x') {
      // Meluncur lalu berhenti
      const fling = reduced || performance.now() - movedAt > 80 ? 0 : clamp(speed * 260, -14, 14);
      if (reduced) offset = Math.round(offset);
      else aim = Math.round(aim + fling);
      request();
    } else if (startX !== null && !axis && fraction() && !reduced) {
      // Disentuh saat meluncur
      aim = Math.round(offset);
      chase();
    }
    startX = null;
    speed = 0;
  };
  canvas.addEventListener('pointerup', stop);
  canvas.addEventListener('pointercancel', stop);
  canvas.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowUp' || e.key === 'ArrowDown') {
      if (!high().length) return;
      e.preventDefault();
      tilt(Math.round(lift) + (e.key === 'ArrowUp' ? 1 : -1));
      return;
    }
    const step = { ArrowLeft: -1, ArrowRight: 1 }[e.key];
    if (!step) return;
    e.preventDefault();
    glideId++;
    offset = Math.round(offset) + step;
    follow();
    request();
  });
  for (const button of root.querySelectorAll('[data-spin-step]')) {
    let timer = null;
    const turn = () => { glideId++; offset += Number(button.dataset.spinStep); follow(); request(); };
    const release = () => { clearInterval(timer); timer = null; };
    button.addEventListener('pointerdown', () => { turn(); timer = setInterval(turn, 60); });
    for (const ev of ['pointerup', 'pointerleave', 'pointercancel']) button.addEventListener(ev, release);
    button.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); turn(); } });
  }

  // Zoom ala Masterplan
  const ZOOM_MS = 1300; // Sama transisi CSS
  const wait = (ms) => new Promise((resolve) => setTimeout(resolve, reduced ? 0 : ms));
  const zoomCache = new Map();
  const preloadZoom = (src) => {
    if (!src) return Promise.resolve(false);
    if (!zoomCache.has(src)) {
      const img = new Image();
      img.decoding = 'async';
      img.src = src;
      zoomCache.set(src, img.decode().then(() => true, () => false));
    }
    return zoomCache.get(src);
  };
  let zoomed = null; // Tab terbuka
  let zoomRun = 0;
  let zoomY = 0;

  async function openZoom() {
    if (zoomed !== null || !tab().zoom) return;
    const id = ++zoomRun;
    const part = tab();
    zoomed = active;
    zoomY = window.scrollY;
    glideId++;
    const ready = preloadZoom(part.zoom);
    root.classList.remove('is-returning', 'is-unzoom');
    root.classList.add('is-zoom');
    // Silang pudar akhir
    Promise.all([ready, wait(ZOOM_MS * 0.5)]).then(([ok]) => {
      if (!ok || id !== zoomRun) return;
      Object.assign(zoomLayer, { src: part.zoom, alt: part.name });
      zoomLayer.classList.add('is-on');
      root.classList.add('is-zoom-on');
    });
    // Detail jelang sampai
    await wait(ZOOM_MS * 0.75);
    if (id !== zoomRun) return;
    detail.querySelector('[data-spin-detail-title]').textContent = part.name;
    const text = detail.querySelector('[data-spin-detail-text]');
    text.textContent = part.text;
    text.hidden = !part.text;
    if (!keepTabs) tabList.hidden = true;
    detail.classList.remove('is-leaving');
    detail.hidden = false;
    if (back) back.hidden = false;
    detail.querySelector('[data-spin-detail-title]').focus({ preventScroll: true });
  }

  async function closeZoom() {
    if (zoomed === null) return;
    const id = ++zoomRun;
    zoomed = null;
    const focused = root.contains(document.activeElement);
    // Silang pudar balik
    const fade = root.classList.contains('is-zoom-on');
    root.classList.add('is-returning');
    if (fade) root.classList.replace('is-zoom', 'is-unzoom');
    // 360° tampil kembali
    detail.classList.add('is-leaving');
    zoomLayer.classList.remove('is-on');
    root.classList.remove('is-zoom-on');
    await wait(300);
    if (id !== zoomRun) return;
    detail.hidden = true;
    if (back) back.hidden = true;
    detail.classList.remove('is-leaving');
    tabList.hidden = false;
    if (focused) buttons[active]?.focus({ preventScroll: true });
    root.classList.remove('is-zoom');
    await wait(fade ? 300 : ZOOM_MS);
    if (id === zoomRun) root.classList.remove('is-returning', 'is-unzoom'); // Indikator setelah kembali
  }

  if (spot) {
    spot.addEventListener('click', openZoom);
    for (const ev of ['pointerover', 'focus']) spot.addEventListener(ev, () => preloadZoom(tab().zoom));
    back?.addEventListener('click', closeZoom);
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && zoomed !== null && !document.querySelector('dialog[open]')) closeZoom();
    });
    // Gulir menutup detail
    window.addEventListener('scroll', () => {
      if (zoomed !== null && Math.abs(window.scrollY - zoomY) > 120) closeZoom();
    }, { passive: true });
  }

  if (mode === 'scroll') {
    // Latar melebar naik
    const open = () => {
      const y = root.getBoundingClientRect().top;
      const span = Math.max(1, Math.min(y + window.scrollY, window.innerHeight * 0.5)); // Dari posisi awal
      root.style.setProperty('--spin-open', clamp(1 - y / span, 0, 1).toFixed(3));
    };
    open();
    window.addEventListener('scroll', () => { open(); request(); }, { passive: true });
    window.addEventListener('resize', open);
  }

  new IntersectionObserver(([entry]) => {
    inView = entry.isIntersecting;
    if (inView) {
      request();
      setTimeout(preloadHigh, 2000); // Setelah sudut datar
    }
  }, { rootMargin: '200px 0px' }).observe(root);
  const observer = new ResizeObserver(measure);
  observer.observe(canvas);
  if (mode === 'scroll') observer.observe(document.body);
  set();

  return { show, get active() { return active; } };
}

for (const root of document.querySelectorAll('[data-spin]')) spin(root);
