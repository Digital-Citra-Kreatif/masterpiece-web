// Tab berpindah sudut
import { lightReady } from './load-order.js';
import { slideCards } from './tab-cards.js';

const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
const FPS = 30;
const MIN_MS = 1300; // Durasi transisi tersingkat
const STALL = 4000; // Batas tunggu unduhan

function viewMoves(root) {
  const { views, moves } = JSON.parse(root.dataset.viewMoves);
  const poster = root.querySelector('[data-spin-poster]');
  const canvas = root.querySelector('[data-view-canvas]');
  const ctx = canvas.getContext('2d');
  const buttons = [...root.querySelectorAll('[data-spin-tab]')];
  const sharpen = innerWidth > 760; // HP cukup ringan
  const lists = moves.map(() => null);
  let at = 0; // Sudut sekarang
  let goal = 0; // Sudut tujuan
  let wanted = null; // Pilihan berikutnya
  let run = null;
  let visible = false;
  let near = false; // Dekat layar
  let raf = 0;
  let last = 0;

  const load = (src, high = false) => {
    const img = new Image();
    if (high) img.fetchPriority = 'high';
    img.src = src;
    return img.decode().then(() => img);
  };

  // Antrean unduh frame
  const pending = [];
  let workers = 0;

  /** Rute aktif dulu, HD terakhir */
  const pick = () => {
    const at = (test) => pending.findIndex(test);
    const order = [run ? at((item) => !item.sharp && item.index === run.index) : -1, at((item) => !item.sharp), run || !visible ? -1 : 0];
    const k = order.find((n) => n >= 0) ?? -1;
    return k < 0 ? null : pending.splice(k, 1)[0];
  };

  const pump = () => {
    while (workers < 6 && pending.length) {
      const item = pick();
      if (!item) return; // HD tunggu terlihat
      const { index, i, src } = item;
      workers++;
      load(src)
        .catch(() => lists[index][i] || false)
        .then((img) => {
          lists[index][i] = img;
          // Versi HD menyusul
          if (sharpen && !item.sharp && img && src !== moves[index].frames[i]) {
            pending.push({ index, i, src: moves[index].frames[i], sharp: true });
          }
          workers--;
          pump();
        });
    }
  };

  /** Daftar frame transisi */
  const fetchMove = (index) => {
    if (lists[index]) return lists[index];
    const { frames, small: light } = moves[index];
    const end = frames.length - 1;
    lists[index] = new Array(frames.length).fill(null);
    // Kasar ke halus, ringan dulu
    const level = (i) => (i === 0 || i === end ? 0 : 6 - Math.min(5, Math.log2(i & -i)));
    frames
      .map((_, i) => i)
      .sort((a, b) => level(a) - level(b) || a - b)
      .forEach((i) => pending.push({ index, i, src: i > 0 && i < end ? light[i] : frames[i] }));
    pump();
    return lists[index];
  };

  const route = (a, b) => {
    const index = moves.findIndex((m) => (m.from === a && m.to === b) || (m.from === b && m.to === a));
    return index < 0 ? null : { index, dir: moves[index].from === a ? 1 : -1 };
  };

  const paint = (img) => {
    if (!img) return;
    // Kanvas ikut resolusi gambar
    if (canvas.hidden || canvas.width !== img.naturalWidth) {
      Object.assign(canvas, { width: img.naturalWidth, height: img.naturalHeight, hidden: false });
    }
    ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
  };

  let marked = 0;
  const mark = () => {
    const now = wanted ?? goal;
    if (now === marked) return;
    marked = now;
    slideCards(buttons, () => buttons.forEach((b, k) => b.setAttribute('aria-pressed', String(k === now))));
    canvas.setAttribute('aria-label', canvas.getAttribute('aria-label').replace(/, [^,]*$/, `, ${buttons[now].textContent.trim()}`));
  };

  const settle = () => {
    run = null;
    at = goal;
    const next = wanted;
    wanted = null;
    mark();
    if (next !== null && next !== at) go(next);
    pump();
  };

  const tick = (now) => {
    raf = 0;
    if (!run || !visible) return;
    const { list } = run;
    const end = list.length - 1;
    const step = (Math.min(now - last, 100) / 1000) * Math.min(FPS, (end * 1000) / MIN_MS) * (wanted === null ? 1 : 4); // Antrean dipercepat
    last = now;
    const stop = run.dir > 0 ? end : 0;
    const start = end - stop;
    // Batas frame siap
    let reach = start;
    const allowed = Math.min(4, Math.floor(end / 12)) * 2 ** Math.min(3, Math.floor((now - run.moved) / 600)); // Makin lama makin kasar
    for (let i = start, gap = 0; i !== stop; ) {
      i += run.dir;
      if (list[i] !== null) {
        gap = 0;
        reach = i;
      } else if (++gap > allowed) break;
    }
    const next = run.pos + run.dir * step;
    const pos = Math.min(end, Math.max(0, run.dir > 0 ? Math.min(next, reach) : Math.max(next, reach)));
    if (pos !== run.pos) run.moved = now;
    run.pos = pos;
    // Unduhan macet: langsung ganti
    if (now - run.moved > STALL) {
      paint(list[stop] || null);
      if (!list[stop]) still(goal).then(paint, () => {});
      settle();
      return;
    }
    // Lewati frame belum ada
    let i = Math.round(run.pos);
    while (!list[i] && i !== start) i -= run.dir;
    if (list[i] && i !== run.drawn) {
      run.drawn = i;
      paint(list[i]);
    }
    // Gagal muat tetap selesai
    if (run.pos === stop && (run.drawn === stop || list[stop] === false)) {
      settle();
      return;
    }
    raf = requestAnimationFrame(tick);
  };

  const play = () => {
    if (raf || !run || !visible) return;
    last = performance.now() - 1000 / FPS; // Frame pertama langsung
    raf = requestAnimationFrame(tick);
  };

  // Gambar tab disimpan
  const stills = [];
  const still = (k) => (stills[k] ??= load(views[k], true));

  /** Tampil tanpa gerak */
  const jump = (to) => {
    goal = to;
    mark();
    still(to).then((img) => {
      if (goal === to && !run) paint(img);
    }, () => {});
    at = to;
  };

  function go(to) {
    if (run) {
      if (to === goal) wanted = null;
      else if (to === at) {
        // Balik di tengah
        [at, goal] = [goal, at];
        run.dir *= -1;
        wanted = null;
      } else wanted = to;
      mark();
      return;
    }
    if (to === at) return;
    const way = reduced ? null : route(at, to);
    if (!way) return jump(to);
    const list = fetchMove(way.index);
    goal = to;
    mark();
    // Gerak menunggu frame
    run = { index: way.index, list, dir: way.dir, pos: way.dir > 0 ? 0 : list.length - 1, drawn: -1, moved: performance.now() };
    play();
  }

  /** Siapkan semua transisi */
  let queued = false;
  function prepare() {
    if (queued || !near || reduced || navigator.connection?.saveData) return;
    queued = true;
    // Tab berikutnya dulu
    const order = views.map((_, k) => (at + 1 + k) % views.length).filter((k) => k !== at);
    const first = order.map((k) => route(at, k)).filter(Boolean).map((way) => way.index);
    for (const index of new Set([...first, ...moves.keys()])) fetchMove(index);
  }

  buttons.forEach((b, k) => {
    b.addEventListener('click', () => go(k));
    // Siapkan saat disentuh
    b.addEventListener('pointerenter', () => {
      const way = reduced ? null : route(at, k);
      if (way) fetchMove(way.index);
    });
  });

  new IntersectionObserver(([entry]) => {
    visible = entry.isIntersecting;
    if (visible && run) play();
    pump();
  }).observe(root);
  // Unduh sebelum terlihat
  new IntersectionObserver(([entry]) => {
    near ||= entry.isIntersecting;
    prepare();
  }, { rootMargin: '100% 0px' }).observe(root);
  // Gambar tab sejak awal
  if (!reduced) views.forEach((_, k) => still(k));
  // Unduh setelah orbit ringan
  const idle = () => lightReady.then(() => {
    near = true;
    prepare();
  });
  if (document.readyState === 'complete') idle();
  else addEventListener('load', idle, { once: true });
}

for (const root of document.querySelectorAll('[data-view-moves]')) viewMoves(root);
