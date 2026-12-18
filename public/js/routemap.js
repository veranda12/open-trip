// Route map for the home page (from the aset-rute-3d package). Every published package draws a dotted route from
// its departure city to each destination. Destinations need lat/lon (owner panel, destination form); departure
// cities are looked up in places.js. Flat bright earth from NASA Blue Marble (public domain), plane rendered in Blender.
import * as S from './store.js';
import { findOrigin, findCity } from './places.js';

const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const RAD = Math.PI / 180;
const letters3 = (s) => (s || '').replace(/[^A-Za-z]/g, '').slice(0, 3).toUpperCase();

export function originCode(origin) {
  const m = /\(([A-Z]{3})\)/.exec(origin || '');
  return m ? m[1] : (findOrigin(origin)?.code || letters3(origin) || '---');
}
export function originCity(origin) { return (origin || '').replace(/\s*\([A-Z]{3}\)\s*/, '').trim() || origin; }
export function destCode(d) { return d.airport || findCity(d.name)?.code || letters3(d.name); }
const hasLoc = (d) => d && Number.isFinite(d.lat) && Number.isFinite(d.lon);
const T = S.T;
const gdist = (a, b) => { // degrees of arc between two {lat, lon}
  const c = Math.sin(a.lat * RAD) * Math.sin(b.lat * RAD) + Math.cos(a.lat * RAD) * Math.cos(b.lat * RAD) * Math.cos((a.lon - b.lon) * RAD);
  return Math.acos(Math.max(-1, Math.min(1, c))) / RAD;
};

export function buildModel() {
  const s = S.load();
  const origins = [], pins = [], raw = [];
  for (const p of s.packages.filter((x) => x.published)) {
    const o = findOrigin(p.origin);
    if (!o) continue;
    let oi = origins.findIndex((x) => x.code === o.code);
    if (oi < 0) { origins.push({ code: o.code, city: originCity(p.origin) || o.name, lat: o.lat, lon: o.lon }); oi = origins.length - 1; }
    for (const id of p.destIds) {
      const d = s.destinations.find((x) => x.id === id);
      if (hasLoc(d)) raw.push({ oi, d, dir: p.direction });
    }
  }
  // one pin per place; places closer than about 4.5 degrees share a pin
  for (const { d } of raw) {
    if (pins.some((g) => g.dests.includes(d))) continue;
    const near = pins.find((g) => gdist(g, d) < 4.5);
    if (near) near.dests.push(d); else pins.push({ lat: d.lat, lon: d.lon, dests: [d] });
  }
  for (const g of pins) {
    const c = g.dests[0].country;
    g.label = g.dests.length > 1 && g.dests.every((d) => d.country === c) ? `${c} · ${g.dests.map((d) => d.name).join(', ')}` : g.dests.map((d) => d.name).join(', ');
    g.href = S.P() + (g.dests.length > 1 ? `trip?country=${encodeURIComponent(c)}` : `trip?dest=${encodeURIComponent(g.dests[0].id)}`);
    g.img = g.dests.find((d) => d.image)?.image;
  }
  // one route per departure city and destination, ending exactly at the city the owner set
  const routes = [], cities = [];
  for (const r of raw) {
    const pinIndex = pins.findIndex((g) => g.dests.includes(r.d));
    if (!cities.includes(r.d)) cities.push(r.d);
    if (routes.some((q) => q.oi === r.oi && q.dest === r.d)) continue;
    const o = origins[r.oi];
    if (gdist(o, r.d) < 1) continue;
    routes.push({ oi: r.oi, pinIndex, dest: r.d, dir: r.dir, A: [o.lat, o.lon], B: [r.d.lat, r.d.lon] });
  }
  // the view centres on the middle of all route ends
  let x = 0, y = 0, z = 0;
  for (const p of [...origins, ...pins]) { const c = Math.cos(p.lat * RAD); x += c * Math.sin(p.lon * RAD); y += Math.sin(p.lat * RAD); z += c * Math.cos(p.lon * RAD); }
  const center = { lat: Math.atan2(y, Math.hypot(x, z)) / RAD, lon: Math.atan2(x, z) / RAD };
  return { routes, origins, pins, cities, center };
}

let current = null;
export function destroyRouteMap() { if (current) { current(); current = null; } }

const legend = (m) => {
  const dirs = new Set(m.routes.map((r) => r.dir));
  const cities = [...new Set(m.origins.map((o) => o.city))];
  return `<p class="rm-legend">${dirs.has('out') ? `<span class="rm-key rm-key-out"></span>${esc(T('rmOut'))} ` : ''}${dirs.has('in') ? `<span class="rm-key rm-key-in"></span>${esc(T('rmIn'))} ` : ''}<span class="muted">· ${esc(T('rmNote', cities.join(', ')))}</span></p>`;
};
const pinHTML = (g, i, style = '') => `<a class="rm-pin" href="${g.href}" data-pin="${i}" aria-label="${esc(g.label)}"${style ? ` style="${style}"` : ''}><span class="rm-ph">${g.img ? `<img src="${esc(g.img)}" alt="" loading="lazy" decoding="async">` : ''}</span><span class="rm-name">${esc(g.label)}</span></a>`;

/** Draws the map into host; false when no package has a route to draw (the caller hides the section). */
export function mountRouteMap(host) {
  destroyRouteMap();
  if (!host) return false;
  const m = buildModel();
  if (!m.routes.length) { host.hidden = true; host.innerHTML = ''; return false; }
  host.hidden = false;
  host.classList.remove('is-on', 'is-still');
  const reduce = typeof matchMedia === 'function' && matchMedia('(prefers-reduced-motion: reduce)').matches;
  mountFlat(host, m, reduce);
  return true;
}

// two departure cities close together (Singapura and Kuala Lumpur) get their labels above and below
const originSide = (m, o) => {
  const near = m.origins.filter((x) => x !== o && gdist(x, o) < 6);
  if (!near.length) return '';
  return near.every((x) => o.lat >= x.lat) ? ' rm-o-up' : ' rm-o-down';
};
const bump = (pin) => { if (pin) { pin.classList.remove('is-hit'); void pin.offsetWidth; pin.classList.add('is-hit'); } };

// ---------- flat earth ----------
function mountFlat(host, m, reduce) {
  const K = 10; // units per degree, the earth image is 3600 x 1800 units
  const pts = [...m.origins, ...m.pins];
  let lon0 = Math.min(...pts.map((p) => p.lon)) - 14, lon1 = Math.max(...pts.map((p) => p.lon)) + 14;
  let lat0 = Math.min(...pts.map((p) => p.lat)) - 12, lat1 = Math.max(...pts.map((p) => p.lat)) + 12;
  if (lon1 - lon0 < 70) { const c = (lon0 + lon1) / 2; lon0 = c - 35; lon1 = c + 35; }
  if ((lat1 - lat0) < (lon1 - lon0) / 2.2) { const c = (lat0 + lat1) / 2, h = (lon1 - lon0) / 4.4; lat0 = c - h; lat1 = c + h; }
  // phone: the photo pins are large next to the squeezed map, give the northernmost ones room above
  if ((host.clientWidth || 999) < 640) lat1 += 10;
  lon0 = Math.max(-180, lon0); lon1 = Math.min(180, lon1); lat0 = Math.max(-85, lat0); lat1 = Math.min(85, lat1);
  const X = (lon) => (lon + 180) * K, Y = (lat) => (90 - lat) * K;
  const vx = X(lon0), vy = Y(lat1), vw = (lon1 - lon0) * K, vh = (lat1 - lat0) * K;
  const pct = (lat, lon) => `left:${((X(lon) - vx) / vw * 100).toFixed(2)}%;top:${((Y(lat) - vy) / vh * 100).toFixed(2)}%`;
  const arcs = m.routes.map((r) => {
    const a = [X(r.A[1]), Y(r.A[0])], b = [X(r.B[1]), Y(r.B[0])];
    const dx = b[0] - a[0], dy = b[1] - a[1], len = Math.hypot(dx, dy) || 1;
    let nx = -dy / len, ny = dx / len; if (ny > 0) { nx = -nx; ny = -ny; }
    const bow = Math.min(len * 0.22, 150), c = [(a[0] + b[0]) / 2 + nx * bow, (a[1] + b[1]) / 2 + ny * bow];
    const at = (t) => { const u = 1 - t; return [u * u * a[0] + 2 * u * t * c[0] + t * t * b[0], u * u * a[1] + 2 * u * t * c[1] + t * t * b[1]]; };
    const tan = (t) => [2 * (1 - t) * (c[0] - a[0]) + 2 * t * (b[0] - c[0]), 2 * (1 - t) * (c[1] - a[1]) + 2 * t * (b[1] - c[1])];
    return { d: `M${a[0].toFixed(1)} ${a[1].toFixed(1)}Q${c[0].toFixed(1)} ${c[1].toFixed(1)} ${b[0].toFixed(1)} ${b[1].toFixed(1)}`, at, tan, len };
  });
  host.innerHTML = `
    <div class="rm-scroll"><div class="rm-flat" style="aspect-ratio:${vw.toFixed(0)} / ${vh.toFixed(0)}">
      <svg class="rm-svg" viewBox="${vx.toFixed(0)} ${vy.toFixed(0)} ${vw.toFixed(0)} ${vh.toFixed(0)}" preserveAspectRatio="none" aria-hidden="true">
        <image href="img/earth-flat.webp" x="0" y="0" width="3600" height="1800" preserveAspectRatio="none"/>
        <defs>${arcs.map((a, i) => `<mask id="rm-k${i}" maskUnits="userSpaceOnUse" x="${vx}" y="${vy}" width="${vw}" height="${vh}"><path d="${a.d}" class="rm-reveal" pathLength="1" style="--i:${i}"/></mask>`).join('')}</defs>
        ${m.routes.map((r, i) => `<path d="${arcs[i].d}" class="rm-route rm-${r.dir}" mask="url(#rm-k${i})"/>`).join('')}
        ${m.routes.map((r, i) => `<g class="rm-plane" data-i="${i}"><image class="rm-shadow" href="img/plane-shadow.webp" x="-22" y="-22" width="44" height="44"/><image class="rm-body" href="img/plane-top.webp" x="-22" y="-22" width="44" height="44"/></g>`).join('')}
      </svg>
      ${m.origins.map((o) => `<span class="rm-origin rm-origin-flat${originSide(m, o)}" style="${pct(o.lat, o.lon)}"><i></i><b>${esc(o.city)}</b></span>`).join('')}
      ${m.cities.map((d) => `<span class="rm-city" style="${pct(d.lat, d.lon)}" title="${esc(d.name)}"></span>`).join('')}
      ${m.pins.map((g, i) => pinHTML(g, i, pct(g.lat, g.lon))).join('')}
    </div></div>
    ${legend(m)}`;
  // on a narrow screen the map scrolls sideways; start with the routes' middle in view
  const sc = host.querySelector('.rm-scroll');
  if (sc && sc.scrollWidth > sc.clientWidth) sc.scrollLeft = Math.max(0, ((X(m.center.lon) - vx) / vw) * sc.scrollWidth - sc.clientWidth / 2);
  // on a phone the whole map is squeezed into the screen: draw the plane up to twice as big so it stays visible
  const ps = Math.min(2, Math.max(1, 620 / (host.clientWidth || 620)));
  const planes = [...host.querySelectorAll('.rm-plane')];
  const pinEls = [...host.querySelectorAll('.rm-pin')];
  const place = (i, t) => {
    const a = arcs[i], el = planes[i];
    const [sh, body] = el ? el.children : [];
    if (!sh || !body) return;
    const [x, y] = a.at(t), [tx, ty] = a.tan(t);
    const ang = Math.atan2(ty, tx) * 180 / Math.PI, alt = Math.sin(Math.PI * t), sc = (0.78 + 0.3 * alt) * ps, off = (3 + 9 * alt) * ps;
    el.setAttribute('transform', `translate(${x.toFixed(1)} ${y.toFixed(1)})`);
    sh.setAttribute('transform', `translate(${off.toFixed(1)} ${(off * 1.3).toFixed(1)}) rotate(${ang.toFixed(1)}) scale(${(sc * 0.92).toFixed(3)})`);
    sh.style.opacity = (0.25 + 0.35 * (1 - alt)).toFixed(2);
    body.setAttribute('transform', `rotate(${ang.toFixed(1)}) scale(${sc.toFixed(3)})`);
  };
  if (reduce || typeof IntersectionObserver !== 'function') {
    host.classList.add('is-on', 'is-still');
    planes.forEach((el, i) => { place(i, 0.55); el.style.opacity = 1; });
    return;
  }
  const legs = arcs.map((a, i) => ({ dur: Math.max(2.2, a.len / 150), start: 0.5 + i * 0.22 }));
  let t0 = 0, raf = 0, visible = false, started = false;
  const hit = new Set();
  const frame = (now) => {
    raf = 0;
    if (!visible || document.hidden) return;
    const t = (now - t0) / 1000;
    legs.forEach((g, i) => {
      const el = planes[i], local = t - g.start;
      if (local < 0) { el.style.opacity = 0; return; }
      const HOLD = 1.1, cyc = g.dur + HOLD, k = local % cyc, round = Math.floor(local / cyc);
      const p = Math.min(1, k / g.dur);
      place(i, 0.02 + (p < 0.5 ? 2 * p * p : 1 - Math.pow(-2 * p + 2, 2) / 2) * 0.96);
      el.style.opacity = (k < 0.25 ? k / 0.25 : k > cyc - 0.35 ? Math.max(0, (cyc - k) / 0.35) : 1).toFixed(2);
      const key = i + ':' + round;
      if (p >= 1 && !hit.has(key)) {
        if (hit.size > 300) hit.clear();
        hit.add(key);
        bump(pinEls[m.routes[i].pinIndex]);
      }
    });
    raf = requestAnimationFrame(frame);
  };
  const kick = () => { if (!raf && visible && !document.hidden) raf = requestAnimationFrame(frame); };
  const io = new IntersectionObserver((ents) => {
    for (const e of ents) {
      visible = e.isIntersecting;
      if (visible && !started) { started = true; host.classList.add('is-on'); t0 = performance.now(); }
      kick();
    }
  }, { threshold: 0.2 });
  io.observe(host);
  const onVis = () => kick();
  document.addEventListener('visibilitychange', onVis);
  current = () => { io.disconnect(); document.removeEventListener('visibilitychange', onVis); if (raf) cancelAnimationFrame(raf); };
}
