// Intro "Menyongsong": an airliner already in the air climbs straight at the viewer, then a cloud burst opens onto the page.
// Pure scene logic, no DOM.
// frame(t, w, h, tier) returns a list of passes that a tiny executor draws.
// The browser (intro.js) and the proof renderer (tools/replay.py) run the same passes.

export const T_HIT = 0.9;
export const PHOTO_REVEAL_AT = 1.06;
export const DURATION = 1.5;

// ---------- small math ----------
const clamp = (x, a, b) => Math.min(b, Math.max(a, x));
const lerp = (a, b, t) => a + (b - a) * t;
const smooth = (a, b, x) => { const t = clamp((x - a) / (b - a), 0, 1); return t * t * (3 - 2 * t); };
const easeOutCubic = (t) => 1 - Math.pow(1 - clamp(t, 0, 1), 3);
const easeInCubic = (t) => Math.pow(clamp(t, 0, 1), 3);
const v3 = (x, y, z) => [x, y, z];
const add = (a, b) => [a[0] + b[0], a[1] + b[1], a[2] + b[2]];
const sub = (a, b) => [a[0] - b[0], a[1] - b[1], a[2] - b[2]];
const scl = (a, s) => [a[0] * s, a[1] * s, a[2] * s];
const dot = (a, b) => a[0] * b[0] + a[1] * b[1] + a[2] * b[2];
const cross = (a, b) => [a[1] * b[2] - a[2] * b[1], a[2] * b[0] - a[0] * b[2], a[0] * b[1] - a[1] * b[0]];
const norm = (a) => { const l = Math.hypot(a[0], a[1], a[2]) || 1; return [a[0] / l, a[1] / l, a[2] / l]; };
const rad = (d) => (d * Math.PI) / 180;

function mulberry32(seed) {
  return function () {
    seed |= 0; seed = (seed + 0x6d2b79f5) | 0;
    let t = Math.imul(seed ^ (seed >>> 15), 1 | seed);
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}

// column-major 4x4
function m4mul(a, b) {
  const o = new Array(16);
  for (let c = 0; c < 4; c++) for (let r = 0; r < 4; r++) {
    o[c * 4 + r] = a[r] * b[c * 4] + a[4 + r] * b[c * 4 + 1] + a[8 + r] * b[c * 4 + 2] + a[12 + r] * b[c * 4 + 3];
  }
  return o;
}
function perspective(fovy, aspect, n, f) {
  const t = 1 / Math.tan(fovy / 2);
  return [t / aspect, 0, 0, 0, 0, t, 0, 0, 0, 0, (f + n) / (n - f), -1, 0, 0, (2 * f * n) / (n - f), 0];
}
function viewFromBasis(e, r, u, f) {
  return [r[0], u[0], -f[0], 0, r[1], u[1], -f[1], 0, r[2], u[2], -f[2], 0, -dot(r, e), -dot(u, e), dot(f, e), 1];
}
function modelMatrix(pos, pitch, roll) {
  // vertex -> roll about Z (nose axis) -> pitch nose up -> translate
  const a = -pitch, ca = Math.cos(a), sa = Math.sin(a);
  const cr = Math.cos(roll), sr = Math.sin(roll);
  const Rx = [1, 0, 0, 0, 0, ca, sa, 0, 0, -sa, ca, 0, 0, 0, 0, 1];
  const Rz = [cr, sr, 0, 0, -sr, cr, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1];
  const T = [1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0, pos[0], pos[1], pos[2], 1];
  return m4mul(T, m4mul(Rx, Rz));
}
function xform(m, p, w = 1) {
  return [m[0] * p[0] + m[4] * p[1] + m[8] * p[2] + m[12] * w, m[1] * p[0] + m[5] * p[1] + m[9] * p[2] + m[13] * w, m[2] * p[0] + m[6] * p[1] + m[10] * p[2] + m[14] * w, m[3] * p[0] + m[7] * p[1] + m[11] * p[2] + m[15] * w];
}

function hermite(keys, t) {
  // keys: [t, value, slope]
  if (t <= keys[0][0]) return keys[0][1] + keys[0][2] * (t - keys[0][0]);
  const last = keys[keys.length - 1];
  if (t >= last[0]) return last[1] + last[2] * (t - last[0]);
  let i = 0;
  while (t > keys[i + 1][0]) i++;
  const [t0, p0, m0] = keys[i], [t1, p1, m1] = keys[i + 1];
  const h = t1 - t0, s = (t - t0) / h, s2 = s * s, s3 = s2 * s;
  return (2 * s3 - 3 * s2 + 1) * p0 + (s3 - 2 * s2 + s) * h * m0 + (-2 * s3 + 3 * s2) * p1 + (s3 - s2) * h * m1;
}

// ---------- the aircraft (procedural, model space: nose +Z, up +Y, metres) ----------
// materials: 0 fuselage, 1 wing, 2 fin, 3 nacelle, 4 dark, 5 metal, 6 tailplane
export function buildPlane({ gear = false } = {}) {
  const P = [], N = [], M = [], I = [];
  const vert = (p, m) => { P.push(p[0], p[1], p[2]); N.push(0, 0, 0); M.push(m); return P.length / 3 - 1; };
  const quad = (a, b, c, d) => { I.push(a, b, c, a, c, d); };

  function lathe(stations, seg, mat, xf, capEnd) {
    // stations: [z, r, cy]; ring around Z axis, xf maps local -> model
    const base = P.length / 3;
    for (const [z, r, cy] of stations) {
      for (let k = 0; k < seg; k++) {
        const a = (k / seg) * Math.PI * 2;
        vert(xf([Math.cos(a) * r, cy + Math.sin(a) * r, z]), typeof mat === 'function' ? mat(z) : mat);
      }
    }
    for (let s = 0; s < stations.length - 1; s++) for (let k = 0; k < seg; k++) {
      const k2 = (k + 1) % seg;
      quad(base + s * seg + k, base + s * seg + k2, base + (s + 1) * seg + k2, base + (s + 1) * seg + k);
    }
    if (capEnd) {
      const [z, , cy] = stations[stations.length - 1];
      const c = vert(xf([0, cy, z]), capEnd);
      const ring = base + (stations.length - 1) * seg;
      for (let k = 0; k < seg; k++) I.push(ring + k, ring + ((k + 1) % seg), c);
    }
  }

  // fuselage, 38 m
  const fus = [];
  for (let i = 0; i <= 56; i++) {
    const z = -19 + (38 * i) / 56;
    let r = 2.0, cy = 0;
    if (z > 13.2) { const s = (19 - z) / 5.8; r = 2.0 * Math.sqrt(Math.max(0, 1 - (1 - s) * (1 - s))); cy = -0.42 * Math.pow((z - 13.2) / 5.8, 2); }
    else if (z < -8.5) { const s = (z + 19) / 10.5; r = 2.0 * (0.16 + 0.84 * Math.sqrt(Math.sin(s * Math.PI / 2))); cy = 1.25 * Math.pow(1 - s, 1.4); }
    fus.push([z, r, cy]);
  }
  lathe(fus, 32, 0, (p) => p, 0);

  function surface(o) {
    const { root, tip, cr, ct, th, axis, mat, ns = 10, nc = 14 } = o;
    const af = (c) => 5 * (0.2969 * Math.sqrt(c) - 0.126 * c - 0.3516 * c * c + 0.2843 * c * c * c - 0.1036 * c * c * c * c);
    for (const side of [1, -1]) {
      const base = P.length / 3;
      for (let i = 0; i <= ns; i++) {
        const s = i / ns;
        const le = [lerp(root[0], tip[0], s), lerp(root[1], tip[1], s), lerp(root[2], tip[2], s)];
        const ch = lerp(cr, ct, s);
        for (let j = 0; j <= nc; j++) {
          const c = Math.pow(j / nc, 1.6);
          const t = th * ch * af(c) * (side > 0 ? 0.5 : 0.32);
          const p = [le[0], le[1], le[2] - c * ch];
          if (axis === 'x') p[1] += side * t; else p[0] += side * t;
          vert(p, mat);
        }
      }
      for (let i = 0; i < ns; i++) for (let j = 0; j < nc; j++) {
        const a = base + i * (nc + 1) + j, b = a + 1, c2 = a + nc + 1 + 1, d = a + nc + 1;
        if (side > 0) quad(a, b, c2, d); else quad(a, d, c2, b);
      }
    }
  }
  const mirror = (o) => ({ ...o, root: [-o.root[0], o.root[1], o.root[2]], tip: [-o.tip[0], o.tip[1], o.tip[2]] });
  const wing = { root: [1.6, -0.95, 5.2], tip: [17.6, 0.45, -3.8], cr: 6.8, ct: 1.6, th: 0.13, axis: 'x', mat: 1, ns: 12, nc: 16 };
  surface(wing); surface(mirror(wing));
  const winglet = { root: [17.55, 0.42, -3.7], tip: [17.75, 2.6, -5.3], cr: 1.6, ct: 0.6, th: 0.1, axis: 'y', mat: 2, ns: 3, nc: 6 };
  surface(winglet); surface(mirror(winglet));
  const stab = { root: [0.6, 0.95, -13.2], tip: [6.8, 1.45, -17.0], cr: 4.3, ct: 1.4, th: 0.1, axis: 'x', mat: 6, ns: 6, nc: 10 };
  surface(stab); surface(mirror(stab));
  surface({ root: [0, 1.6, -10.9], tip: [0, 8.7, -16.9], cr: 6.6, ct: 2.2, th: 0.11, axis: 'y', mat: 2, ns: 8, nc: 12 });

  // engines
  for (const sx of [1, -1]) {
    const cx = 5.7 * sx, cyy = -1.75;
    const xf = (p) => [p[0] + cx, p[1] + cyy, p[2]];
    lathe([[5.6, 1.0, 0], [5.45, 1.12, 0], [4.8, 1.2, 0], [3.2, 1.16, 0], [1.6, 0.92, 0], [0.9, 0.72, 0]], 28, (z) => (z > 5.3 ? 5 : 3), xf, 0);
    // inlet face (dark) and spinner
    lathe([[5.3, 1.0, 0], [5.3, 0.25, 0]], 28, 4, xf, 0);
    lathe([[5.32, 0.32, 0], [5.6, 0.18, 0], [5.75, 0.02, 0]], 12, 5, xf, 0);
    lathe([[0.95, 0.7, 0], [0.7, 0.42, 0]], 20, 4, xf, 4);
    surface({ root: [cx, -0.82, 3.6], tip: [cx, -0.95, 3.4], cr: 3.4, ct: 3.0, th: 0.25, axis: 'y', mat: 3, ns: 1, nc: 6 });
  }

  // landing gear (struts + wheels), only when asked; in flight it is retracted
  if (gear) {
  const box = (c, h, mat) => {
    const base = P.length / 3;
    for (let k = 0; k < 8; k++) vert([c[0] + (k & 1 ? h[0] : -h[0]), c[1] + (k & 2 ? h[1] : -h[1]), c[2] + (k & 4 ? h[2] : -h[2])], mat);
    const f = [[0, 1, 3, 2], [4, 6, 7, 5], [0, 4, 5, 1], [2, 3, 7, 6], [0, 2, 6, 4], [1, 5, 7, 3]];
    for (const q of f) quad(base + q[0], base + q[1], base + q[2], base + q[3]);
  };
  const wheel = (c, r, w) => lathe([[-w, r * 0.6, 0], [-w, r, 0], [w, r, 0], [w, r * 0.6, 0]], 16, 4, (p) => [c[0] + p[2], c[1] + p[1] + 0, c[2] + p[0]], 0);
  box([0, -2.5, 13.2], [0.12, 0.75, 0.12], 5);
  wheel([0.28, -3.15, 13.2], 0.45, 0.16); wheel([-0.28, -3.15, 13.2], 0.45, 0.16);
  for (const sx of [1, -1]) {
    box([2.6 * sx, -2.35, 0.4], [0.16, 0.65, 0.16], 5);
    wheel([2.6 * sx + 0.35, -2.98, 0.4], 0.62, 0.2); wheel([2.6 * sx - 0.35, -2.98, 0.4], 0.62, 0.2);
  }
  }

  // smooth normals
  for (let i = 0; i < I.length; i += 3) {
    const a = I[i] * 3, b = I[i + 1] * 3, c = I[i + 2] * 3;
    const e1 = [P[b] - P[a], P[b + 1] - P[a + 1], P[b + 2] - P[a + 2]];
    const e2 = [P[c] - P[a], P[c + 1] - P[a + 1], P[c + 2] - P[a + 2]];
    const n = cross(e1, e2);
    for (const v of [a, b, c]) { N[v] += n[0]; N[v + 1] += n[1]; N[v + 2] += n[2]; }
  }
  const out = new Float32Array((P.length / 3) * 7);
  for (let v = 0; v < P.length / 3; v++) {
    const n = norm([N[v * 3], N[v * 3 + 1], N[v * 3 + 2]]);
    out.set([P[v * 3], P[v * 3 + 1], P[v * 3 + 2], n[0], n[1], n[2], M[v]], v * 7);
  }
  return { verts: out, index: new Uint16Array(I), count: I.length };
}

// ---------- cloud atlas: 2x2 tiles, R = density, G = how sunlit (top lit) ----------
export function buildCloudAtlas(size = 256) {
  const tile = size / 2, data = new Uint8Array(size * size * 4);
  const rnd = mulberry32(7);
  const n2 = (x, y) => { const s = Math.sin(x * 12.9898 + y * 78.233) * 43758.5453; return s - Math.floor(s); };
  const vnoise = (x, y) => {
    const ix = Math.floor(x), iy = Math.floor(y), fx = x - ix, fy = y - iy;
    const ux = fx * fx * (3 - 2 * fx), uy = fy * fy * (3 - 2 * fy);
    return lerp(lerp(n2(ix, iy), n2(ix + 1, iy), ux), lerp(n2(ix, iy + 1), n2(ix + 1, iy + 1), ux), uy);
  };
  for (let k = 0; k < 4; k++) {
    const blobs = [];
    const count = 34 + k * 4;
    for (let b = 0; b < count; b++) {
      const a = rnd() * Math.PI, rr = Math.sqrt(rnd());
      const x = 0.5 + Math.cos(a) * rr * 0.3 * (k === 3 ? 1.2 : 1);
      const y = 0.58 - Math.sin(a) * rr * 0.22;
      const r = (0.07 + rnd() * 0.11) * (1 - rr * 0.3);
      blobs.push([x, y, r]);
    }
    const dens = (x, y) => {
      let s = 0;
      for (const [bx, by, br] of blobs) { const d2 = ((x - bx) ** 2 + (y - by) ** 2) / (br * br); if (d2 < 1) s += (1 - d2) * (1 - d2); }
      return s;
    };
    const ox = (k % 2) * tile, oy = Math.floor(k / 2) * tile;
    for (let j = 0; j < tile; j++) for (let i = 0; i < tile; i++) {
      const x = (i + 0.5) / tile, y = (j + 0.5) / tile;
      const nz = 0.55 * vnoise(x * 9 + k * 3, y * 9) + 0.3 * vnoise(x * 21, y * 21 + k) + 0.15 * vnoise(x * 43, y * 43);
      let d = dens(x, y);
      d = smooth(0.08, 0.8, d - (1 - nz) * 0.38) * (0.75 + 0.25 * nz);
      // soft edge of the tile so nothing is cut
      const ex = Math.min(x, 1 - x), ey = Math.min(y, 1 - y);
      d *= smooth(0.0, 0.08, Math.min(ex, ey));
      const above = smooth(0.0, 2.2, dens(x, y - 0.05) + dens(x, y - 0.1) + dens(x, y - 0.16) * 0.8);
      const lit = clamp(1.12 - above * 0.55 - Math.max(0, y - 0.58) * 1.6 + (nz - 0.5) * 0.3, 0, 1);
      const p = ((oy + j) * size + ox + i) * 4;
      data[p] = Math.round(d * 255); data[p + 1] = Math.round(lit * 255); data[p + 2] = 0; data[p + 3] = 255;
    }
  }
  return { size, data };
}

// ---------- shaders (GLSL ES 1.00) ----------
const PREC = `#ifdef GL_FRAGMENT_PRECISION_HIGH
precision highp float;
#else
precision mediump float;
#endif
`;
const TONE = `
vec3 tone(vec3 x){ x *= 1.05; vec3 a = x*(2.51*x+0.03); vec3 b = x*(2.43*x+0.59)+0.14; return pow(clamp(a/b,0.0,1.0), vec3(1.0/2.2)); }
`;
const SKY_FN = `
uniform vec3 uSun;
vec3 horizonCol(){ return vec3(1.0, 0.66, 0.42); }
vec3 skyCol(vec3 d){
  float h = clamp(d.y, -0.02, 1.0);
  vec3 zen = vec3(0.045, 0.16, 0.62);
  vec3 mid = vec3(0.20, 0.42, 0.95);
  vec3 c = mix(horizonCol(), vec3(0.85, 0.72, 0.62), smoothstep(0.0, 0.06, h));
  c = mix(c, mid, smoothstep(0.04, 0.30, h));
  c = mix(c, zen, smoothstep(0.25, 0.9, h));
  float s = max(dot(d, uSun), 0.0);
  c += vec3(1.0, 0.62, 0.35) * (pow(s, 10.0) * 0.55 + pow(s, 90.0) * 1.2 + pow(s, 1800.0) * 18.0);
  return c;
}
`;

export const SHADERS = {
  quad: {
    vs: `attribute vec2 aPos; varying vec2 vNdc; void main(){ vNdc = aPos; gl_Position = vec4(aPos, 0.999, 1.0); }`,
    fs: PREC + SKY_FN + TONE + `
varying vec2 vNdc;
uniform vec3 uCam; uniform vec3 uR; uniform vec3 uU; uniform vec3 uF;
uniform vec2 uTan; uniform float uPix; uniform float uDeck; uniform float uDrift;
float hash(vec2 p){ return fract(sin(dot(p, vec2(127.1, 311.7))) * 43758.5453); }
float vnoise(vec2 p){ vec2 i = floor(p); vec2 f = fract(p); vec2 u = f*f*(3.0-2.0*f);
  return mix(mix(hash(i), hash(i+vec2(1.0,0.0)), u.x), mix(hash(i+vec2(0.0,1.0)), hash(i+vec2(1.0,1.0)), u.x), u.y); }
float band(float x, float a, float b, float w){ return smoothstep(a - w, a + w, x) * (1.0 - smoothstep(b - w, b + w, x)); }
void main(){
  vec3 d = normalize(uF + vNdc.x * uTan.x * uR + vNdc.y * uTan.y * uU);
  vec3 col;
  if (d.y > 0.0) {
    col = skyCol(d);
    vec2 sp = d.xz / (d.y + 0.08);
    float ci = smoothstep(0.55, 0.95, vnoise(sp * vec2(1.2, 3.5) + 3.0) * 0.7 + vnoise(sp * 6.0) * 0.3);
    col = mix(col, vec3(1.0, 0.94, 0.88) * 1.05, ci * 0.35 * smoothstep(0.02, 0.15, d.y) * (1.0 - smoothstep(0.5, 0.9, d.y)));
  } else {
    // cloud deck uDeck metres below the camera, drifting with the flight
    float dy = max(-d.y, 0.0025);
    float t = uDeck / dy;
    vec2 p = (uCam.xz + d.xz * t) * 0.0042 + vec2(0.0, uDrift);
    float lod = clamp(t * uPix / dy * 0.0042, 0.0, 4.0);
    float n = 0.0, n2 = 0.0, amp = 0.5, fr = 1.0, wsum = 0.0;
    vec2 so = normalize(uSun.xz) * 0.10;
    for (int i = 0; i < 5; i++) {
      float w = amp * (i == 0 ? 1.0 : 1.0 - smoothstep(0.25, 0.5, lod * fr));
      n += w * vnoise(p * fr + float(i) * 7.1);
      n2 += w * vnoise((p + so) * fr + float(i) * 7.1);
      wsum += w; fr *= 2.03; amp *= 0.52;
    }
    n /= max(wsum, 1e-3); n2 /= max(wsum, 1e-3);
    float bil = smoothstep(0.32, 0.72, n);
    float lit = clamp(0.55 + (n - n2) * 7.0 + bil * 0.35, 0.0, 1.0);
    vec3 cl = mix(vec3(0.42, 0.52, 0.72), vec3(1.0, 0.95, 0.89) * 1.15, lit);
    float gap = smoothstep(0.30, 0.20, n);
    cl = mix(cl, vec3(0.10, 0.30, 0.50), gap * 0.55);
    float haze = max(1.0 - exp(-t * 0.00003), 1.0 - smoothstep(0.0, 0.09, dy));
    col = mix(cl, mix(horizonCol(), vec3(0.95, 0.90, 0.88), 0.55), haze);
  }
  gl_FragColor = vec4(tone(col), 1.0);
}`,
  },
  plane: {
    vs: `attribute vec3 aPos; attribute vec3 aNor; attribute float aMat;
uniform mat4 uVP; uniform mat4 uModel;
varying vec3 vW; varying vec3 vN; varying vec3 vL; varying float vMat;
void main(){ vec4 w = uModel * vec4(aPos, 1.0); vW = w.xyz; vN = (uModel * vec4(aNor, 0.0)).xyz; vL = aPos; vMat = aMat; gl_Position = uVP * w; }`,
    fs: PREC + SKY_FN + TONE + `
varying vec3 vW; varying vec3 vN; varying vec3 vL; varying float vMat;
uniform vec3 uCam;
vec3 lin(vec3 c){ return pow(c, vec3(2.2)); }
void main(){
  vec3 N = normalize(vN);
  vec3 V = normalize(uCam - vW);
  if (dot(N, V) < 0.0) N = -N;
  float m = floor(vMat + 0.5);
  vec3 alb = lin(vec3(0.93, 0.95, 0.97));
  float gloss = 60.0, specK = 0.35, glass = 0.0;
  if (m < 0.5) {
    // livery: lagoon belly + sun-yellow cheatline; windows and cockpit
    float y = vL.y, z = vL.z;
    if (y < -0.95 && z < 17.0) alb = lin(vec3(0.06, 0.55, 0.58));
    else if (y < -0.70 && z < 16.4) alb = lin(vec3(1.0, 0.80, 0.18));
    float win = step(1.0, abs(vL.x)) * step(-12.6, z) * step(z, 12.2)
              * step(0.34, y) * step(y, 0.70) * step(0.30, fract(z / 0.92)) * step(fract(z / 0.92), 0.68);
    float cock = step(15.3, z) * step(z, 16.9) * step(0.42, y) * step(y, 1.05) * step(abs(vL.x), 1.55);
    glass = max(win, cock);
    if (z < -17.2) alb = lin(vec3(0.70, 0.72, 0.75));
  } else if (m < 1.5) { alb = lin(vec3(0.82, 0.85, 0.88)); gloss = 40.0;
  } else if (m < 2.5) {
    alb = lin(vec3(0.05, 0.50, 0.55));
    vec2 q = vec2(vL.z + 14.9, vL.y - 5.1);
    float r = length(q);
    if (r < 1.25) alb = lin(vec3(1.0, 0.80, 0.18));
    else if (r < 1.5) alb = lin(vec3(0.95, 0.96, 0.97));
  } else if (m < 3.5) { alb = lin(vec3(0.92, 0.94, 0.96)); gloss = 80.0;
  } else if (m < 4.5) { alb = lin(vec3(0.03, 0.035, 0.04)); specK = 0.08; gloss = 12.0;
  } else if (m < 5.5) { alb = lin(vec3(0.62, 0.65, 0.68)); gloss = 90.0; specK = 0.7;
  } else { alb = lin(vec3(0.86, 0.88, 0.90)); }
  if (glass > 0.5) { alb = lin(vec3(0.05, 0.07, 0.10)); gloss = 200.0; specK = 1.4; }
  vec3 sunC = vec3(1.0, 0.80, 0.60) * 2.6;
  vec3 hemi = mix(vec3(0.36, 0.34, 0.35), vec3(0.50, 0.60, 0.88), N.y * 0.5 + 0.5);
  float ndl = max(dot(N, uSun), 0.0);
  vec3 H = normalize(uSun + V);
  float spec = pow(max(dot(N, H), 0.0), gloss) * specK * ndl;
  float fr = 0.04 + 0.96 * pow(1.0 - max(dot(N, V), 0.0), 5.0);
  vec3 env = skyCol(reflect(-V, N));
  vec3 col = alb * (hemi * 0.85 + sunC * ndl) + sunC * spec + env * fr * (0.35 + glass * 0.6);
  float dist = length(uCam - vW);
  col = mix(col, mix(horizonCol(), vec3(0.9, 0.88, 0.9), 0.5), 1.0 - exp(-dist * 0.00045));
  gl_FragColor = vec4(tone(col), 1.0);
}`,
  },
  glow: {
    vs: `attribute vec3 aPos; attribute vec2 aUV; attribute vec4 aCol; varying vec2 vUV; varying vec4 vCol;
void main(){ vUV = aUV; vCol = aCol; gl_Position = vec4(aPos, 1.0); }`,
    fs: PREC + `varying vec2 vUV; varying vec4 vCol; uniform float uStreak;
void main(){ float d2 = dot(vUV, vUV);
  float g = exp(-d2 * 6.0) + 0.18 * exp(-d2 * 1.2);
  float s = exp(-abs(vUV.y) * 26.0) * (1.0 - smoothstep(0.2, 1.0, abs(vUV.x)));
  float a = mix(g, s, uStreak) * (1.0 - smoothstep(0.85, 1.0, sqrt(d2) * (1.0 - uStreak)));
  gl_FragColor = vec4(vCol.rgb * vCol.a * a, 0.0); }`,
  },
  img: {
    vs: `attribute vec3 aPos; attribute vec2 aUV; attribute vec4 aCol; varying vec2 vUV; varying vec4 vCol;
void main(){ vUV = aUV; vCol = aCol; gl_Position = vec4(aPos, 1.0); }`,
    fs: PREC + `varying vec2 vUV; varying vec4 vCol; uniform sampler2D uTex;
void main(){ vec4 t = texture2D(uTex, vUV); float a = t.a * vCol.a; gl_FragColor = vec4(t.rgb * vCol.rgb * a, a); }`,
  },
  cloud: {
    vs: `attribute vec3 aPos; attribute vec2 aUV; attribute vec4 aCol; varying vec2 vUV; varying vec4 vCol;
void main(){ vUV = aUV; vCol = aCol; gl_Position = vec4(aPos, 1.0); }`,
    fs: PREC + `varying vec2 vUV; varying vec4 vCol; uniform sampler2D uTex; uniform vec3 uLit; uniform vec3 uShade;
void main(){ vec4 t = texture2D(uTex, vUV); float a = t.r * vCol.a; vec3 c = mix(uShade, uLit, t.g * t.g * (3.0 - 2.0 * t.g)) * vCol.rgb;
  gl_FragColor = vec4(c * a, a); }`,
  },
};

// attribute layouts: [name, size] in float units; all interleaved
export const LAYOUTS = {
  quad: [['aPos', 2]],
  plane: [['aPos', 3], ['aNor', 3], ['aMat', 1]],
  glow: [['aPos', 3], ['aUV', 2], ['aCol', 4]],
  cloud: [['aPos', 3], ['aUV', 2], ['aCol', 4]],
  img: [['aPos', 3], ['aUV', 2], ['aCol', 4]],
};

// ---------- photo intro: a real airliner (cut out of a photo) flies at the lens over a real sky ----------
export const PHOTO_INTRO = true;
export const PLANE_AR = 2603 / 696;   // aspect of the cut-out photo (stored squeezed in a 2048x512 / 1024x256 texture)
export const SKY_AR = 16 / 9;
const NOSE = [0.5, 0.2];               // the point of the photo that ends on the lens (nose cone)
const LIGHTS = [[0.432, 0.551, 1], [0.568, 0.551, 1], [0.473, 0.678, 0.8], [0.527, 0.678, 0.8], [0.5, 0.501, 0.6]];
export function photoState(t, aspect) {
  const u = clamp(t / T_HIT, 0, 1.3);
  // constant closing speed: apparent size grows as 1/distance, so it creeps, then rushes at you
  const z = Math.max(0.008, lerp(1, 0.012, u));
  const base = aspect >= 1 ? 0.2 : 0.2 * Math.min(2.3, 1 / aspect);
  const span = base / z;                       // wingspan as a share of the screen width
  const e = smooth(0, 1, u);
  const fx = lerp(0.465, 0.5, e), fy = lerp(aspect >= 1 ? 0.66 : 0.6, 0.45, e);  // climbs into the middle of the frame
  const roll = lerp(-6, 0, e) + 1.1 * Math.sin(t * 3.3) * (1 - e);
  const near = smooth(0.62, 1.0, u);
  const shake = near * near * 0.011;
  return {
    span, fx: fx + shake * Math.sin(t * 67), fy: fy + shake * Math.cos(t * 53), roll,
    haze: lerp(0.8, 1, smooth(0, 0.45, u)), ghost: near * 0.2,
    skyScale: 1.05 + 0.25 * Math.pow(e, 1.6), skyY: 0.05 * e + shake * 0.6 * Math.sin(t * 41),
    lights: 0.35 + 0.65 * smooth(0.3, 1.0, u),
  };
}
function pushRot(arr, cx, cy, hw, hh, ang, W, H, uv0, uv1, col) {
  // cx, cy, hw, hh in pixels (y down); emits NDC
  const c = Math.cos(ang), s = Math.sin(ang);
  const [u0, v0] = uv0, [u1, v1] = uv1;
  const P = (sx, sy) => { const x = sx * hw, y = sy * hh; const px = cx + x * c - y * s, py = cy + x * s + y * c; return [px / W * 2 - 1, 1 - py / H * 2]; };
  const vtx = [[-1, 1, u0, v1], [1, 1, u1, v1], [1, -1, u1, v0], [-1, 1, u0, v1], [1, -1, u1, v0], [-1, -1, u0, v0]];
  for (const [sx, sy, uu, vv] of vtx) { const [x, y] = P(sx, sy); arr.push(x, y, 0, uu, vv, col[0], col[1], col[2], col[3]); }
}
function photoPasses(t, w, h, passes) {
  const A = w / h, st = photoState(t, A);
  // sky: cover the screen, zoom in slowly, drift down as the view tilts up with the climb
  let uw = 1, vh = 1;
  if (A > SKY_AR) vh = SKY_AR / A; else uw = A / SKY_AR;
  uw /= st.skyScale; vh /= st.skyScale;
  const cu = 0.5, cv = clamp(0.5 - st.skyY, vh / 2, 1 - vh / 2);
  const sky = [];
  pushRot(sky, w / 2, h / 2, w / 2, h / 2, 0, w, h, [cu - uw / 2, cv - vh / 2], [cu + uw / 2, cv + vh / 2], [1, 1, 1, 1]);
  passes.push({ prog: 'img', geom: 'dyn', verts: sky, tex: 'sky', uniforms: { uTex: 0 } });
  // the aircraft
  const pw = st.span * w, ph = pw / PLANE_AR;
  const ang = rad(st.roll);
  const nx = (0.5 - NOSE[0]) * pw, ny = (0.5 - NOSE[1]) * ph;   // centre relative to the nose
  const cx = st.fx * w + nx * Math.cos(ang) - ny * Math.sin(ang);
  const cy = st.fy * h + nx * Math.sin(ang) + ny * Math.cos(ang);
  const v = [];
  pushRot(v, cx, cy, pw / 2, ph / 2, ang, w, h, [0, 0], [1, 1], [1, 1, 1, st.haze]);
  if (st.ghost > 0.01) {
    // a faint, slightly larger copy reads as zoom blur when it rushes in
    const k = 1.035, gx = st.fx * w + (cx - st.fx * w) * k, gy = st.fy * h + (cy - st.fy * h) * k;
    pushRot(v, gx, gy, pw / 2 * k, ph / 2 * k, ang, w, h, [0, 0], [1, 1], [1, 1, 1, st.ghost]);
  }
  passes.push({ prog: 'img', geom: 'dyn', verts: v, blend: 'premul', tex: 'plane', uniforms: { uTex: 0 } });
  // landing lights flare as they face the lens
  const g = [];
  for (const [lu, lv, k] of LIGHTS) {
    const lx = (lu - 0.5) * pw, ly = (lv - 0.5) * ph;
    const px = cx + lx * Math.cos(ang) - ly * Math.sin(ang), py = cy + lx * Math.sin(ang) + ly * Math.cos(ang);
    const r = Math.max(6, pw * 0.022) * (0.8 + 0.2 * Math.sin(t * 9 + lu * 20));
    const X = px / w * 2 - 1, Y = 1 - py / h * 2;
    pushGlow(g, X, Y, 0, r / w * 2, r / h * 2, [1.0, 0.93, 0.8, 0.55 * k * st.lights]);
  }
  passes.push({ prog: 'glow', geom: 'dyn', verts: g, blend: 'add', uniforms: { uStreak: 0 } });
}

// ---------- choreography ----------
const SUN = norm([-0.55, 0.34, -0.76]);
// camera sits in the air at the origin, looking down -Z; the deck of cloud is far below
const START = v3(-40, -95, -780);   // where the aircraft is first seen (centre of the model)
const HIT = v3(0, 5.5, -14);         // passes just over the lens: belly and nose fill the screen
const CAM_SPEED = 26;                 // slow drift forward, for parallax only
function planeState(t) {
  const u = clamp(t / T_HIT, 0, 1.2);
  const k = Math.pow(Math.max(1 - u, 0), 2.0) - Math.max(u - 1, 0) * 0.04;
  const pos = add(HIT, scl(sub(START, HIT), k));
  const dir = norm(sub(HIT, START));
  const climb = Math.atan2(dir[1], Math.hypot(dir[0], dir[2]));
  const pitch = climb + rad(7 + 2 * Math.sin(t * 1.3));
  const roll = rad(11 * (1 - smooth(0.2, 2.6, t)) - 3 + 1.2 * Math.sin(t * 2.1));
  return { pos, pitch, roll };
}

function cameraState(t, aspect) {
  const pl = planeState(t);
  // look a little down at first, then lift as the aircraft climbs at us
  let pitch = rad(lerp(-4.5, 13, smooth(0.15, T_HIT, t)));
  let yaw = rad(lerp(-2.5, 0, smooth(0.0, T_HIT * 0.9, t)));
  const dist = Math.hypot(...pl.pos);
  const sh = Math.pow(clamp(1 - dist / 140, 0, 1), 2) * rad(0.8);
  pitch += sh * (Math.sin(t * 61) * 0.6 + Math.sin(t * 37 + 1.3) * 0.4);
  yaw += sh * Math.sin(t * 53 + 0.7);
  const f = norm([Math.sin(yaw) * Math.cos(pitch), Math.sin(pitch), -Math.cos(yaw) * Math.cos(pitch)]);
  const r = norm(cross(f, [0, 1, 0]));
  const u = cross(r, f);
  const fovBase = aspect < 1 ? 64 : 46;
  const fovy = rad(lerp(fovBase * 0.6, fovBase, smooth(0.05, T_HIT * 0.92, t)));
  return { eye: v3(0, 0, 0), r, u, f, fovy, plane: pl, drift: t * CAM_SPEED };
}

function pushQuad(arr, cx, cy, cz, hx, hy, uv0, uv1, col, flip) {
  const [u0, v0] = uv0, [u1, v1] = uv1;
  const ua = flip ? u1 : u0, ub = flip ? u0 : u1;
  const vtx = [[-1, -1, ua, v1], [1, -1, ub, v1], [1, 1, ub, v0], [-1, -1, ua, v1], [1, 1, ub, v0], [-1, 1, ua, v0]];
  for (const [sx, sy, u, v] of vtx) arr.push(cx + sx * hx, cy + sy * hy, cz, u, v, col[0], col[1], col[2], col[3]);
}
function pushGlow(arr, cx, cy, cz, hx, hy, col) {
  const vtx = [[-1, -1], [1, -1], [1, 1], [-1, -1], [1, 1], [-1, 1]];
  for (const [sx, sy] of vtx) arr.push(cx + sx * hx, cy + sy * hy, cz, sx, sy, col[0], col[1], col[2], col[3]);
}

const CLOUD_SETS = {};
function cloudSet(tier) {
  if (CLOUD_SETS[tier]) return CLOUD_SETS[tier];
  const rnd = mulberry32(tier === 'lite' ? 11 : 23);
  const n = tier === 'lite' ? 12 : 18;
  const air = [];
  for (let i = 0; i < n; i++) {
    // keep the aircraft's own path clear, fill the sides, below and far behind
    const z = -(500 + Math.pow(rnd(), 0.7) * 2000);
    let x = (rnd() - 0.5) * 2 * (0.35 + 0.55 * rnd()) * (-z) * 0.9;
    let y = -(0.10 + rnd() * 0.20) * (-z) - 60;
    if (Math.abs(x) < (-z) * 0.18) x += Math.sign(x || 1) * (-z) * 0.22;
    air.push({ p: v3(x, y, z), size: 40 + rnd() * 70 + (-z) * 0.035, tile: Math.floor(rnd() * 4), flip: rnd() < 0.5 });
  }
  const burst = [];
  const nb = tier === 'lite' ? 10 : 16;
  for (let i = 0; i < nb; i++) {
    const ang = (i / nb) * Math.PI * 2 + rnd() * 0.5;
    burst.push({ ang, sp: 0.6 + rnd() * 0.9, s: 0.45 + rnd() * 0.5, delay: rnd() * 0.12, tile: Math.floor(rnd() * 4), flip: rnd() < 0.5 });
  }
  const part = [];
  const gx = tier === 'lite' ? 3 : 4, gy = tier === 'lite' ? 4 : 3;
  for (let i = 0; i < gx; i++) for (let j = 0; j < gy; j++) {
    part.push({ x: -1 + (2 * (i + 0.5)) / gx + (rnd() - 0.5) * 0.25, y: -1 + (2 * (j + 0.5)) / gy + (rnd() - 0.5) * 0.25, s: 0.85 + rnd() * 0.45, tile: Math.floor(rnd() * 4), flip: rnd() < 0.5, d: 0.8 + rnd() * 0.5 });
  }
  part.sort((a, b) => a.s - b.s);
  return (CLOUD_SETS[tier] = { air, burst, part });
}
const tileUV = (k) => { const u = (k % 2) * 0.5, v = Math.floor(k / 2) * 0.5; return [[u + 0.004, v + 0.004], [u + 0.496, v + 0.496]]; };

export function frame(t, w, h, tier = 'full') {
  const aspect = w / h;
  const passes = [];
  const out = { passes, black: 1 - smooth(0.0, 0.12, t), white: 0, photoScale: 1.12, photoOpacity: 0, done: t >= DURATION };
  const cam = cameraState(t, aspect);
  const P = perspective(cam.fovy, aspect, 0.5, 4000);
  const V = viewFromBasis(cam.eye, cam.r, cam.u, cam.f);
  const VP = m4mul(P, V);
  const tanY = Math.tan(cam.fovy / 2);
  const sun = SUN;
  const revealing = t >= PHOTO_REVEAL_AT;

  if (!revealing) {
    const set = cloudSet(tier);
    if (PHOTO_INTRO) photoPasses(t, w, h, passes);
    else {
    const pl = cam.plane;
    passes.push({ prog: 'quad', geom: 'quad', uniforms: { uCam: [0, 0, -cam.drift], uR: cam.r, uU: cam.u, uF: cam.f, uTan: [tanY * aspect, tanY], uPix: (2 * tanY) / h, uSun: sun, uDeck: 1400, uDrift: 0 } });
    const planeDist = -pl.pos[2];
    // scattered clouds, projected as camera-facing sprites; split around the aircraft for depth
    const far = [], near = [];
    for (const c of set.air) {
      const wp = add(c.p, v3(0, 0, cam.drift));
      const cc = xform(VP, wp);
      if (cc[3] < 2) continue;
      const nx = cc[0] / cc[3], ny = cc[1] / cc[3];
      const hy = (c.size / cc[3]) / tanY, hx = (hy / aspect) * 1.3;
      if (Math.abs(nx) - hx > 1.1 || Math.abs(ny) - hy > 1.1) continue;
      const a = smooth(2900, 2200, cc[3]) * (1 - smooth(260, 120, cc[3]));
      if (a < 0.01) continue;
      (cc[3] > planeDist ? far : near).push({ d: cc[3], nx, ny, hx, hy, a, c });
    }
    const cloudPass = (list) => {
      list.sort((x, y) => y.d - x.d);
      const v = [];
      for (const it of list) { const [uv0, uv1] = tileUV(it.c.tile); pushQuad(v, it.nx, it.ny, 0, it.hx, it.hy, uv0, uv1, [1, 1, 1, it.a * 0.92], it.c.flip); }
      if (v.length) passes.push({ prog: 'cloud', geom: 'dyn', verts: v, blend: 'premul', tex: 'cloud', uniforms: { uTex: 0, uLit: [1.0, 0.96, 0.92], uShade: [0.84, 0.86, 0.92] } });
    };
    cloudPass(far);
    const M = modelMatrix(pl.pos, pl.pitch, pl.roll);
    const clipPlane = xform(VP, pl.pos);
    if (clipPlane[3] > 0.5 && t < T_HIT + 0.08) {
      passes.push({ prog: 'plane', geom: 'plane', depth: true, uniforms: { uVP: VP, uModel: M, uCam: cam.eye, uSun: sun } });
      // lights
      const g = [], s = [];
      const fwd = norm(xform(M, [0, 0, 1], 0).slice(0, 3));
      const blink = (period, phase, len) => (((t + phase) % period) < len ? 1 : 0);
      const lights = [
        { p: [17.4, 0.6, -4.6], c: [1.0, 0.15, 0.1], k: 1.0 },
        { p: [-17.4, 0.6, -4.6], c: [0.2, 1.0, 0.4], k: 1.0 },
        { p: [17.5, 0.6, -5.2], c: [1, 1, 1], k: 3 * blink(1.1, 0.0, 0.07) },
        { p: [-17.5, 0.6, -5.2], c: [1, 1, 1], k: 3 * blink(1.1, 0.0, 0.07) },
        { p: [0, 2.05, -1], c: [1.0, 0.1, 0.05], k: 1.6 * blink(1.25, 0.4, 0.12) },
        { p: [0, -2.05, 2], c: [1.0, 0.1, 0.05], k: 1.6 * blink(1.25, 1.0, 0.12) },
        { p: [2.6, -1.1, 5.4], c: [1.0, 0.93, 0.8], k: 1, land: true },
        { p: [-2.6, -1.1, 5.4], c: [1.0, 0.93, 0.8], k: 1, land: true },
      ];
      for (const L of lights) {
        if (L.k <= 0) continue;
        const wp = xform(M, L.p).slice(0, 3);
        const c = xform(VP, wp);
        if (c[3] <= 0.6) continue;
        const nx = c[0] / c[3], ny = c[1] / c[3], nz = c[2] / c[3] - 0.0015;
        const dist = Math.hypot(...sub(wp, cam.eye));
        const toCam = norm(sub(cam.eye, wp));
        const facing = L.land ? Math.pow(Math.max(dot(fwd, toCam), 0), 4) : 1;
        const scaleD = clamp(160 / dist, 0.55, 1.6) * (Math.min(w, h) / 540);
        const px = (L.land ? 3 + 12 * facing : 4) * scaleD * (L.land ? clamp(160 / dist, 0.6, 1.6) : 1);
        const hy = (px / h) * 2, hx = hy / aspect;
        const a = L.k * (L.land ? 0.3 + 0.9 * facing : 1.0);
        pushGlow(g, nx, ny, nz, hx, hy, [...L.c, a]);
        if (L.land && facing > 0.25) pushGlow(s, nx, ny, nz, hx * 5.0, hy * 0.35, [1.0, 0.85, 0.7, (facing - 0.25) * 0.8]);
      }
      if (g.length) passes.push({ prog: 'glow', geom: 'dyn', verts: g, blend: 'add', depth: 'test', uniforms: { uStreak: 0 } });
      if (s.length) passes.push({ prog: 'glow', geom: 'dyn', verts: s, blend: 'add', uniforms: { uStreak: 1 } });
    }
    cloudPass(near);
    }
    // impact: the nose fills the lens and turns into a burst of cloud that whites out the screen
    const tb = t - (T_HIT - 0.14);
    if (tb > 0 && !PHOTO_INTRO) {
      const v = [];
      for (const b of set.burst) {
        const q = clamp((tb - b.delay * 0.6) / 0.32, 0, 1);
        if (q <= 0) continue;
        const e = easeOutCubic(q);
        const r = e * b.sp * 0.9;
        const s2 = b.s * (0.25 + e * 1.6);
        const [uv0, uv1] = tileUV(b.tile);
        pushQuad(v, Math.cos(b.ang) * r, Math.sin(b.ang) * r * 0.8, 0, (s2 / aspect) * 1.25 * Math.max(1, aspect * 0.8), s2, uv0, uv1, [1, 1, 1, smooth(0, 0.25, q) * 0.97], b.flip);
      }
      if (v.length) passes.push({ prog: 'cloud', geom: 'dyn', verts: v, blend: 'premul', tex: 'cloud', uniforms: { uTex: 0, uLit: [1.0, 1.0, 1.0], uShade: [0.80, 0.85, 0.93] } });
    }
    out.white = PHOTO_INTRO ? smooth(T_HIT - 0.05, T_HIT + 0.15, t) : smooth(T_HIT - 0.02, T_HIT + 0.3, t);
  } else {
    // the clouds part over the island photo
    const r = clamp((t - PHOTO_REVEAL_AT) / (DURATION - PHOTO_REVEAL_AT), 0, 1);
    const e = easeOutCubic(r);
    out.white = 1 - smooth(0.0, 0.32, r);
    out.photoOpacity = 1;
    out.photoScale = lerp(1.12, 1.0, easeOutCubic(r * 1.1));
    const set = cloudSet(tier);
    const v = [];
    for (const p of set.part) {
      const len = Math.hypot(p.x, p.y) || 1;
      const push = 1 + e * 1.9 * p.d;
      const cx = (p.x / len) * len * push + (p.x / len) * e * 0.35;
      const cy = (p.y / len) * len * push + (p.y / len) * e * 0.35;
      const s = p.s * (1 + e * 0.6);
      const a = PHOTO_INTRO ? (1 - smooth(0.0, 0.38, r)) * 0.9 : (1 - smooth(0.25, 0.95, r)) * 0.98;
      if (a < 0.01) continue;
      const [uv0, uv1] = tileUV(p.tile);
      pushQuad(v, cx, cy, 0, (s / aspect) * 1.3, s, uv0, uv1, [1, 1, 1, a], p.flip);
    }
    if (v.length) passes.push({ prog: 'cloud', geom: 'dyn', verts: v, blend: 'premul', tex: 'cloud', clear: [0, 0, 0, 0], uniforms: { uTex: 0, uLit: [1.0, 1.0, 1.0], uShade: PHOTO_INTRO ? [0.95, 0.965, 0.985] : [0.80, 0.86, 0.94] } });
    else passes.push({ clear: [0, 0, 0, 0] });
  }
  return out;
}
