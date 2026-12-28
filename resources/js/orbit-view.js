// Frame orbit langsung dari GPU
const VERTEX = `#version 300 es
in vec2 at;
void main() { gl_Position = vec4(at, 0.0, 1.0); }`;

const FRAGMENT = `#version 300 es
precision highp float;
uniform sampler2D pic;
uniform vec2 size;
uniform vec4 glass; // Kotak buram
out vec4 color;
void main() {
  vec2 p = vec2(gl_FragCoord.x / size.x, 1.0 - gl_FragCoord.y / size.y);
  if (p.x < glass.x || p.x > glass.z || p.y < glass.y || p.y > glass.w) {
    color = vec4(textureLod(pic, p, 0.0).rgb, 1.0);
    return;
  }
  vec2 px = 1.0 / vec2(textureSize(pic, 0));
  float spread = 0.0031 / px.x;
  vec3 sum = vec3(0.0);
  for (int y = -1; y <= 1; y++) for (int x = -1; x <= 1; x++) sum += textureLod(pic, p + spread * px * vec2(x, y), log2(max(spread, 1.0)) + 0.4).rgb;
  color = vec4(sum / 9.0, 1.0);
}`;

const KEEP = 6; // Tekstur tersimpan
const NO_GLASS = [2, 2, 2, 2];

/** Layar GPU, null bila tidak didukung */
export function createView() {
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
  const uniform = Object.fromEntries(['size', 'glass'].map((name) => [name, gl.getUniformLocation(program, name)]));

  let lost = false;
  canvas.addEventListener('webglcontextlost', () => { lost = true; });

  const textures = new Map();
  const bind = (picture) => {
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

  const view = {
    canvas,
    /** Tampilkan satu frame */
    show(picture, width, height, glass) {
      if (lost) return false;
      if (canvas.width !== width || canvas.height !== height) Object.assign(canvas, { width, height });
      gl.viewport(0, 0, width, height);
      bind(picture);
      gl.uniform2f(uniform.size, width, height);
      gl.uniform4fv(uniform.glass, glass ?? NO_GLASS);
      gl.drawArrays(gl.TRIANGLES, 0, 3);
      return true;
    },
  };
  // Shader siap sebelum scroll
  const dot = Object.assign(document.createElement('canvas'), { width: 2, height: 2 });
  dot.getContext('2d').fillRect(0, 0, 2, 2);
  view.show(dot, 16, 16);
  return view;
}
