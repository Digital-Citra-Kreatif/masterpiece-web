// Tab berpindah sudut
import { slideCards } from './tab-cards.js';

const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
const FPS = 30;
const AHEAD = 3; // Cadangan sebelum mulai

function viewMoves(root) {
  const { views, moves } = JSON.parse(root.dataset.viewMoves);
  const poster = root.querySelector('[data-spin-poster]');
  const canvas = root.querySelector('[data-view-canvas]');
  const ctx = canvas.getContext('2d');
  const buttons = [...root.querySelectorAll('[data-spin-tab]')];
  const small = innerWidth <= 760; // Frame ringan HP
  const lists = moves.map(() => null);
  let at = 0; // Sudut sekarang
  let goal = 0; // Sudut tujuan
  let wanted = null; // Pilihan berikutnya
  let run = null;
  let visible = false;
  let near = false; // Dekat layar
  let raf = 0;
  let last = 0;

  const load = (src) => {
    const img = new Image();
    img.src = src;
    return img.decode().then(() => img);
  };

  // Antrean unduh frame
  const pending = [];
  let workers = 0;

  /** Frame terdekat dulu */
  const pick = () => {
    let best = 0;
    if (run) {
      let score = Infinity;
      pending.forEach((item, k) => {
        if (item.index !== run.index) return;
        const ahead = (item.i - run.pos) * run.dir;
        const s = ahead >= 0 ? ahead : 1000 - ahead;
        if (s < score) [score, best] = [s, k];
      });
    }
    return pending.splice(best, 1)[0];
  };

  const pump = () => {
    while (workers < 6 && pending.length) {
      workers++;
      const { index, i, src } = pick();
      load(src)
        .catch(() => false)
        .then((img) => {
          lists[index][i] = img;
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
    // Dua ujung dulu
    for (let k = 0; k <= end / 2; k++) {
      for (const i of new Set([k, end - k])) {
        pending.push({ index, i, src: small && i > 0 && i < end ? light[i] : frames[i] });
      }
    }
    pump();
    return lists[index];
  };

  const route = (a, b) => {
    const index = moves.findIndex((m) => (m.from === a && m.to === b) || (m.from === b && m.to === a));
    return index < 0 ? null : { index, dir: moves[index].from === a ? 1 : -1 };
  };

  const paint = (img) => {
    if (!img) return;
    if (canvas.hidden) {
      Object.assign(canvas, { width: img.naturalWidth, height: img.naturalHeight, hidden: false });
      ctx.drawImage(poster, 0, 0, canvas.width, canvas.height);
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
  };

  const tick = (now) => {
    raf = 0;
    if (!run || !visible) return;
    const { list, dir } = run;
    const step = (Math.min(now - last, 100) / 1000) * FPS * (wanted === null ? 1 : 4); // Antrean dipercepat
    last = now;
    const end = list.length - 1;
    const from = dir > 0 ? 0 : end;
    const gone = () => Math.abs(run.pos - from);
    // Tunggu cadangan frame
    if (!run.ready) {
      const need = Math.min(AHEAD, end);
      run.ready = Array.from({ length: need }, (_, k) => list[from + dir * k]).every((img) => img !== null);
    }
    if (run.ready) {
      let left = run.part + step;
      while (left >= 1 && gone() < end && list[run.pos + dir] !== null) {
        run.pos += dir;
        left -= 1;
      }
      run.part = Math.min(left, 1);
      if (run.pos !== run.drawn) {
        run.drawn = run.pos;
        paint(list[run.pos]);
      }
      if (run.pos === (dir > 0 ? end : 0)) {
        settle();
        return;
      }
    }
    raf = requestAnimationFrame(tick);
  };

  const play = () => {
    if (raf || !run || !visible) return;
    last = performance.now() - 1000 / FPS; // Frame pertama langsung
    raf = requestAnimationFrame(tick);
  };

  /** Tampil tanpa gerak */
  const jump = (to) => {
    const index = moves.findIndex((m) => m.from === to || m.to === to);
    goal = to;
    mark();
    load(index < 0 ? views[to] : moves[index].frames.at(moves[index].from === to ? 0 : -1)).then((img) => {
      if (goal === to) paint(img);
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
    goal = to;
    mark();
    const list = fetchMove(way.index);
    run = { index: way.index, list, dir: way.dir, pos: way.dir > 0 ? 0 : list.length - 1, part: 0, drawn: -1, ready: false };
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
  }).observe(root);
  // Unduh sebelum terlihat
  new IntersectionObserver(([entry]) => {
    near = entry.isIntersecting;
    prepare();
  }, { rootMargin: '100% 0px' }).observe(root);
}

for (const root of document.querySelectorAll('[data-view-moves]')) viewMoves(root);
