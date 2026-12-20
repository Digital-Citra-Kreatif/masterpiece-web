// Hero berpindah sudut
const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
const FPS = 30;
const REST_MS = 4500; // Jeda tiap sudut
const BLEND = 6; // Frame pelebur awal
const AHEAD = 12; // Cadangan sebelum mulai

function heroViews(root) {
  const { views, moves } = JSON.parse(root.dataset.heroViews);
  const hero = root.closest('.hero');
  const canvas = root.querySelector('canvas');
  const ctx = canvas.getContext('2d');
  const buttons = [...hero.querySelectorAll('[data-hero-view]')];
  const small = innerWidth <= 760; // Frame ringan HP
  const lists = moves.map(() => null);
  let at = 0; // Sudut sekarang
  let goal = 0; // Sudut tujuan
  let wanted = null; // Pilihan berikutnya
  let run = null;
  let auto = !reduced && !navigator.connection?.saveData;
  let visible = false;
  let timer = 0;
  let raf = 0;
  let last = 0;

  const load = (src) => {
    const img = new Image();
    img.src = src;
    return img.decode().then(() => img);
  };

  /** Muat urut arah putar */
  const fetchMove = (index, back) => {
    if (lists[index]) return lists[index];
    const { frames, small: light } = moves[index];
    const end = frames.length - 1;
    const list = new Array(frames.length).fill(null);
    lists[index] = list;
    // Ujung tetap tajam
    const order = frames.map((src, i) => [i, small && i > 0 && i < end ? light[i] : src]);
    if (back) order.reverse();
    let next = 0;
    const one = async () => {
      while (next < order.length) {
        const [i, src] = order[next++];
        list[i] = await load(src).catch(() => false);
      }
    };
    for (let k = 0; k < 6; k++) one();
    return list;
  };

  const route = (a, b) => {
    const index = moves.findIndex((m) => (m.from === a && m.to === b) || (m.from === b && m.to === a));
    return index < 0 ? null : { index, dir: moves[index].from === a ? 1 : -1 };
  };

  const paint = (img, alpha = 1) => {
    if (!img) return;
    if (canvas.hidden) {
      Object.assign(canvas, { width: img.naturalWidth, height: img.naturalHeight, hidden: false });
      ctx.drawImage(root.querySelector('img'), 0, 0, canvas.width, canvas.height);
    }
    ctx.globalAlpha = alpha;
    ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
    ctx.globalAlpha = 1;
  };

  const mark = () => buttons.forEach((b, k) => b.setAttribute('aria-pressed', String(k === (wanted ?? goal))));

  const settle = () => {
    run = null;
    at = goal;
    const next = wanted;
    wanted = null;
    mark();
    if (next !== null && next !== at) go(next);
    else rest();
  };

  const tick = (now) => {
    raf = 0;
    if (!run || !visible) return;
    const { list, dir } = run;
    const step = (Math.min(now - last, 100) / 1000) * FPS * (wanted === null ? 1 : 2.5); // Antrean dipercepat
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
        paint(list[run.pos], Math.min(1, gone() / BLEND));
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
    last = performance.now();
    raf = requestAnimationFrame(tick);
  };

  /** Tampil tanpa gerak */
  const jump = (to) => {
    const index = moves.findIndex((m) => m.from === to || m.to === to);
    goal = to;
    mark();
    load(index < 0 ? views[to].src : moves[index].frames.at(moves[index].from === to ? 0 : -1)).then((img) => {
      if (goal === to) paint(img);
    }, () => {});
    at = to;
    rest();
  };

  function go(to) {
    clearTimeout(timer);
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
    if (to === at) return rest();
    const way = reduced ? null : route(at, to);
    if (!way) return jump(to);
    goal = to;
    mark();
    const list = fetchMove(way.index, way.dir < 0);
    run = { list, dir: way.dir, pos: way.dir > 0 ? 0 : list.length - 1, part: 0, drawn: -1, ready: false };
    play();
  }

  /** Jeda lalu lanjut */
  function rest() {
    clearTimeout(timer);
    if (!visible || reduced) return;
    const next = (at + 1) % views.length;
    const way = route(at, next);
    if (way && auto) fetchMove(way.index, way.dir < 0);
    if (auto) timer = setTimeout(() => go(next), REST_MS);
  }

  buttons.forEach((b, k) => {
    b.addEventListener('click', () => {
      auto = false; // Pengunjung memegang kendali
      go(k);
    });
    // Siapkan saat disentuh
    b.addEventListener('pointerenter', () => {
      const way = reduced ? null : route(at, k);
      if (way) fetchMove(way.index, way.dir < 0);
    });
  });

  const start = () => new IntersectionObserver(([entry]) => {
    visible = entry.isIntersecting;
    if (!visible) clearTimeout(timer);
    else if (run) play();
    else rest();
  }).observe(hero);
  // Setelah halaman siap
  if (document.readyState === 'complete') start();
  else addEventListener('load', start, { once: true });
}

for (const root of document.querySelectorAll('[data-hero-views]')) heroViews(root);
