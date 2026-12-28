// Posisi antar frame orbit
const VERTEX = `#version 300 es
in vec2 at;
void main() { gl_Position = vec4(at, 0.0, 1.0); }`;

const FRAGMENT = `#version 300 es
precision highp float;
uniform sampler2D picA, picB;
uniform mat3 toA, toB;
uniform vec2 size;
uniform float t;
uniform vec4 glass; // Kotak buram
out vec4 color;
vec3 pick(sampler2D pic, vec2 uv, bool soft) {
  if (!soft) return textureLod(pic, uv, 0.0).rgb;
  vec2 d = 3.0 / vec2(textureSize(pic, 0));
  vec3 sum = vec3(0.0);
  for (int y = -1; y <= 1; y++) for (int x = -1; x <= 1; x++) sum += textureLod(pic, uv + d * vec2(x, y), 2.0).rgb;
  return sum / 9.0;
}
float inside(vec2 p) { vec2 s = step(vec2(0.0), p) * step(p, vec2(1.0)); return s.x * s.y; }
void main() {
  vec3 p = vec3(gl_FragCoord.x / size.x, 1.0 - gl_FragCoord.y / size.y, 1.0);
  vec3 a = toA * p, b = toB * p;
  vec2 ua = a.xy / a.z, ub = b.xy / b.z;
  float ia = inside(ua), ib = inside(ub);
  float k = smoothstep(0.25, 0.75, t);
  if (ia != ib) k = ib; // Tepi dari satu frame
  bool soft = p.x > glass.x && p.x < glass.z && p.y > glass.y && p.y < glass.w;
  color = vec4(mix(pick(picA, ua, soft), pick(picB, ub, soft), k), 1.0);
}`;

const KEEP = 8; // Tekstur tersimpan

const multiply = (a, b) => a.map((_, i) => {
  const [r, c] = [Math.floor(i / 3) * 3, i % 3];
  return a[r] * b[c] + a[r + 1] * b[c + 3] + a[r + 2] * b[c + 6];
});
const invert = ([a, b, c, d, e, f, g, h, i]) => {
  const m = [e * i - f * h, c * h - b * i, b * f - c * e, f * g - d * i, a * i - c * g, c * d - a * f, d * h - e * g, b * g - a * h, a * e - b * d];
  const det = a * m[0] + b * m[3] + c * m[6];
  return m.map((v) => v / det);
};
const unit = (m) => m.map((v) => v / m[8]);
const ONE = [1, 0, 0, 0, 1, 0, 0, 0, 1];
const between = (a, b, t) => a.map((v, i) => v + (b[i] - v) * t);

/**
 * Penggabung dua frame
 *
 * @param {number[][]} steps gerak frame ke frame berikut
 */
export function createBlend(steps) {
  const canvas = document.createElement('canvas');
  const gl = canvas.getContext('webgl2', { antialias: false, alpha: false });
  if (!gl) return null;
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
  const uniform = Object.fromEntries(['picA', 'picB', 'toA', 'toB', 'size', 't', 'glass'].map((name) => [name, gl.getUniformLocation(program, name)]));
  gl.uniform1i(uniform.picA, 0);
  gl.uniform1i(uniform.picB, 1);

  let lost = false;
  canvas.addEventListener('webglcontextlost', () => { lost = true; });

  const textures = new Map();
  const bind = (slot, picture) => {
    gl.activeTexture(gl.TEXTURE0 + slot);
    let texture = textures.get(picture);
    if (texture) {
      textures.delete(picture); // Segarkan urutan
      gl.bindTexture(gl.TEXTURE_2D, texture);
    } else {
      if (textures.size >= KEEP) {
        const [old, stale] = textures.entries().next().value;
        gl.deleteTexture(stale);
        textures.delete(old);
      }
      texture = gl.createTexture();
      gl.bindTexture(gl.TEXTURE_2D, texture);
      for (const [key, value] of [[gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE], [gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE], [gl.TEXTURE_MIN_FILTER, gl.LINEAR_MIPMAP_NEAREST], [gl.TEXTURE_MAG_FILTER, gl.LINEAR]]) {
        gl.texParameteri(gl.TEXTURE_2D, key, value);
      }
      gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, picture);
      gl.generateMipmap(gl.TEXTURE_2D);
    }
    textures.set(picture, texture);
  };

  const api = {
    canvas,
    /** Gambar di antara dua frame */
    render(width, height, from, gap, a, b, t, glass) {
      if (lost) return null;
      let move = ONE;
      for (let k = 0; k < gap; k++) move = unit(multiply(steps[(from + k) % steps.length], move));
      if (canvas.width !== width || canvas.height !== height) Object.assign(canvas, { width, height });
      gl.viewport(0, 0, width, height);
      bind(0, a);
      bind(1, b);
      gl.uniformMatrix3fv(uniform.toA, true, invert(between(ONE, move, t)));
      gl.uniformMatrix3fv(uniform.toB, true, invert(between(unit(invert(move)), ONE, t)));
      gl.uniform2f(uniform.size, width, height);
      gl.uniform1f(uniform.t, t);
      gl.uniform4fv(uniform.glass, glass ?? [2, 2, 2, 2]);
      gl.drawArrays(gl.TRIANGLES, 0, 3);
      return canvas;
    },
  };
  // Shader siap sebelum scroll
  const [a, b] = [0, 1].map(() => Object.assign(document.createElement('canvas'), { width: 2, height: 2 }));
  for (const c of [a, b]) c.getContext('2d').fillRect(0, 0, 2, 2);
  api.render(16, 16, 0, 1, a, b, 0.5);
  return api;
}
