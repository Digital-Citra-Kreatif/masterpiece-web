// Scene scroll

const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
// Lebar gambar di layar
const coverOf = (m) => Math.max(window.innerWidth, (window.innerHeight * m.width) / m.height) * Math.min(devicePixelRatio || 1, 2);
const clamp = (v, a, b) => Math.min(b, Math.max(a, v));
const ramp = (v, a, b) => clamp((v - a) / (b - a), 0, 1);
// Ramp halus
const smooth = (v, a, b) => {
  const t = ramp(v, a, b);
  return t * t * (3 - 2 * t);
};

import { framesDone, lightDone } from './load-order.js';
import { createView } from './orbit-view.js';
import { release, resume } from './video-hold.js';

// HD saat berhenti
const REST_MS = 120; // Jeda sebelum unduh
const KEEP = 6; // HD tersimpan
const FADE_MS = 220; // Pudar ke HD
const MOVE_MS = 1500; // Batas geser sebentar
const RANK = { lg: 0, xl: 1, hd: 2 };

function sharpFrames(m, srcOf, sizes, changed, idle, allowed) {
  const N = m.count;
  const bitmaps = new Map();
  const ranks = new Map(); // Ukuran tersimpan
  let queue = [];
  let job = null; // Unduhan berjalan
  let timer = 0;
  let drop = 0;
  let moving = false;

  const stop = () => {
    if (!job) return;
    job.stop.abort();
    job = null;
  };

  const next = () => {
    if (job || !allowed()) return;
    const item = queue.shift();
    if (!item) return;
    const { i, size } = item;
    if (bitmaps.has(i) && ranks.get(i) >= RANK[size]) return next();
    const mine = { i, stop: new AbortController() };
    job = mine;
    fetch(srcOf(size, i), { signal: mine.stop.signal, priority: 'high' })
      .then((r) => (r.ok ? r.blob() : Promise.reject(new Error(r.status))))
      .then((b) => createImageBitmap(b))
      .then((bitmap) => {
        bitmaps.delete(i);
        bitmaps.set(i, bitmap);
        ranks.set(i, RANK[size]);
        if (bitmaps.size > KEEP) {
          const [old] = bitmaps.keys();
          bitmaps.get(old).close();
          bitmaps.delete(old);
          ranks.delete(old);
        }
        changed(i);
      })
      .catch(() => {})
      .finally(() => {
        if (job !== mine) return;
        job = null;
        next();
        idle();
      });
  };

  return {
    get busy() { return Boolean(job) && !moving; },
    at: (i) => bitmaps.get(i),
    /** Berhenti di frame */
    rest(i) {
      clearTimeout(timer);
      clearTimeout(drop);
      moving = false;
      const kept = bitmaps.get(i);
      if (kept) {
        // Segarkan urutan
        bitmaps.delete(i);
        bitmaps.set(i, kept);
      }
      timer = setTimeout(() => {
        const steps = sizes();
        const full = steps[steps.length - 1];
        queue = steps.map((size) => ({ i, size }));
        if (settled) queue.push({ i: (i + 1) % N, size: full }, { i: (i - 1 + N) % N, size: full });
        if (job && !queue.some((item) => item.i === job.i)) stop();
        next();
        idle();
      }, REST_MS);
    },
    /** Bergerak lagi */
    move() {
      clearTimeout(timer);
      queue = [];
      if (!job || settled || moving) return;
      // Jalur untuk gambar gerak
      moving = true;
      idle();
      // Geser sebentar, unduhan lanjut
      drop = setTimeout(() => {
        stop();
        idle();
      }, MOVE_MS);
    },
    resume: next,
  };
}

// Ukuran saat diam
const restSize = (m) => {
  if (m.sizes?.hd && window.innerWidth > 760 && coverOf(m) > 1920) return 'hd';
  return m.sizes?.xl && coverOf(m) > 1400 ? 'xl' : 'lg';
};

// Koneksi lambat bertahap
const restSteps = (m) => {
  const size = restSize(m);
  return size === 'hd' && !settled && lanes <= LANES[0] ? ['xl', 'hd'] : [size];
};

// Gambar statis sekitar layar
const HOLD_MS = 8000; // Batas menunggu
let heldFrom = 0;
let holdTimer = 0;
const staticBusy = () => {
  const h = window.innerHeight;
  for (const img of document.images) {
    if (img.complete || !(img.currentSrc || img.src)) continue;
    const box = img.getBoundingClientRect();
    if (box.width && box.bottom > -h / 2 && box.top < h * 1.5) return true;
  }
  return false;
};

// Set frame
const sets = new Map();
const LANES = [2, 8]; // Batas unduhan bersamaan
let lanes = 4;
const OPEN = 4; // Decode bersamaan
const LEVELS = [16, 8, 4, 2, 1]; // Kasar ke rapat
const level = (i) => LEVELS.find((step) => i % step === 0);
let active = 0;
let settled = false;
let opened = false; // Kerangka pembuka lengkap

/** Unduhan berikutnya */
function nextJob() {
  const all = [...sets.values()].filter((set) => set.m);
  const order = [...all.filter((set) => set.onScreen), ...all.filter((set) => !set.onScreen)];
  // Kasar semua orbit dulu
  for (const least of [16, 8, 4, 1]) {
    for (const set of order) {
      const job = set.nextFrame(least);
      if (job) return job;
    }
  }
  return null;
}

function pump() {
  // Gambar statis dulu
  const waits = ![...sets.values()].some((set) => set.onScreen) && staticBusy();
  if (!waits) heldFrom = 0;
  else {
    heldFrom ||= performance.now();
    if (performance.now() - heldFrom < HOLD_MS) {
      clearTimeout(holdTimer);
      holdTimer = setTimeout(pump, 300);
      return;
    }
  }
  const urgent = [...sets.values()].some((set) => set.sharp?.busy);
  // HD diam dulu
  while (active < (urgent ? 0 : lanes)) {
    const job = nextJob();
    if (!job) break;
    active++;
    const from = performance.now();
    job().finally(() => {
      // Koneksi lambat, antrean pendek
      const took = performance.now() - from;
      if (took > 1000) lanes = Math.max(LANES[0], lanes - 1);
      else if (took < 400) lanes = Math.min(LANES[1], lanes + 1);
      active--;
      pump();
    });
  }
  if (!opened && sets.size && [...sets.values()].every((set) => set.failed || (set.m && set.openLeft === 0))) {
    opened = true;
    framesDone();
  }
  if (!settled && sets.size && [...sets.values()].every((set) => set.failed || (set.m && set.left === 0))) {
    settled = true;
    lightDone();
  }
}

function frameSet(base, start = 0) {
  if (sets.has(base)) return sets.get(base);
  const reach = window.innerWidth <= 760 ? 8 : 12; // Frame terbuka di sekitar
  const listeners = new Set();
  const openLevel = sets.size ? 16 : 8; // Orbit pertama lebih rapat
  // Hanya gambar 1280
  const frames = [];
  const blobs = [];
  const opening = new Set();
  const set = {
    listeners,
    onScreen: false,
    frameLeft: Infinity, // Kerangka tersisa
    left: Infinity,
    frame: (i) => frames[i] || null,
    // Frame termuat terdekat
    nearestIndex(i) {
      const N = set.m.count;
      for (let d = 0; d < N; d++) {
        if (frames[(i + d) % N]) return (i + d) % N;
        if (frames[(i - d + N) % N]) return (i - d + N) % N;
      }
      return -1;
    },
  };
  sets.set(base, set);
  set.ready = fetch(`${base}manifest.json`)
    .then((r) => r.json())
    .then((m) => {
      const N = m.count;
      set.m = m;
      const srcOf = (size, i) => base + m.pattern.replace('{size}', size).replace('{n}', String(i).padStart(3, '0'));
      const changed = (i) => listeners.forEach((fn) => fn(i));
      // Tajam saat berhenti
      set.sharp = sharpFrames(m, srcOf, () => restSteps(m), changed, pump, () => set.frameLeft === 0);
      let center = ((Math.round(start) % N) + N) % N;
      const distance = (i) => Math.min(Math.abs(i - center), N - Math.abs(i - center));
      const near = (i) => distance(i) <= reach;
      // Terbuka lebih dekat
      const closer = (i) => {
        const held = set.nearestIndex(center);
        return held >= 0 && distance(held) <= distance(i);
      };

      // Buka gambar di latar
      const decode = () => {
        while (opening.size < OPEN) {
          let i = -1;
          for (let k = 0; k < N; k++) {
            if (!blobs[k] || frames[k] || opening.has(k)) continue;
            if (i < 0 || distance(k) < distance(i)) i = k;
          }
          if (i < 0 || (!near(i) && (opening.size || closer(i)))) break;
          opening.add(i);
          createImageBitmap(blobs[i])
            .then((bitmap) => {
              if (!near(i) && closer(i)) return bitmap.close();
              frames[i] = bitmap;
              changed();
            })
            .catch(() => { blobs[i] = null; })
            .finally(() => {
              opening.delete(i);
              decode();
            });
        }
      };
      set.focus = (i) => {
        if (i === center) return;
        center = i;
        const held = set.nearestIndex(center);
        frames.forEach((bitmap, k) => {
          if (!bitmap || near(k) || k === held) return;
          frames[k] = null;
          bitmap.close();
        });
        decode();
      };

      const waiting = new Set(Array.from({ length: N }, (_, i) => i));
      const load = (i, priority) => fetch(srcOf('lg', i), { priority })
        .then((r) => (r.ok ? r.blob() : null))
        .then((blob) => {
          blobs[i] = blob;
          decode();
        })
        .catch(() => {});
      set.frameLeft = Math.ceil(N / LEVELS[0]);
      set.openLeft = Math.ceil(N / openLevel);
      set.left = N;
      let opener = true; // Frame awal dulu
      // Tingkat kasar dulu
      set.nextFrame = (least) => {
        let i = -1;
        if (opener) i = center;
        else {
          for (const k of waiting) {
            if (level(k) < least) continue;
            if (i < 0 || level(k) > level(i) || (level(k) === level(i) && distance(k) < distance(i))) i = k;
          }
        }
        if (i < 0) return null;
        opener = false;
        waiting.delete(i);
        return () => load(i, least > 1 ? 'high' : set.onScreen ? 'auto' : 'low').finally(() => {
          set.left--;
          if (i % openLevel === 0) set.openLeft--;
          if (i % LEVELS[0]) return;
          set.frameLeft--;
          if (set.frameLeft === 0) set.sharp.resume();
        });
      };

      // Frame detail opsional
      set.detail = new Map();
      set.loadDetail = () => {
        if (set.detailRequested || !m.detail) return;
        set.detailRequested = true;
        for (const f of m.detail.frames) {
          const img = new Image();
          img.decoding = 'async';
          img.onload = () => img.decode().catch(() => {}).then(() => {
            set.detail.set(f, img);
            changed();
          });
          img.src = base + m.detail.pattern.replace('{n}', String(f).padStart(3, '0'));
        }
      };
      pump();
      return set;
    })
    .catch((error) => {
      set.failed = true;
      pump();
      throw error;
    });
  return set;
}

// Set milik scene
const sceneSet = (el) => frameSet(el.dataset.base, Number(el.dataset.start) || 0);

// Titik ditempatkan
function placePoints(m, spots) {
  for (const s of Object.values(spots)) {
    if (!s.point || m.hotspots[s.track]) continue;
    const p = [(s.point[0] / 100) * m.width, (s.point[1] / 100) * m.height];
    m.hotspots[s.track] = new Array(m.count).fill(p);
  }
}

// Gambar diam
const STILL_FRAMES = 120;

function stillSet(src) {
  const set = {
    listeners: new Set(),
    ready: new Promise((resolve) => {
      const img = new Image();
      img.decoding = 'async';
      img.onload = () => {
        set.m = { count: STILL_FRAMES, width: img.naturalWidth, height: img.naturalHeight, step: 1, hotspots: {} };
        set.still = img;
        resolve(set);
      };
      img.src = src;
    }),
    frame: () => set.still,
    nearestIndex: (i) => i,
  };
  return set;
}

// Satu scene
// Waktu kejar orbit
const SMOOTH_MS = 180;

async function init(root) {
  const stage = root.querySelector('.scene__stage');
  const fadeOnly = root.dataset.transition === 'fade'; // Tanpa gerak kamera
  const introEnd = root.querySelector('[data-intro-end]');
  const video = root.querySelector('.scene__video');
  const canvas = root.querySelector('.scene__canvas');
  const ctx = canvas.getContext('2d');
  const markers = [...root.querySelectorAll('.spot')];
  const spots = JSON.parse(root.dataset.spots);
  const hasIntro = Boolean(introEnd);
  const hasVideo = Boolean(video);

  const keys = Object.keys(spots);
  const place = {
    panel: root.querySelector('.scene__loc'),
    title: root.querySelector('.scene__loc-title'),
    text: root.querySelector('.scene__loc-text'),
  };

  let ready = false; // Frame siap
  root.addEventListener('click', (e) => {
    if (!ready) return;
    const spot = e.target.closest('[data-spot], [data-spot-open]');
    if (spot) return openPlace(spot.dataset.spot || spot.dataset.spotOpen);
    if (e.target.closest('.scene__back')) return closePlace();
    const step = e.target.closest('[data-loc-step]');
    if (step) stepPlace(Number(step.dataset.locStep));
  });

  // Sorot penanda
  for (const row of root.querySelectorAll('[data-spot-open]')) {
    const marker = root.querySelector(`[data-spot="${row.dataset.spotOpen}"]`);
    if (!marker) continue;
    const mark = (on) => () => marker.classList.toggle('is-active', on);
    row.addEventListener('pointerenter', mark(true));
    row.addEventListener('pointerleave', mark(false));
    row.addEventListener('focus', mark(true));
    row.addEventListener('blur', mark(false));
  }

  // Waktu frame tampil
  let shownTime = null;
  if (hasVideo) {
    video.src = video.dataset.src;
    if ('requestVideoFrameCallback' in video) {
      const onFrame = (_now, meta) => {
        shownTime = meta.mediaTime;
        video.requestVideoFrameCallback(onFrame);
      };
      video.requestVideoFrameCallback(onFrame);
    }
  }

  const set = await (root.dataset.still ? stillSet(root.dataset.still) : sceneSet(root)).ready;
  const { m } = set;
  const N = m.count;
  const view = set.still ? null : createView();
  // Jalur titik
  if (root.dataset.tracks) Object.assign(m.hotspots, JSON.parse(root.dataset.tracks));
  if (!set.still) placePoints(m, spots);

  const stillPoints = {};
  if (set.still) {
    for (const spot of Object.values(spots)) {
      if (spot.point) stillPoints[spot.track] = [(spot.point[0] / 100) * m.width, (spot.point[1] / 100) * m.height];
    }
  }

  // Konversi waktu video
  const perSecond = hasVideo ? (m.video.fps * m.video.step) / m.step : 0;
  // Tanpa pembulatan
  const videoToFrame = (t) => (Math.floor(t * m.video.fps + 0.01) * (m.video.step / m.step)) % N;
  const frameToVideo = (f) => (((f % N) + N) % N) / perSecond;

  // Status scene
  let mode = hasVideo ? 'video' : 'scrub';
  let offset = Number(root.dataset.start) || 0; // Frame awal
  let current = offset; // Posisi dihaluskan
  let drawn = NaN; // Posisi di canvas
  let shownF = 0; // Posisi tampil
  let shownIndex = 0; // Frame terdekat
  let lastTarget = NaN; // Target sebelumnya
  let lastTick = 0; // Waktu tick
  let override = null; // Frame dari hotspot
  let painted = 0; // Frame di canvas
  let filled = false; // Canvas sudah terisi
  let resting = false; // Orbit berhenti
  let restingAt = -1; // Frame berhenti
  let sharpIndex = -1; // Frame HD tampil
  let sharpFrom = 0; // Mulai pudar HD
  let ticking = false;

  // Tata letak
  let W = 0, H = 0, dpr = 1, scale = 1, ox = 0, oy = 0;
  let avoid = []; // Area teks
  const area = root.querySelector('.scene__area');
  let glass = null; // Kotak buram saat bergerak
  const measureAvoid = () => {
    avoid = [...area.children].map((el) => ({
      x: area.offsetLeft + el.offsetLeft,
      y: area.offsetTop + el.offsetTop,
      w: el.offsetWidth,
      h: el.offsetHeight,
    }));
  };
  const covered = (x, y) => avoid.some((r) => x > r.x - 28 && x < r.x + r.w + 28 && y > r.y - 28 && y < r.y + r.h + 28);
  const resize = () => {
    W = stage.clientWidth;
    H = stage.clientHeight;
    dpr = Math.min(devicePixelRatio || 1, 2);
    canvas.width = Math.round(W * dpr);
    canvas.height = Math.round(H * dpr);
    // Cover-fit frame
    scale = Math.max(W / m.width, H / m.height);
    ox = (W - m.width * scale) / 2;
    oy = (H - m.height * scale) / 2;
    measureAvoid();
    if (view && root.closest('.is-project')) {
      const [dw, dh] = [m.width * scale, m.height * scale];
      glass = [(area.offsetLeft - ox) / dw, (area.offsetTop - oy) / dh, (area.offsetLeft + area.offsetWidth - ox) / dw, (area.offsetTop + area.offsetHeight - oy) / dh];
    }
    drawn = NaN;
    if (placeKey && !fadeOnly) applyCam(spotCam(placeKey));
    requestTick();
  };

  // Jarak scroll
  const scrolled = () => -root.getBoundingClientRect().top;
  const introLength = () => (hasIntro ? introEnd.offsetTop : 0);
  // Panel mode zoom
  const zoomEnd = root.querySelector('[data-zoom-end]');
  const panelFrom = () => (root.dataset.panel === 'zoom' && zoomEnd ? zoomEnd.offsetTop : introLength());
  const progress = () => {
    const intro = introLength();
    const range = root.offsetHeight - stage.clientHeight - intro;
    return range > 0 ? clamp((scrolled() - intro) / range, 0, 1) : 0;
  };
  // Terlihat tanpa ukur
  let inView = false;
  new IntersectionObserver(([entry]) => {
    inView = entry.isIntersecting;
    set.onScreen = inView;
    if (inView) requestTick();
  }, { rootMargin: '50px 0px' }).observe(root);
  const onScreen = () => inView;

  // Tampilkan posisi frame
  function showFrame(f) {
    const fw = ((f % N) + N) % N;
    shownF = fw;
    shownIndex = Math.round(fw) % N;
    // Kapan redraw
    const key = set.still ? fw : shownIndex;
    if (!(Math.abs(key - drawn) < 0.002) && draw(fw)) {
      drawn = key;
      // Pembuka tanpa video
      if (!(hasIntro && !hasVideo)) root.classList.add('is-scrub');
    }
    return fw;
  }

  // Tampil langsung dari GPU
  let live = false;
  if (view) {
    view.canvas.className = 'scene__media scene__canvas scene__live';
    view.canvas.setAttribute('aria-hidden', 'true');
    canvas.after(view.canvas);
  }
  const showLive = (on) => {
    if (on === live) return;
    live = on;
    root.classList.toggle('is-live', on);
  };

  // Gambar lewat kamera
  function draw(fw) {
    const t = fw - Math.floor(fw);
    const near = Math.round(fw) % N;
    const whole = t < 0.01 || t > 0.99;
    set.focus?.(near);
    const detail = cam && whole && !gliding && set.detail?.get(near);
    const sharp = detail || (resting && !gliding && set.sharp?.at(near));
    if (!sharp) sharpIndex = -1;
    else if (sharpIndex !== near) {
      sharpIndex = near;
      sharpFrom = performance.now();
    }
    const index = sharp || set.frame(near) ? near : set.nearestIndex(near);
    const soft = set.frame(index);
    const fade = sharp && soft && !reduced ? clamp((performance.now() - sharpFrom) / FADE_MS, 0, 1) : 1;
    const img = sharp && fade === 1 ? sharp : soft || sharp;
    if (!img) return false;
    painted = index;
    filled = true;
    // Resolusi asli gambar
    const width = Math.min(m.width, Math.round(m.width * scale * dpr));
    showLive(Boolean(view && soft && !sharp && !cam && !resting && !gliding && view.show(soft, width, Math.round((width * m.height) / m.width), glass)));
    if (live) return true;
    const k = cam ? W / cam[2] : 1;
    const tx = cam ? W / 2 - cam[0] * k : 0;
    const ty = cam ? H / 2 - cam[1] * k : 0;
    ctx.setTransform(dpr * k, 0, 0, dpr * k, dpr * tx, dpr * ty);
    ctx.imageSmoothingEnabled = true;
    ctx.imageSmoothingQuality = 'high';
    const dw = m.width * scale;
    const dh = m.height * scale;
    if (set.still) {
      // Gambar diam tanpa gerak
      ctx.drawImage(set.still, ox, oy, dw, dh);
      return true;
    }
    ctx.drawImage(img, ox, oy, dw, dh);
    // Pudar ke HD
    if (sharp && fade < 1) {
      ctx.globalAlpha = fade;
      ctx.drawImage(sharp, ox, oy, dw, dh);
      ctx.globalAlpha = 1;
      requestAnimationFrame(() => {
        if (sharpIndex !== near || gliding) return;
        drawn = NaN;
        requestTick();
      });
    }
    // Campur frame berikut
    const base = Math.floor(fw) % N;
    const next = set.frame((base + 1) % N);
    if (gliding && !whole && index === near && set.frame(base) && next) {
      if (near !== base) ctx.drawImage(set.frame(base), ox, oy, dw, dh);
      ctx.globalAlpha = t;
      ctx.drawImage(next, ox, oy, dw, dh);
      ctx.globalAlpha = 1;
    }
    return true;
  }

  // Titik terlacak
  const trackAt = (track, fw) => {
    if (set.still) {
      return stillPoints[track] ?? null;
    }
    const pts = m.hotspots[track];
    if (!pts) return null;
    const base = Math.floor(fw) % N;
    const t = fw - Math.floor(fw);
    const p0 = pts[base];
    const p1 = pts[(base + 1) % N];
    if (p0 && p1) return [p0[0] + (p1[0] - p0[0]) * t, p0[1] + (p1[1] - p0[1]) * t];
    return t < 0.5 ? p0 : p1;
  };

  function placeMarkers(fw, visible) {
    for (const el of markers) {
      // Ikut frame tergambar
      const p = visible && trackAt(spots[el.dataset.spot].track, set.still ? fw : painted);
      const x = p && ox + p[0] * scale;
      const y = p && oy + p[1] * scale;
      const show = p && x > 24 && y > 80 && x < W - 24 && y < H - 24 && !covered(x, y);
      el.hidden = !show;
      if (!show) continue;
      // Label di kiri
      const flip = x + Number((el.dataset.w ||= el.offsetWidth)) > W - 16;
      el.classList.toggle('spot--flip', flip);
      const left = flip ? x - el.offsetWidth : x;
      el.style.transform = `translate3d(${left.toFixed(1)}px, ${y.toFixed(1)}px, 0)`;
    }
  }

  // Menuju lokasi
  const ZOOM = 2.2; // Jarak zoom
  let placeKey = null; // Hotspot terbuka
  let placeY = 0; // Scroll saat dibuka
  let cam = null; // Kamera aktif
  let gliding = false; // Sedang terbang
  let run = 0; // ID gerakan
  let flyTimer = 0;

  const flying = () => {
    root.classList.add('is-flying');
    clearTimeout(flyTimer);
    flyTimer = setTimeout(() => root.classList.remove('is-flying'), 3000);
  };

  const wrap = (i) => ((i % N) + N) % N;
  const shortest = (a, b) => {
    const d = wrap(b - a);
    return d > N / 2 ? d - N : d;
  };
  const overview = () => [W / 2, H / 2, W];
  const clampCam = ([x, y, w]) => {
    const h = (w * H) / W;
    return [clamp(x, w / 2, W - w / 2), clamp(y, h / 2, H - h / 2), w];
  };
  // Posisi hotspot
  const posAt = (key, fw) => {
    const p = trackAt(spots[key].track, fw);
    return p ? [ox + p[0] * scale, oy + p[1] * scale] : null;
  };
  const spotCam = (key) => {
    const p = posAt(key, shownF) || [W / 2, H / 2];
    return clampCam([p[0], p[1], W / ZOOM]);
  };

  // Atur kamera
  const applyCam = (c) => {
    cam = c;
    if (draw(shownF)) drawn = shownF;
  };

  const ease = (k) => (k < 0.5 ? 4 * k * k * k : 1 - Math.pow(-2 * k + 2, 3) / 2);
  const lerp = (a, b, t) => a + (b - a) * t;
  // Animasi berdurasi
  const tween = (id, ms, fn) =>
    new Promise((resolve) => {
      const t0 = performance.now();
      const frame = (now) => {
        if (id !== run) return resolve(false);
        const k = reduced ? 1 : Math.min(1, (now - t0) / ms);
        fn(k);
        k < 1 ? requestAnimationFrame(frame) : resolve(true);
      };
      requestAnimationFrame(frame);
    });

  // Satu gerakan
  function travel(id, { fromKey = null, toKey = null, toFrame }) {
    const c0 = cam || overview();
    const l0 = Math.log(W / c0[2]);
    const l1 = toKey ? Math.log(ZOOM) : 0;
    const f0 = override ?? current;
    const d = shortest(f0, toFrame);
    const ms = clamp(1300 + Math.abs(d) * 16, 1300, 2600);
    let lastA = null;
    let lastB = null;
    gliding = true;
    const done = tween(id, ms, (t) => {
      const e = ease(t);
      override = f0 + d * e; // Sudut dari hotspot
      const fw = wrap(override);
      const a = fromKey ? (lastA = posAt(fromKey, fw) || lastA) : null;
      const b = toKey ? (lastB = posAt(toKey, fw) || lastB) : null;
      const start = a || [c0[0], c0[1]];
      const end = b || [W / 2, H / 2];
      // Kurva gerak
      const pan = toKey && !fromKey ? ease(clamp(t / 0.8, 0, 1)) : e;
      let ls;
      if (fromKey && toKey) ls = lerp(l0, l1, e) - 0.55 * Math.log(ZOOM) * Math.sin(Math.PI * t);
      else if (toKey) ls = lerp(l0, l1, ease(clamp((t - 0.15) / 0.85, 0, 1)));
      else ls = lerp(l0, l1, e);
      cam = clampCam([lerp(start[0], end[0], pan), lerp(start[1], end[1], pan), W / Math.exp(Math.max(0, ls))]);
      drawn = NaN; // Paksa redraw
      if (t >= 1) gliding = false; // Frame akhir tajam
      showFrame(override);
      if (t >= 1) requestTick();
    });
    return { done, ms };
  }

  // Gambar hotspot proyek
  const figure = root.querySelector('[data-place-figure]');
  // Pramuat gambar titik
  if (figure) {
    const preload = () => {
      for (const { image } of Object.values(spots)) {
        if (image) Object.assign(new Image(), { fetchPriority: 'low', src: image });
      }
    };
    const near = new IntersectionObserver(([entry]) => {
      if (!entry.isIntersecting) return;
      near.disconnect();
      (window.requestIdleCallback || setTimeout)(preload);
    }, { rootMargin: '50% 0px' });
    near.observe(root);
  }
  // Fade latar zoom
  const zoomLayer = root.querySelector('[data-scene-zoom]');
  const zoomCache = new Map();
  // Versi cepat dulu
  const fastSrc = (key) => spots[key]?.zoomFast || spots[key]?.zoom;
  const preloadZoom = (key) => (zoomLayer && spots[key]?.zoom ? loadZoom(fastSrc(key)) : Promise.resolve(false));
  const loadZoom = (src) => {
    if (!zoomCache.has(src)) {
      const img = new Image();
      img.decoding = 'async';
      // Tunggu gambar termuat
      const ready = new Promise((resolve) => {
        img.onload = () => img.decode().then(() => resolve(true), () => resolve(true));
        img.onerror = () => resolve(false);
      }).then((ok) => {
        if (!ok) zoomCache.delete(src); // Coba lagi nanti
        return ok;
      });
      img.src = src;
      zoomCache.set(src, { img, ready });
    }
    return zoomCache.get(src).ready;
  };
  const hideZoom = () => {
    if (!zoomLayer?.classList.contains('is-on')) return Promise.resolve();
    zoomLayer.classList.remove('is-on');
    return new Promise((resolve) => setTimeout(resolve, reduced ? 0 : 400));
  };
  const showZoom = (key, id) => {
    zoomLayer.src = fastSrc(key);
    zoomLayer.classList.add('is-on');
    // Ganti versi asli
    const full = spots[key].zoom;
    if (full === fastSrc(key)) return;
    loadZoom(full).then((ok) => {
      if (ok && id === run && placeKey === key) zoomLayer.src = full;
    });
  };
  // Pramuat saat hover
  if (zoomLayer) {
    root.addEventListener('pointerover', (e) => {
      const spot = e.target.closest('[data-spot], [data-spot-open]');
      if (spot) preloadZoom(spot.dataset.spot || spot.dataset.spotOpen);
    });
    // Pramuat cepat bertahap
    const zoomKeys = keys.filter((key) => spots[key].zoom);
    const nearZoom = new IntersectionObserver(([entry]) => {
      if (!entry.isIntersecting) return;
      nearZoom.disconnect();
      const next = () => {
        const key = zoomKeys.shift();
        if (key) preloadZoom(key).then(next);
      };
      (window.requestIdleCallback || setTimeout)(next);
    }, { rootMargin: '50% 0px' });
    nearZoom.observe(root);
  }

  const fillPanel = (key) => {
    const c = spots[key];
    place.title.textContent = c.title;
    place.text.textContent = c.text;
  };
  const showPanel = (key) => {
    fillPanel(key);
    place.panel.hidden = false;
    if (figure) figure.hidden = !spots[key].image;
    place.title.focus({ preventScroll: true });
  };
  // Decode sebelum tampil
  const prepareFigure = (key) => {
    const { image, title } = spots[key];
    if (!figure || !image) return;
    const img = figure.querySelector('img');
    Object.assign(img, { fetchPriority: 'high', src: image, alt: title });
    img.decode().catch(() => {});
  };

  // Video ke frame
  const handOver = () => {
    offset = videoToFrame(shownTime ?? video.currentTime);
    current = offset;
    drawn = NaN;
    mode = 'scrub';
    release(video);
  };

  async function openPlace(key) {
    // Ambil alih video
    if (mode === 'video' && hasVideo && root.dataset.panel === 'zoom') {
      handOver();
      showFrame(current);
    }
    if (mode !== 'scrub' || !spots[key] || key === placeKey) return;
    set.loadDetail?.();
    const id = ++run;
    const from = placeKey;
    placeKey = key;
    const zoomReady = preloadZoom(key);
    if (zoomLayer && spots[key].zoom) loadZoom(spots[key].zoom); // Asli ikut diunduh
    // Pudar sebelum pindah
    if (from) {
      await hideZoom();
      if (id !== run) return;
    }
    placeY = window.scrollY;
    place.panel.hidden = true;
    if (figure) figure.hidden = true;
    prepareFigure(key);
    flying();
    root.classList.remove('is-returning');
    root.classList.add('is-place');
    // Mode pudar saja
    if (fadeOnly) {
      showPanel(key);
      if ((await zoomReady) && id === run) showZoom(key, id);
      return;
    }
    const toFrame = spots[key].frame ?? shownIndex;
    const { done, ms } = travel(id, { fromKey: from, toKey: key, toFrame });
    const panelAt = setTimeout(() => id === run && showPanel(key), ms * 0.75);
    if (!(await done)) return clearTimeout(panelAt);
    if ((await zoomReady) && id === run) showZoom(key, id);
  }

  async function closePlace() {
    if (!placeKey) return;
    const id = ++run;
    const key = placeKey;
    placeKey = null;
    place.panel.hidden = true;
    if (figure) figure.hidden = true;
    // Pudar sebelum kembali
    await hideZoom();
    if (id !== run) return;
    flying();
    if (root.contains(document.activeElement) || document.activeElement === document.body) {
      root.querySelector(`[data-spot-open="${key}"]`)?.focus({ preventScroll: true });
    }
    if (fadeOnly) {
      root.classList.remove('is-place');
      return;
    }
    // Kembali ke sudut
    root.classList.add('is-returning');
    const { done } = travel(id, { fromKey: key, toFrame: Math.round(current) });
    setTimeout(() => id === run && root.classList.remove('is-place'), 500);
    if (!(await done)) return;
    override = null;
    root.classList.remove('is-place', 'is-returning');
    applyCam(null);
  }

  const stepPlace = (d) => {
    const at = placeKey ?? keys[0];
    openPlace(keys[(keys.indexOf(at) + d + keys.length) % keys.length]);
  };

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && placeKey && !document.querySelector('dialog[open]')) closePlace();
  });

  let lastArea = '';
  let areaShown = null; // Area dihaluskan
  function tick() {
    ticking = false;
    if (placeKey && Math.abs(window.scrollY - placeY) > 120) closePlace(); // Scroll menutup hotspot
    if (!onScreen()) return;
    const p = progress();
    // Halus berbasis waktu
    const now = performance.now();
    const catchUp = 1 - Math.exp(-Math.min(now - lastTick, 100) / SMOOTH_MS);
    lastTick = now;

    // Fase scene
    const intro = introLength();
    const from = panelFrom();
    const areaIn = hasIntro ? smooth(scrolled(), from, from + H * 0.3) : 1;
    // Konten naik halus
    areaShown = reduced || areaShown === null ? areaIn : areaShown + (areaIn - areaShown) * catchUp;
    if (Math.abs(areaIn - areaShown) < 0.002) areaShown = areaIn;
    // Tulis bila berubah
    const area = areaShown.toFixed(3);
    if (area !== lastArea) {
      lastArea = area;
      root.style.setProperty('--p-area', area);
      root.style.setProperty('--v-area', areaShown > 0 ? 'visible' : 'hidden');
    }
    if (areaShown !== areaIn) requestTick();
    if (hasIntro && !hasVideo) root.classList.toggle('is-scrub', p > 0 && filled);

    if (hasVideo && p <= 0 && mode === 'scrub' && !placeKey && override === null && Math.abs(current - offset) < 0.05) {
      // Kembalikan ke video
      mode = 'video';
      shownTime = null;
      resume(video);
      video.currentTime = frameToVideo(current);
      root.classList.remove('is-scrub');
      placeMarkers(0, false);
    }

    if (mode === 'video' && video.paused && !reduced) {
      resume(video);
      video.play().catch(() => {});
    }

    if (hasVideo && p > 0 && mode === 'video') handOver();

    if (mode !== 'scrub') return;

    // Orbit ikut scroll
    const target = offset + p * N;
    const idle = target === lastTarget;
    lastTarget = target;
    const goal = idle && p > 0 ? Math.round(target) : target;
    // Akhir gerak tidak merayap
    const pull = idle ? Math.max(catchUp, Math.min(1, 0.025 / (Math.abs(goal - current) || 1))) : catchUp;
    current = reduced ? goal : current + (goal - current) * pull;
    if (Math.abs(goal - current) < 0.004) current = goal;

    // Diam jadi HD
    const frameOf = (f) => Math.round(((f % N) + N) % N) % N;
    const still = idle && !gliding && frameOf(goal) === frameOf(current) ? frameOf(override ?? current) : -1;
    if (still !== restingAt) {
      restingAt = still;
      if (still < 0) set.sharp?.move();
      else set.sharp?.rest(still);
    }
    const stopped = still >= 0 && current === goal;
    if (stopped !== resting) {
      resting = stopped;
      drawn = NaN; // HD tersimpan langsung tampil
    }
    const fw = showFrame(override ?? current);
    placeMarkers(fw, areaIn > 0.3 && (filled || Boolean(set.still)));

    if (current !== goal || !idle) requestTick();
  }

  function requestTick() {
    if (ticking) return;
    ticking = true;
    requestAnimationFrame(tick);
  }

  // Canvas siap awal
  let warm = !hasVideo;
  const warmUp = () => {
    if (!warm && draw(offset)) warm = true;
  };
  // Pra-decode frame
  if (hasVideo && 'requestVideoFrameCallback' in video) {
    let followed = NaN;
    const follow = (_now, meta) => {
      if (mode === 'video' && warm && onScreen()) {
        const f = videoToFrame(meta.mediaTime);
        if (!(Math.abs(f - followed) < 0.5) && draw(f)) followed = f;
      }
      video.requestVideoFrameCallback(follow);
    };
    video.requestVideoFrameCallback(follow);
  }

  // Frame lebih tajam
  set.listeners.add((i) => {
    warmUp();
    if (i !== undefined && i !== shownIndex) return; // HD frame lain
    if (mode === 'scrub') {
      drawn = NaN;
      requestTick();
    }
  });
  // Frame detail
  root.addEventListener('pointerover', (e) => e.target.closest('[data-spot], [data-spot-open]') && set.loadDetail?.(), { passive: true });
  root.addEventListener('focusin', (e) => e.target.closest('[data-spot-open]') && set.loadDetail?.());
  window.addEventListener('scroll', requestTick, { passive: true });
  window.addEventListener('resize', () => {
    resize();
    // Kanvas tidak kosong
    draw(mode === 'video' ? offset : shownF);
  });
  resize();
  warmUp();
  ready = true;

  // Jeda video
  if (hasVideo) {
    new IntersectionObserver(([e]) => {
      if (mode === 'video' && !e.isIntersecting) release(video);
      else requestTick();
    }).observe(root);
  }
}

// Mulai scene
const scenes = [...document.querySelectorAll('[data-scene]')];
const lazy = new IntersectionObserver(
  (entries) => {
    for (const e of entries) {
      if (!e.isIntersecting) continue;
      lazy.unobserve(e.target);
      init(e.target);
    }
  },
  { rootMargin: '150% 0px' },
);
for (const s of scenes) lazy.observe(s);

// Frame diunduh sejak awal
const prefetch = () => {
  if (navigator.connection?.saveData) return [lightDone(), framesDone()];
  for (const s of scenes) if (s.dataset.base) sceneSet(s);
};
prefetch();
