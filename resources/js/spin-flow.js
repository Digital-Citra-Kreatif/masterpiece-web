// Arah gerak antar gambar
export const FLOW_W = 88;
export const FLOW_H = 66;

// Perkecil separuh
const half = (src, w, h, channels) => {
  const W = w >> 1;
  const H = h >> 1;
  const out = new Float32Array(W * H * channels);
  for (let y = 0; y < H; y++) {
    for (let x = 0; x < W; x++) {
      for (let c = 0; c < channels; c++) {
        const k = (y * 2 * w + x * 2) * channels + c;
        out[(y * W + x) * channels + c] = (src[k] + src[k + channels] + src[k + w * channels] + src[k + (w + 1) * channels]) / 4;
      }
    }
  }
  return out;
};

// Ambil titik pecahan
const sample = (src, w, h, channels, x, y, out) => {
  const px = Math.min(w - 1.001, Math.max(0, x));
  const py = Math.min(h - 1.001, Math.max(0, y));
  const x0 = px | 0;
  const y0 = py | 0;
  const fx = px - x0;
  const fy = py - y0;
  const k = (y0 * w + x0) * channels;
  for (let c = 0; c < channels; c++) {
    out[c] = (src[k + c] * (1 - fx) + src[k + channels + c] * fx) * (1 - fy)
      + (src[k + w * channels + c] * (1 - fx) + src[k + (w + 1) * channels + c] * fx) * fy;
  }
};

/**
 * Gerak simetris dua gambar
 *
 * @param {Float32Array} a RGB 0..1
 * @param {Float32Array} b RGB 0..1
 * @returns {Float32Array} pasangan x,y pecahan kotak
 */
export function flowBetween(a, b, smooth = 0.6, floor = 3) {
  const pyramid = [{ a, b, w: FLOW_W, h: FLOW_H }];
  while (pyramid.length < floor) {
    const p = pyramid[pyramid.length - 1];
    pyramid.push({ a: half(p.a, p.w, p.h, 3), b: half(p.b, p.w, p.h, 3), w: p.w >> 1, h: p.h >> 1 });
  }
  let flow = null;
  let last = null;
  const pa = new Float32Array(3);
  const pb = new Float32Array(3);
  const uv = new Float32Array(2);
  for (const { a: A, b: B, w, h } of pyramid.reverse()) {
    const n = w * h;
    const next = new Float32Array(n * 2);
    if (flow) {
      // Lanjut dari kasar
      for (let y = 0; y < h; y++) {
        for (let x = 0; x < w; x++) {
          sample(flow, last.w, last.h, 2, ((x + 0.5) * last.w) / w - 0.5, ((y + 0.5) * last.h) / h - 0.5, uv);
          next[(y * w + x) * 2] = (uv[0] * w) / last.w;
          next[(y * w + x) * 2 + 1] = (uv[1] * h) / last.h;
        }
      }
    }
    flow = next;
    last = { w, h };
    const wa = new Float32Array(n * 3);
    const wb = new Float32Array(n * 3);
    const [jxx, jxy, jyy, jx, jy] = Array.from({ length: 5 }, () => new Float32Array(n));
    for (let warp = 0; warp < 6; warp++) {
      for (let y = 0; y < h; y++) {
        for (let x = 0; x < w; x++) {
          const i = y * w + x;
          const u = flow[i * 2] / 2;
          const v = flow[i * 2 + 1] / 2;
          sample(A, w, h, 3, x - u, y - v, pa);
          sample(B, w, h, 3, x + u, y + v, pb);
          wa.set(pa, i * 3);
          wb.set(pb, i * 3);
        }
      }
      for (let y = 0; y < h; y++) {
        for (let x = 0; x < w; x++) {
          const i = y * w + x;
          const l = y * w + Math.max(0, x - 1);
          const r = y * w + Math.min(w - 1, x + 1);
          const t = Math.max(0, y - 1) * w + x;
          const d = Math.min(h - 1, y + 1) * w + x;
          let [xx, xy, yy, xt, yt, e] = [0, 0, 0, 0, 0, 0];
          for (let c = 0; c < 3; c++) {
            const gx = (wa[r * 3 + c] - wa[l * 3 + c] + wb[r * 3 + c] - wb[l * 3 + c]) / 4;
            const gy = (wa[d * 3 + c] - wa[t * 3 + c] + wb[d * 3 + c] - wb[t * 3 + c]) / 4;
            const gt = wb[i * 3 + c] - wa[i * 3 + c];
            xx += gx * gx; xy += gx * gy; yy += gy * gy; xt += gx * gt; yt += gy * gt; e += gt * gt;
          }
          const trust = 1 / Math.sqrt(e + 0.004); // Abaikan bagian tertutup
          // Suku konstan dari arah sekarang
          jxx[i] = xx * trust; jxy[i] = xy * trust; jyy[i] = yy * trust;
          jx[i] = (xt - xx * flow[i * 2] - xy * flow[i * 2 + 1]) * trust;
          jy[i] = (yt - xy * flow[i * 2] - yy * flow[i * 2 + 1]) * trust;
        }
      }
      for (let turn = 0; turn < 30; turn++) {
        for (let y = 0; y < h; y++) {
          for (let x = 0; x < w; x++) {
            const i = y * w + x;
            const l = y * w + Math.max(0, x - 1);
            const r = y * w + Math.min(w - 1, x + 1);
            const t = Math.max(0, y - 1) * w + x;
            const d = Math.min(h - 1, y + 1) * w + x;
            const mu = (flow[l * 2] + flow[r * 2] + flow[t * 2] + flow[d * 2]) / 4;
            const mv = (flow[l * 2 + 1] + flow[r * 2 + 1] + flow[t * 2 + 1] + flow[d * 2 + 1]) / 4;
            const p = jxx[i] + smooth;
            const q = jyy[i] + smooth;
            const det = p * q - jxy[i] * jxy[i];
            const ru = smooth * mu - jx[i];
            const rv = smooth * mv - jy[i];
            const nu = (q * ru - jxy[i] * rv) / det;
            const nv = (p * rv - jxy[i] * ru) / det;
            flow[i * 2] += 1.7 * (nu - flow[i * 2]);
            flow[i * 2 + 1] += 1.7 * (nv - flow[i * 2 + 1]);
          }
        }
      }
    }
  }
  for (let i = 0; i < flow.length; i += 2) {
    flow[i] /= FLOW_W;
    flow[i + 1] /= FLOW_H;
  }
  return flow;
}
