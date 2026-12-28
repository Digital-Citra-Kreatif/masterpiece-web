// Mesin 360°
import { slideCards } from './tab-cards.js';

const clamp = (v, a, b) => Math.min(b, Math.max(a, v));
const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
const sets = new Map();
const AHEAD = 14; // Gambar siap terdekat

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
  const loadOne = async () => {
    if (next >= order.length) return;
    const i = order[next++];
    try {
      const answer = await fetch(urls[i]);
      if (answer.ok) set.frames[i] = await answer.blob();
      set.listeners.forEach((fn) => fn());
    } catch { /* Gambar dilewati */ }
    loadOne();
  };
  for (let k = 0; k < 4; k++) loadOne();
  return set;
}

/** Gambar siap tampil */
function createPictures(onReady) {
  const ready = new Map(); // Blob ke bitmap
  const working = new Set();
  let version = 0;
  const decode = async (blob, fit) => {
    const now = version;
    working.add(blob);
    try {
      let picture = await createImageBitmap(blob);
      const scale = fit(picture.width, picture.height);
      if (scale < 1) {
        const full = picture;
        picture = await createImageBitmap(full, {
          resizeWidth: Math.max(1, Math.round(full.width * scale)),
          resizeHeight: Math.max(1, Math.round(full.height * scale)),
          resizeQuality: 'high',
        });
        full.close();
      }
      if (now === version) ready.set(blob, picture);
      else picture.close();
    } catch { /* Gambar rusak */ }
    working.delete(blob);
    onReady();
  };
  return {
    get: (blob) => ready.get(blob),
    /** Siapkan, buang sisanya */
    keep(blobs, fit) {
      const wanted = new Set(blobs);
      for (const [blob, picture] of ready) {
        if (wanted.has(blob)) continue;
        picture.close();
        ready.delete(blob);
      }
      for (const blob of wanted) {
        if (working.size >= 3) return;
        if (!ready.has(blob) && !working.has(blob)) decode(blob, fit);
      }
    },
    clear() {
      version++;
      ready.forEach((picture) => picture.close());
      ready.clear();
    },
  };
}

export function spin(root) {
  const tabs = JSON.parse(root.dataset.tabs || '[]');
  if (!tabs.length) return null;
  const canvas = root.querySelector('[data-spin-canvas]');
  const poster = root.querySelector('[data-spin-poster]');
  const text = root.querySelector('[data-spin-text]');
  const plans = root.querySelector('[data-spin-plans]');
  const buttons = [...root.querySelectorAll('[data-spin-tab]')];
  const steps = [...root.querySelectorAll('[data-spin-step]')];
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
  let offset = 0; // Drag dalam frame
  let glideId = 0; // Animasi antar tab
  let drawn = null; // Gambar di kanvas
  let queued = false;
  let inView = false;
  let W = 0;
  let H = 0;

  const tab = () => tabs[active];
  // Sudut dari atas
  let lift = 0; // 0 datar, naik bertingkat
  const high = () => tab().high || [];
  const tops = () => high().length; // Tingkat tertinggi
  const set = () => frameSet(tab().frames, request);
  const pictures = createPictures(() => request());
  const levelSet = (k) => (k > 0 ? frameSet(high()[k - 1], request) : set());

  // Ukur sekali saja
  const measure = () => {
    W = canvas.clientWidth;
    H = canvas.clientHeight;
    // Maks resolusi sumber
    const ratio = Math.min(devicePixelRatio || 1, 2, Math.max(1, (tab().width || W) / Math.max(W, 1)));
    const [w, h] = [Math.max(1, Math.round(W * ratio)), Math.max(1, Math.round(H * ratio))];
    if (canvas.width !== w || canvas.height !== h) {
      Object.assign(canvas, { width: w, height: h });
      pictures.clear();
    }
    drawn = null;
    request();
  };

  // Tab pemilik sudut
  const owner = (at) => {
    let k = tabs.length - 1;
    tabs.forEach((t, i) => { if (t.frame <= at) k = i; });
    return k;
  };

  const frameIndex = () => {
    const n = tab().frames.length;
    return ((Math.round(tab().frame + offset) % n) + n) % n;
  };

  // Penuh atau utuh
  const fit = (w, h) => (tab().frames.length > 1 ? Math.max : Math.min)(canvas.width / w, canvas.height / h);

  // Gambar terdekat dulu
  const around = (i) => {
    const total = tab().frames.length;
    const at = (k, j) => {
      const list = levelSet(k).frames;
      return list[Math.round((j * list.length) / total) % list.length];
    };
    const now = Math.round(lift);
    const reach = Math.min(AHEAD, Math.floor(total / 2));
    const list = [at(now, i)];
    for (let d = 1; d <= reach; d++) list.push(at(now, (i + d) % total), at(now, (i - d + total) % total));
    // Tingkat atas bawah
    for (const k of [now - 1, now + 1]) if (k >= 0 && k <= tops()) list.push(at(k, i));
    return list.filter(Boolean);
  };

  function draw() {
    queued = false;
    if (!inView) return;
    const i = frameIndex();
    updateSpot(i);
    const list = around(i);
    pictures.keep(list, fit);
    // Hanya render asli
    const blob = list.find((b) => pictures.get(b));
    if (!blob || blob === drawn) return;
    const pic = pictures.get(blob);
    drawn = blob;
    const scale = fit(pic.width, pic.height);
    const [w, h] = [pic.width * scale, pic.height * scale];
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    ctx.drawImage(pic, (canvas.width - w) / 2, (canvas.height - h) / 2, w, h);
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

  // Teks tab aktif
  const label = () => {
    slideCards(buttons, () => buttons.forEach((b, k) => b.setAttribute('aria-pressed', String(k === active))));
    if (text) {
      text.textContent = tab().text;
      text.hidden = !tab().text;
    }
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
    if (same(before, tab())) {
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
    show(k);
  }));

  // Geser ganti tab
  const follow = () => {
    if (!together) return 0;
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
  };
  still();

  // Pindah tinggi kamera
  const setLift = (value) => {
    lift = clamp(value, 0, tops());
    still();
    request();
  };
  // Muat sudut atas
  const preloadHigh = () => {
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
  const LEVEL_PX = { touch: 28, other: 16 }; // Geseran per ketinggian
  let aim = 0;
  let speed = 0; // Frame per milidetik
  let movedAt = 0;
  const chase = () => {
    const id = ++glideId;
    let before = performance.now();
    const step = (now) => {
      if (id !== glideId) return;
      const gap = aim - offset;
      const done = startX === null && Math.abs(gap) < 0.03;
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
    startX = e.clientX;
    startY = e.clientY;
    startLift = lift;
    axis = null;
    startOffset = offset;
    preloadHigh();
    canvas.setPointerCapture(e.pointerId);
  });
  canvas.addEventListener('pointermove', (e) => {
    if (startX === null) return;
    const dx = e.clientX - startX;
    const dy = e.clientY - startY;
    if (!axis && Math.hypot(dx, dy) > 8) {
      // Dome bebas diagonal
      axis = tops() > 1 ? 'xy' : tops() && Math.abs(dy) > Math.abs(dx) ? 'y' : 'x';
      if (axis === 'y') offset = Math.round(offset); // Tepat di frame
      else if (!reduced) {
        aim = offset;
        chase();
      }
    }
    // Geser vertikal naikkan kamera
    if (axis === 'y') return setLift(startLift + dy / Math.max(H * 0.5, 1));
    if (!axis) return;
    if (axis === 'xy') {
      const want = startLift + Math.trunc(dy / (LEVEL_PX[e.pointerType] ?? LEVEL_PX.other));
      setLift(want);
      startLift += lift - want; // Balik arah langsung terasa
    }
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
    if (startX !== null && axis !== 'x') setLift(Math.round(lift)); // Mendarat ke tingkat
    if (startX !== null && axis?.startsWith('x')) {
      // Meluncur lalu berhenti
      const fling = reduced || performance.now() - movedAt > 80 ? 0 : clamp(speed * 260, -14, 14);
      if (reduced) offset = Math.round(offset);
      else aim = Math.round(aim + fling);
      request();
    } else if (startX !== null && !axis && !Number.isInteger(offset) && !reduced) {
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
      setLift(Math.round(lift) + (e.key === 'ArrowUp' ? 1 : -1));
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

  new IntersectionObserver(([entry]) => {
    inView = entry.isIntersecting;
    if (inView) {
      request();
      setTimeout(preloadHigh, 2000); // Setelah sudut datar
    }
  }, { rootMargin: '200px 0px' }).observe(root);
  new ResizeObserver(measure).observe(canvas);
  set();

  return { show, get active() { return active; } };
}

for (const root of document.querySelectorAll('[data-spin]')) spin(root);
