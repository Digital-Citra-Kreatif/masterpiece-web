// Model kamera orbit renggang
import sharp from 'sharp';

const W = 320; // Lebar gambar cocok
const GRID = [56, 26]; // Titik sampel

// Kamera ke bidang tanah
export function step([pitch, focal, cy, tx, ty, turn], w) {
  const [s, c] = [Math.sin(pitch), Math.cos(pitch)];
  const f = focal * w;
  const cx = w / 2;
  // Tanah ke gambar, jarak 1
  const G = [
    f, cx * c, cx,
    0, -f * s + cy * w * c, cy * w,
    0, c, 1,
  ];
  const [a, b] = [Math.cos(turn), Math.sin(turn)];
  // Putar di sumbu tanah
  const R = [a, -b, tx - a * tx + b * ty, b, a, ty - b * tx - a * ty, 0, 0, 1];
  const H = mul(mul(G, R), inv(G));
  return H.map((v) => v / H[8]);
}

const mul = (A, B) => {
  const C = new Array(9);
  for (let r = 0; r < 3; r++) for (let c = 0; c < 3; c++) C[r * 3 + c] = A[r * 3] * B[c] + A[r * 3 + 1] * B[3 + c] + A[r * 3 + 2] * B[6 + c];
  return C;
};
const inv = ([a, b, c, d, e, f, g, h, i]) => {
  const [A, B, C] = [e * i - f * h, -(d * i - f * g), d * h - e * g];
  const det = a * A + b * B + c * C;
  return [A, -(b * i - c * h), b * f - c * e, B, a * i - c * g, -(a * f - c * d), C, -(a * h - b * g), a * e - b * d].map((v) => v / det);
};

// Kecocokan antar frame
function score(params, frames, h) {
  const H = step(params, W);
  let total = 0;
  for (let k = 0; k + 1 < frames.length; k++) {
    const [A, B] = [frames[k], frames[k + 1]];
    let [n, sa, sb, saa, sbb, sab] = [0, 0, 0, 0, 0, 0];
    for (let j = 0; j < GRID[1]; j++) {
      for (let i = 0; i < GRID[0]; i++) {
        const x = Math.round(((i + 0.5) * W) / GRID[0]);
        const y = Math.round(((j + 0.5) * h) / GRID[1]);
        const z = H[6] * x + H[7] * y + H[8];
        if (z <= 0) continue;
        const u = (H[0] * x + H[1] * y + H[2]) / z;
        const v = (H[3] * x + H[4] * y + H[5]) / z;
        if (!(u >= 0 && v >= 0 && u < W - 1 && v < h - 1)) continue;
        const [x0, y0] = [u | 0, v | 0];
        const [fx, fy] = [u - x0, v - y0];
        const p = y0 * W + x0;
        const b = (B[p] * (1 - fx) + B[p + 1] * fx) * (1 - fy) + (B[p + W] * (1 - fx) + B[p + W + 1] * fx) * fy;
        const a = A[y * W + x];
        n++; sa += a; sb += b; saa += a * a; sbb += b * b; sab += a * b;
      }
    }
    const all = GRID[0] * GRID[1];
    if (n < all * 0.35) return -1;
    const cov = sab - (sa * sb) / n;
    total += cov / Math.sqrt((saa - (sa * sa) / n) * (sbb - (sb * sb) / n) + 1e-6);
  }
  return total / (frames.length - 1);
}

// Pencarian Nelder-Mead
function refine(start, size, fn, rounds) {
  let pts = [start, ...start.map((_, i) => start.map((v, j) => (i === j ? v + size[j] : v)))].map((p) => [fn(p), p]);
  for (let r = 0; r < rounds; r++) {
    pts.sort((a, b) => b[0] - a[0]);
    const worst = pts[pts.length - 1];
    const mid = start.map((_, j) => pts.slice(0, -1).reduce((s, p) => s + p[1][j], 0) / (pts.length - 1));
    const at = (t) => { const p = mid.map((m, j) => m + t * (worst[1][j] - m)); return [fn(p), p]; };
    const flip = at(-1);
    if (flip[0] > pts[0][0]) { const far = at(-2); pts[pts.length - 1] = far[0] > flip[0] ? far : flip; }
    else if (flip[0] > pts[pts.length - 2][0]) pts[pts.length - 1] = flip;
    else {
      const near = at(flip[0] > worst[0] ? -0.5 : 0.5);
      if (near[0] > worst[0]) pts[pts.length - 1] = near;
      else pts = pts.map(([, p], i) => { if (!i) return pts[0]; const q = p.map((v, j) => (v + pts[0][1][j]) / 2); return [fn(q), q]; });
    }
  }
  return pts.sort((a, b) => b[0] - a[0])[0];
}

/** Cari kamera dari frame */
export async function solveOrbit(files) {
  const load = async (blur) => Promise.all(files.map(async (f) => {
    const { data, info } = await sharp(f).greyscale().resize(W).blur(blur).raw().toBuffer({ resolveWithObject: true });
    return Object.assign(Float32Array.from(data), { h: info.height });
  }));
  const [coarse, mid, fine] = await Promise.all([load(6), load(3), load(1.2)]);
  const h = fine[0].h;
  const turn = (2 * Math.PI) / files.length;
  const starts = [];
  for (const dir of [1, -1]) {
    for (const pitch of [0.45, 0.65, 0.9]) {
      for (const focal of [0.8, 1.3, 2]) {
        for (const ty of [-0.15, 0, 0.15]) for (const tx of [-0.1, 0, 0.1]) for (const cy of [0.2, 0.32]) {
          const p = [pitch, focal, cy, tx, ty, dir * turn];
          starts.push([score(p, coarse, h), p]);
        }
      }
    }
  }
  starts.sort((a, b) => b[0] - a[0]);
  const size = [0.1, 0.2, 0.05, 0.05, 0.05, 0.03];
  const small = size.map((v) => v / 4);
  const best = starts.slice(0, 14)
    .map(([, p]) => refine(p, size, (q) => score(q, coarse, h), 160))
    .sort((a, b) => b[0] - a[0]).slice(0, 4)
    .map(([, p]) => refine(p, small, (q) => score(q, mid, h), 160))
    .sort((a, b) => b[0] - a[0])[0];
  const [quality, params] = refine(best[1], small, (q) => score(q, fine, h), 260);
  return { quality, params };
}
