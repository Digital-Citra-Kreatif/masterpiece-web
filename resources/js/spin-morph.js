// Gambar antara tanpa pudar
import { FLOW_H, FLOW_W } from './spin-flow.js';
import workerUrl from './spin-flow-worker.js?worker&url';

const VERTEX = `#version 300 es
in vec2 at;
void main() { gl_Position = vec4(at, 0.0, 1.0); }`;

const FRAGMENT = `#version 300 es
precision highp float;
uniform sampler2D picA, picB, flow;
uniform vec4 boxA, boxB, goal;
uniform vec2 size;
uniform float t;
out vec4 color;
void main() {
  vec2 p = vec2(gl_FragCoord.x, size.y - gl_FragCoord.y);
  vec2 u = (p - goal.xy) / goal.zw;
  vec2 f = texture(flow, u).xy;
  vec4 a = texture(picA, boxA.xy + (u - f * t) * boxA.zw, -0.7);
  vec4 b = texture(picB, boxB.xy + (u + f * (1.0 - t)) * boxB.zw, -0.7);
  color = mix(a, b, smoothstep(0.42, 0.58, t));
}`;

const KEEP = 8; // Tekstur tersimpan

// Worker lewat blob, aman lintas asal
const openWorker = () => {
  const source = `import ${JSON.stringify(new URL(workerUrl, import.meta.url).href)};`;
  return new Worker(URL.createObjectURL(new Blob([source], { type: 'text/javascript' })), { type: 'module' });
};

/**
 * Penggerak antar gambar
 *
 * @param {() => void} onReady
 */
export function createMorph(onReady) {
  const glCanvas = document.createElement('canvas');
  const gl = glCanvas.getContext('webgl2', { antialias: false });
  if (!gl) return null;
  let worker;
  try {
    worker = openWorker();
  } catch {
    return null;
  }

  const program = gl.createProgram();
  for (const [type, source] of [[gl.VERTEX_SHADER, VERTEX], [gl.FRAGMENT_SHADER, FRAGMENT]]) {
    const shader = gl.createShader(type);
    gl.shaderSource(shader, source);
    gl.compileShader(shader);
    gl.attachShader(program, shader);
  }
  gl.linkProgram(program);
  if (!gl.getProgramParameter(program, gl.LINK_STATUS)) return null;
  gl.useProgram(program);
  gl.bindBuffer(gl.ARRAY_BUFFER, gl.createBuffer());
  gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), gl.STATIC_DRAW);
  const at = gl.getAttribLocation(program, 'at');
  gl.enableVertexAttribArray(at);
  gl.vertexAttribPointer(at, 2, gl.FLOAT, false, 0, 0);
  const uniform = Object.fromEntries(['picA', 'picB', 'flow', 'boxA', 'boxB', 'goal', 'size', 't'].map((name) => [name, gl.getUniformLocation(program, name)]));
  gl.uniform1i(uniform.picA, 0);
  gl.uniform1i(uniform.picB, 1);
  gl.uniform1i(uniform.flow, 2);

  const texture = (mip) => {
    const tex = gl.createTexture();
    gl.bindTexture(gl.TEXTURE_2D, tex);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, mip ? gl.LINEAR_MIPMAP_LINEAR : gl.LINEAR);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
    return tex;
  };
  const pictures = new Map();
  const bindPicture = (unit, img) => {
    gl.activeTexture(gl.TEXTURE0 + unit);
    let tex = pictures.get(img);
    if (tex) {
      pictures.delete(img); // Segarkan urutan
      gl.bindTexture(gl.TEXTURE_2D, tex);
    } else {
      if (pictures.size >= KEEP) {
        const [old, stale] = pictures.entries().next().value;
        gl.deleteTexture(stale);
        pictures.delete(old);
      }
      tex = texture(true);
      gl.pixelStorei(gl.UNPACK_PREMULTIPLY_ALPHA_WEBGL, true);
      gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, img);
      gl.pixelStorei(gl.UNPACK_PREMULTIPLY_ALPHA_WEBGL, false);
      gl.generateMipmap(gl.TEXTURE_2D);
    }
    pictures.set(img, tex);
  };
  gl.activeTexture(gl.TEXTURE2);
  const flowTexture = texture(false);
  let shownFlow = null;

  // Contoh kecil gambar
  const tiny = document.createElement('canvas');
  Object.assign(tiny, { width: FLOW_W, height: FLOW_H });
  const pen = tiny.getContext('2d', { willReadFrequently: true });
  const grid = (img, box) => {
    const { naturalWidth: w, naturalHeight: h } = img;
    pen.clearRect(0, 0, FLOW_W, FLOW_H);
    pen.drawImage(img, box.x * w, box.y * h, box.w * w, box.h * h, 0, 0, FLOW_W, FLOW_H);
    const px = pen.getImageData(0, 0, FLOW_W, FLOW_H).data;
    const out = new Float32Array(FLOW_W * FLOW_H * 3);
    for (let i = 0; i < FLOW_W * FLOW_H; i++) for (let c = 0; c < 3; c++) out[i * 3 + c] = px[i * 4 + c] / 255;
    return out;
  };

  const flows = new Map();
  let busy = false;
  let lost = false;
  worker.onmessage = ({ data }) => {
    flows.set(data.key, data.flow);
    busy = false;
    onReady();
  };
  worker.onerror = () => { lost = true; };
  glCanvas.addEventListener('webglcontextlost', () => { lost = true; });
  const keyOf = (a, b) => `${a.src}|${b.src}`;

  return {
    get busy() { return busy || lost; },
    has: (a, b) => flows.has(keyOf(a, b)),
    /** Siapkan satu pasang */
    prepare(a, b, boxA, boxB) {
      if (busy || lost || flows.has(keyOf(a, b))) return;
      busy = true;
      const [ga, gb] = [grid(a, boxA), grid(b, boxB)];
      worker.postMessage({ key: keyOf(a, b), a: ga, b: gb }, [ga.buffer, gb.buffer]);
    },
    /** Gambar posisi antara */
    render(width, height, a, b, boxA, boxB, goal, t) {
      const flow = flows.get(keyOf(a, b));
      if (!flow || lost) return null;
      if (glCanvas.width !== width || glCanvas.height !== height) Object.assign(glCanvas, { width, height });
      gl.viewport(0, 0, width, height);
      bindPicture(0, a);
      bindPicture(1, b);
      gl.activeTexture(gl.TEXTURE2);
      gl.bindTexture(gl.TEXTURE_2D, flowTexture);
      if (shownFlow !== flow) {
        shownFlow = flow;
        gl.texImage2D(gl.TEXTURE_2D, 0, gl.RG16F, FLOW_W, FLOW_H, 0, gl.RG, gl.FLOAT, flow);
      }
      gl.uniform4f(uniform.boxA, boxA.x, boxA.y, boxA.w, boxA.h);
      gl.uniform4f(uniform.boxB, boxB.x, boxB.y, boxB.w, boxB.h);
      gl.uniform4f(uniform.goal, goal.x, goal.y, goal.w, goal.h);
      gl.uniform2f(uniform.size, width, height);
      gl.uniform1f(uniform.t, t);
      gl.drawArrays(gl.TRIANGLES, 0, 3);
      return glCanvas;
    },
  };
}
