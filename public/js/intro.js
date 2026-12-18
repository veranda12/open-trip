// Browser executor for the "Lepas Landas" intro. Draws the passes from intro-core.js.
import { buildPlane, buildCloudAtlas, frame, SHADERS, LAYOUTS, DURATION, PHOTO_REVEAL_AT, PHOTO_INTRO } from './intro-core.js';

export function runIntro({ root, photo, onReveal, onDone }) {
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const finish = () => { root.remove(); document.documentElement.classList.remove('intro-on'); onReveal && onReveal(); onDone && onDone(); };
  if (reduce) { finish(); return; }

  const canvas = root.querySelector('canvas');
  const black = root.querySelector('.intro-black');
  const white = root.querySelector('.intro-white');
  const skip = root.querySelector('.intro-skip');
  const lite = window.matchMedia('(pointer: coarse)').matches || Math.min(innerWidth, innerHeight) < 600;
  const tier = lite ? 'lite' : 'full';
  let gl = null;
  try {
    gl = canvas.getContext('webgl', { alpha: true, premultipliedAlpha: true, antialias: !lite, depth: true, stencil: false, powerPreference: 'high-performance', preserveDrawingBuffer: false });
  } catch (e) { gl = null; }
  if (!gl) { cssFallback(); return; }

  // ----- programs -----
  const progs = {};
  try {
    for (const [name, src] of Object.entries(SHADERS)) {
      const p = gl.createProgram();
      for (const [type, code] of [[gl.VERTEX_SHADER, src.vs], [gl.FRAGMENT_SHADER, src.fs]]) {
        const sh = gl.createShader(type);
        gl.shaderSource(sh, code); gl.compileShader(sh);
        if (!gl.getShaderParameter(sh, gl.COMPILE_STATUS)) throw new Error(name + ': ' + gl.getShaderInfoLog(sh));
        gl.attachShader(p, sh);
      }
      LAYOUTS[name].forEach(([a], i) => gl.bindAttribLocation(p, i, a));
      gl.linkProgram(p);
      if (!gl.getProgramParameter(p, gl.LINK_STATUS)) throw new Error(name + ': ' + gl.getProgramInfoLog(p));
      progs[name] = { p, loc: {} };
    }
  } catch (e) { console.warn('[intro] shader', e); cssFallback(); return; }

  // ----- geometry -----
  const plane = buildPlane();
  const mk = (target, data, usage) => { const b = gl.createBuffer(); gl.bindBuffer(target, b); gl.bufferData(target, data, usage || gl.STATIC_DRAW); return b; };
  const quadBuf = mk(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 1, -1, 1, 1, -1, -1, 1, 1, -1, 1]));
  const planeBuf = mk(gl.ARRAY_BUFFER, plane.verts);
  const planeIdx = mk(gl.ELEMENT_ARRAY_BUFFER, plane.index);
  const dynBuf = gl.createBuffer();
  let dynCap = 0;

  // ----- cloud texture (prebaked PNG, computed if it fails to load) -----
  const tex = gl.createTexture();
  gl.bindTexture(gl.TEXTURE_2D, tex);
  gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR);
  gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
  gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
  gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
  gl.pixelStorei(gl.UNPACK_COLORSPACE_CONVERSION_WEBGL, gl.NONE);
  gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, 1, 1, 0, gl.RGBA, gl.UNSIGNED_BYTE, new Uint8Array([0, 0, 0, 0]));
  const atlasImg = new Image();
  atlasImg.onload = () => { gl.bindTexture(gl.TEXTURE_2D, tex); gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, atlasImg); };
  atlasImg.onerror = () => { const a = buildCloudAtlas(256); gl.bindTexture(gl.TEXTURE_2D, tex); gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, a.size, a.size, 0, gl.RGBA, gl.UNSIGNED_BYTE, a.data); };
  atlasImg.src = 'img/cloud-atlas.png';

  // ----- photo textures: the real sky and the cut-out airliner -----
  const textures = { cloud: tex };
  let pending = 0, failed = false;
  function loadTex(name, src, mips) {
    const tx = gl.createTexture();
    gl.bindTexture(gl.TEXTURE_2D, tx);
    gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, 1, 1, 0, gl.RGBA, gl.UNSIGNED_BYTE, new Uint8Array([0, 0, 0, 0]));
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
    textures[name] = tx;
    pending++;
    const im = new Image();
    im.decoding = 'async';
    im.onload = () => {
      gl.bindTexture(gl.TEXTURE_2D, tx);
      gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, im);
      if (mips) { gl.generateMipmap(gl.TEXTURE_2D); gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR_MIPMAP_LINEAR); }
      pending--;
    };
    im.onerror = () => { failed = true; };
    im.src = src;
  }
  if (PHOTO_INTRO) {
    loadTex('sky', 'img/sky-plate.jpg', false);
    loadTex('plane', lite ? 'img/plane-front-1024.webp' : 'img/plane-front-2048.webp', true);
  }

  // ----- size -----
  let scale = lite ? Math.min(devicePixelRatio || 1, 1.5) : Math.min(devicePixelRatio || 1, 1.6);
  const maxPx = lite ? 900000 : 2300000;
  function resize() {
    const w = innerWidth, h = innerHeight;
    let s = scale;
    if (w * h * s * s > maxPx) s = Math.sqrt(maxPx / (w * h));
    const cw = Math.round(w * s), ch = Math.round(h * s);
    if (canvas.width !== cw || canvas.height !== ch) { canvas.width = cw; canvas.height = ch; }
  }
  resize();
  addEventListener('resize', resize);

  function layout(name) {
    const L = LAYOUTS[name]; const stride = L.reduce((s, [, n]) => s + n, 0) * 4; let off = 0;
    L.forEach(([, n], i) => { gl.enableVertexAttribArray(i); gl.vertexAttribPointer(i, n, gl.FLOAT, false, stride, off); off += n * 4; });
    return L.length;
  }
  function uniforms(pr, u) {
    for (const k in u) {
      let loc = pr.loc[k];
      if (loc === undefined) loc = pr.loc[k] = gl.getUniformLocation(pr.p, k);
      if (loc === null) continue;
      const v = u[k];
      if (k.startsWith('uTex')) { gl.uniform1i(loc, v); continue; }
      if (typeof v === 'number') gl.uniform1f(loc, v);
      else if (v.length === 2) gl.uniform2fv(loc, v);
      else if (v.length === 3) gl.uniform3fv(loc, v);
      else if (v.length === 4) gl.uniform4fv(loc, v);
      else if (v.length === 16) gl.uniformMatrix4fv(loc, false, v);
    }
  }
  function draw(passes) {
    gl.viewport(0, 0, canvas.width, canvas.height);
    gl.depthMask(true);
    gl.clearColor(0, 0, 0, 0);
    gl.clear(gl.COLOR_BUFFER_BIT | gl.DEPTH_BUFFER_BIT);
    for (const ps of passes) {
      if (!ps.prog) continue;
      const pr = progs[ps.prog];
      gl.useProgram(pr.p);
      uniforms(pr, ps.uniforms);
      if (ps.depth === true) { gl.enable(gl.DEPTH_TEST); gl.depthMask(true); }
      else if (ps.depth === 'test') { gl.enable(gl.DEPTH_TEST); gl.depthMask(false); }
      else { gl.disable(gl.DEPTH_TEST); gl.depthMask(false); }
      if (ps.blend === 'add') { gl.enable(gl.BLEND); gl.blendFunc(gl.ONE, gl.ONE); }
      else if (ps.blend === 'premul') { gl.enable(gl.BLEND); gl.blendFunc(gl.ONE, gl.ONE_MINUS_SRC_ALPHA); }
      else gl.disable(gl.BLEND);
      if (ps.tex) { gl.activeTexture(gl.TEXTURE0); gl.bindTexture(gl.TEXTURE_2D, textures[ps.tex] || tex); }
      let n;
      if (ps.geom === 'quad') { gl.bindBuffer(gl.ARRAY_BUFFER, quadBuf); n = layout('quad'); gl.drawArrays(gl.TRIANGLES, 0, 6); }
      else if (ps.geom === 'plane') { gl.bindBuffer(gl.ARRAY_BUFFER, planeBuf); gl.bindBuffer(gl.ELEMENT_ARRAY_BUFFER, planeIdx); n = layout('plane'); gl.drawElements(gl.TRIANGLES, plane.count, gl.UNSIGNED_SHORT, 0); }
      else {
        const data = new Float32Array(ps.verts);
        gl.bindBuffer(gl.ARRAY_BUFFER, dynBuf);
        if (data.byteLength > dynCap) { dynCap = data.byteLength * 2; gl.bufferData(gl.ARRAY_BUFFER, dynCap, gl.DYNAMIC_DRAW); }
        gl.bufferSubData(gl.ARRAY_BUFFER, 0, data);
        n = layout(ps.prog); gl.drawArrays(gl.TRIANGLES, 0, data.length / 9);
      }
      for (let i = 0; i < n; i++) gl.disableVertexAttribArray(i);
    }
  }

  // ----- clock -----
  let start = 0, offset = 0, raf = 0, revealed = false, ended = false;
  let hold = false, holdSince = 0;
  const photoReady = () => photo.complete && photo.naturalWidth > 0;
  let slow = 0, frames = 0, lastNow = 0;

  let waitFrom = 0;
  function tick(now) {
    // hold on the dark screen until the photos are on the GPU (at most 3 s, then a plain fade)
    if (pending > 0 || failed) {
      if (!waitFrom) waitFrom = now;
      if (failed || now - waitFrom > 3000) { cancelAnimationFrame(raf); cssFallback(); return; }
      raf = requestAnimationFrame(tick); return;
    }
    if (!start) start = now;
    let t = (now - start) / 1000 + offset;
    // wait in the white if the island photo is not ready yet (max 4 s)
    if (t >= PHOTO_REVEAL_AT && !revealed && !photoReady()) {
      if (!hold) { hold = true; holdSince = now; }
      if (now - holdSince < 4000) { offset -= (now - (lastNow || now)) / 1000; t = PHOTO_REVEAL_AT - 0.001; }
    }
    // drop resolution once if the device struggles
    if (lastNow) { const dt = now - lastNow; frames++; if (dt > 26) slow++; if (frames === 24 && slow > 8 && scale > 0.8) { scale *= 0.72; resize(); } }
    lastNow = now;
    const f = frame(t, canvas.width, canvas.height, tier);
    draw(f.passes);
    black.style.opacity = f.black.toFixed(3);
    white.style.opacity = f.white.toFixed(3);
    if (f.photoOpacity > 0) {
      if (!revealed) { revealed = true; root.classList.add('is-revealing'); onReveal && onReveal(); }
      photo.style.transform = `scale(${f.photoScale.toFixed(4)})`;
    }
    if (f.done) return end();
    raf = requestAnimationFrame(tick);
  }
  function end() {
    if (ended) return; ended = true;
    cancelAnimationFrame(raf);
    photo.style.transform = '';
    removeEventListener('resize', resize);
    const ext = gl.getExtension('WEBGL_lose_context');
    root.classList.add('is-gone');
    setTimeout(() => { ext && ext.loseContext(); root.remove(); }, 450);
    document.documentElement.classList.remove('intro-on');
    if (!revealed) onReveal && onReveal();
    onDone && onDone();
  }
  skip.addEventListener('click', () => {
    const now = performance.now();
    const t = start ? (now - start) / 1000 + offset : 0;
    if (t < PHOTO_REVEAL_AT - 0.35) offset += PHOTO_REVEAL_AT - 0.35 - t;
  });
  document.documentElement.classList.add('intro-on');
  setTimeout(() => skip.classList.add('is-on'), 2500);
  raf = requestAnimationFrame(tick);

  function cssFallback() {
    // no WebGL: a short white-out and the island fades in
    root.classList.add('is-fallback');
    white.style.opacity = '1'; black.style.opacity = '0';
    requestAnimationFrame(() => { white.style.transition = 'opacity 1.1s ease'; white.style.opacity = '0'; onReveal && onReveal(); });
    setTimeout(() => { root.remove(); document.documentElement.classList.remove('intro-on'); onDone && onDone(); }, 1200);
  }
}
export { DURATION };
