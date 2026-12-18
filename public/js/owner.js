// Owner panel. Needs a login; every change is sent to the server through store.js,
// which answers with the fresh data, and the panel redraws from that. Indonesian only.
import * as S from './store.js';
import { cover, toast, esc, ask, applyBrand, submitting, modal } from './app.js';
import { CITIES, cityLabel, findCity } from './places.js';

const $ = (sel, el = document) => el.querySelector(sel);
const $$ = (sel, el = document) => [...el.querySelectorAll(sel)];
const DIR_LONG = { out: 'Dari Indonesia ke luar negeri', in: 'Dari luar negeri ke Indonesia' };
const LABEL = { dashboard: 'Dashboard', pesanan: 'Pesanan', tunggu: 'Daftar tunggu', pesawat: 'Penerbangan', ulasan: 'Ulasan', paket: 'Paket', destinasi: 'Destinasi', custom: 'Master custom trip', private: 'Private trip', promo: 'Promo', faq: 'FAQ', pengaturan: 'Pengaturan', log: 'Aktivitas' };
const GROUPS = [['Operasional', ['dashboard', 'pesanan', 'tunggu', 'pesawat', 'ulasan']], ['Katalog', ['paket', 'private', 'destinasi', 'custom', 'promo', 'faq']], ['Sistem', ['pengaturan', 'log']]];
const ICON = {
  dashboard: '<rect x="3.5" y="5" width="17" height="15.5" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/><path d="M8 14h2M14 14h2M8 17h2"/>',
  pesanan: '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6"/>',
  tunggu: '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
  pesawat: '<path d="M2.5 15.5l19-6-1.8-2.7-6.7 2-5.5-4.6H5.6l2.9 5.6-3.8 1.1-1.9-1.9H1.5z"/>',
  ulasan: '<path d="M12 3.8l2.5 5 5.5.8-4 3.9.9 5.5-4.9-2.6-4.9 2.6.9-5.5-4-3.9 5.5-.8z"/>',
  paket: '<path d="M4 7.5l8-4 8 4v9l-8 4-8-4zM4 7.5l8 4 8-4M12 11.5v9"/>',
  private: '<circle cx="9" cy="8.5" r="3"/><path d="M3.5 19a5.5 5.5 0 0 1 11 0M15.5 5.6a3 3 0 0 1 0 5.8M17 13.8a5.5 5.5 0 0 1 3.5 5.2"/>',
  destinasi: '<path d="M12 21s-6.5-5.8-6.5-11a6.5 6.5 0 0 1 13 0c0 5.2-6.5 11-6.5 11z"/><circle cx="12" cy="10" r="2.4"/>',
  custom: '<ellipse cx="12" cy="6" rx="7" ry="2.8"/><path d="M5 6v6c0 1.5 3.1 2.8 7 2.8s7-1.3 7-2.8V6M5 12v6c0 1.5 3.1 2.8 7 2.8s7-1.3 7-2.8v-6"/>',
  promo: '<path d="M3.5 12.2V4h8.2l8.8 8.8-8.2 8.2z"/><circle cx="8" cy="8.5" r="1.4"/>',
  faq: '<circle cx="12" cy="12" r="8.5"/><path d="M9.6 9.6a2.5 2.5 0 1 1 3.4 2.3c-.6.3-1 .8-1 1.5v.4M12 16.8h.01"/>',
  pengaturan: '<path d="M4 7h10M18 7h2M4 17h4M12 17h8"/><circle cx="16" cy="7" r="2"/><circle cx="10" cy="17" r="2"/>',
  log: '<path d="M3 12h4l2.5-6.5 5 13L17 12h4"/>',
};
const ico = (k) => `<svg class="os-ic" viewBox="0 0 24 24" aria-hidden="true">${ICON[k] || ''}</svg>`;
const DESC = {
  pesanan: 'Semua pesanan open trip, private trip, dan custom trip.',
  tunggu: 'Customer yang menunggu kursi kosong di tanggal yang sudah penuh.',
  pesawat: 'Jadwal dan status penerbangan rombongan, diambil dari AirLabs.',
  ulasan: 'Ulasan customer setelah trip selesai. Tampil setelah Anda setujui.',
  paket: 'Paket open trip yang tampil di situs, lengkap dengan jadwal dan harga.',
  private: 'Paket yang bisa dipesan untuk satu rombongan dengan tanggal sendiri.',
  destinasi: 'Destinasi yang dipakai di paket open trip.',
  custom: 'Negara, wilayah, kota, tempat wisata, dan rute untuk custom trip.',
  promo: 'Kode potongan harga untuk pesanan open trip.',
  faq: 'Pertanyaan yang sering ditanyakan customer, tampil di halaman FAQ.',
  pengaturan: 'Brand, kontak, notifikasi pesanan, dan tampilan situs.',
  log: 'Catatan login dan setiap perubahan yang dibuat dari panel ini.',
};
const greet = () => { const h = new Date().getHours(); return h < 11 ? 'Selamat pagi' : h < 15 ? 'Selamat siang' : h < 18 ? 'Selamat sore' : 'Selamat malam'; };
const DIR_SHORT = { out: 'Ke luar negeri', in: 'Ke Indonesia' };
const VIEW = () => ({ dashboard, paket: listPackages, destinasi: listDests, custom: listCustom, private: listPrivate, pesanan: listBookings, tunggu: listWaitlist, promo: listPromos, faq: listFaqs, log: listAudit, ulasan: listReviews, pesawat: listFlights, pengaturan: settings });
let bookingFilter = '';

// runs a change on the server; on failure shows the server's message and returns false
async function send(fn) {
  try { await fn(); return true; } catch (e) { toast(e.message); return false; }
}
const lines = (v) => v.split('\n').map((x) => x.trim()).filter(Boolean);
const waLink = (wa) => `https://wa.me/${String(wa).replace(/\D/g, '').replace(/^0/, '62')}`;
const TEXT_KEYS = ['date', 'flightGo', 'flightBack', 'flightBackDate'];
const FLIGHT_ST = { scheduled: 'Terjadwal', active: 'Sudah berangkat', landed: 'Sudah mendarat', cancelled: 'Dibatalkan' };
const hm = (dt) => (dt ? dt.slice(11, 16) : '');
// "+1" when the flight lands on a later (local) day than it leaves
const plusDays = (f) => { const n = f.arr ? Math.round((Date.parse(f.arr.slice(0, 10)) - Date.parse(f.dep.slice(0, 10))) / 864e5) : 0; return n > 0 ? ` (+${n})` : ''; };
const flightTime = (f) => (f.dep ? `${f.from} ${hm(f.dep)} → ${f.to} ${hm(f.arr)}${plusDays(f)}` : '');
const flightStatus = (f) => (f.delay > 0 ? `Delay ${f.delay} menit, perkiraan berangkat ${hm(f.estDep)}` : FLIGHT_ST[f.status] || '');
function flightText(f) {
  if (!f.dep) return `${f.no}: ${f.note || 'jadwal diambil saat paket disimpan'}`;
  return [`${f.no} ${S.tanggal(f.date)} · ${flightTime(f)}`, flightStatus(f), f.note].filter(Boolean).join(' · ');
}
// every flight of every package, with its package and leg, by departure time
function flightRows(s) {
  const rows = [];
  s.packages.forEach((p) => p.departures.forEach((d) => ['go', 'back'].forEach((leg) => d.flights?.[leg] && rows.push({ p, d, leg, f: d.flights[leg] }))));
  return rows.sort((a, b) => (a.f.dep || a.f.date).localeCompare(b.f.dep || b.f.date));
}
const head = (text, btn) => `<div class="os-lead"><p>${text}</p>${btn ? `<div class="os-lead-r">${btn}</div>` : ''}</div>`;

export async function renderOwner(main) {
  try { await S.ownerData(); } catch (e) {
    if (e.status === 401) return loginForm(main);
    document.body.classList.remove('owner-shell');
    main.innerHTML = `<div class="wrap empty"><h1>Panel owner belum bisa dibuka</h1><p>${esc(e.message)}</p></div>`; return;
  }
  applyBrand();
  mountShell(main);
}

// Sidebar for the sections, browser-like tabs on top. Every tab keeps its own DOM (hidden while another
// tab is in front), so a half-filled form is exactly as it was when you come back. A tab showing a list
// is redrawn when it comes back and the data changed meanwhile; a tab showing a form is left alone.
const tabOf = new WeakMap(); // tab body element -> tab
// called by the editors: shows the back bar and names the tab after what is being edited
function sub(pane, label) {
  const t = tabOf.get(pane);
  if (!t) return;
  t.sub = true; t.dirty = false;
  t.bar.hidden = false; t.page.hidden = true;
  $('.os-crumb', t.bar).textContent = label;
  $('.os-back', t.bar).textContent = `← ${LABEL[t.key]}`;
  t.title = `${LABEL[t.key]} · ${label}`;
  t.paint();
}

function mountShell(main) {
  document.body.classList.remove('owner-login');
  document.body.classList.add('owner-shell');
  const owner = S.load().owner;
  const initial = (String(owner || 'O').trim()[0] || 'O').toUpperCase();
  const tabs = [];
  let active = null; let seq = 0;
  const counts = () => {
    const s = S.load();
    return { pesanan: s.bookings.filter((b) => ['menunggu_pembayaran', 'permintaan'].includes(b.status)).length, tunggu: s.waitlist.filter((w) => w.status === 'baru').length, ulasan: s.reviews.filter((r) => !r.approved).length, pesawat: flightRows(s).filter(({ f }) => f.date >= S.today() && (f.delay > 0 || f.status === 'cancelled')).length };
  };
  main.innerHTML = `<div class="os" id="os">
    <aside class="os-side" aria-label="Menu panel owner">
      <div class="os-brand"><img src="img/logo.png" alt="" width="34" height="34"><span><span data-brand></span><small>Panel owner</small></span></div>
      <nav>${GROUPS.map(([g, keys]) => `<div class="os-group"><h3>${g}</h3>${keys.map((k) => `<button type="button" class="os-item" data-k="${k}"><span class="os-ib">${ico(k)}</span><span class="os-il">${LABEL[k]}</span><span class="os-n" hidden></span></button>`).join('')}</div>`).join('')}</nav>
      <div class="os-foot"><div class="os-user"><span class="os-av" aria-hidden="true">${esc(initial)}</span><span class="os-who"><strong>Owner</strong><small title="${esc(owner)}">${esc(owner)}</small></span></div>
        <div class="os-links"><a href="./" target="_blank" rel="noopener">Lihat situs ↗</a><a href="owner" id="logout">Keluar</a></div></div>
    </aside>
    <div class="os-scrim" hidden></div>
    <div class="os-main">
      <div class="os-tabs"><button type="button" class="os-burger" aria-label="Buka menu">☰</button><div class="os-strip" role="tablist" aria-label="Tab terbuka"></div>
        <div class="os-plus"><button type="button" class="os-new" aria-label="Buka tab baru" aria-haspopup="true">+</button><div class="os-menu" hidden>${Object.keys(LABEL).map((k) => `<button type="button" data-k="${k}">${LABEL[k]}</button>`).join('')}</div></div></div>
      ${S.load().owner2fa ? '' : '<div class="os-warn">Akun ini belum memakai kode autentikator. Panel ini mengatur harga dan status pembayaran, jadi pasang kodenya: jalankan <code>php spark owner:2fa email-anda</code> di server.</div>'}
      <div class="os-views"></div>
    </div></div>`;
  applyBrand();
  const root = $('#os', main);
  const strip = $('.os-strip', root); const views = $('.os-views', root);
  const menu = $('.os-menu', root); const scrim = $('.os-scrim', root);
  const setSide = (on) => { root.classList.toggle('open', on); scrim.hidden = !on; };
  const setMenu = (on) => { menu.hidden = !on; $('.os-new', root).setAttribute('aria-expanded', String(on)); };

  const paintNav = () => {
    const c = counts();
    $$('.os-item', root).forEach((b) => {
      b.setAttribute('aria-current', String(active?.key === b.dataset.k));
      const n = $('.os-n', b); n.textContent = c[b.dataset.k] || ''; n.hidden = !c[b.dataset.k];
    });
  };
  const paint = () => {
    strip.innerHTML = tabs.map((t) => `<div class="os-tab" role="tab" tabindex="0" data-id="${t.id}" aria-selected="${t === active}" title="${esc(t.title)}"><span class="os-tt">${esc(t.title)}</span><button type="button" class="os-x" aria-label="Tutup tab ${esc(t.title)}" tabindex="-1">×</button></div>`).join('');
    const on = $('.os-tab[aria-selected="true"]', strip);
    if (on && strip.scrollWidth > strip.clientWidth) {
      const a = on.getBoundingClientRect(); const b = strip.getBoundingClientRect();
      if (a.left < b.left || a.right > b.right) strip.scrollLeft += a.right > b.right ? a.right - b.right + 8 : a.left - b.left - 8;
    }
    labelTables();
  };
  const showList = (t) => {
    t.sub = false; t.dirty = false; t.bar.hidden = true; t.page.hidden = false;
    t.title = LABEL[t.key]; t.seen = S.load();
    $('.os-pi', t.page).innerHTML = ico(t.key);
    $('.os-h', t.page).textContent = LABEL[t.key];
    const wait = counts().pesanan;
    $('.os-sub', t.page).textContent = t.key === 'dashboard' ? `${greet()}. ${wait ? `Ada ${wait} pesanan yang menunggu tindakan Anda.` : 'Tidak ada pesanan yang menunggu tindakan.'}` : DESC[t.key] || '';
    VIEW()[t.key](t.body, () => { showList(t); window.scrollTo(0, 0); });
    paint(); paintNav();
  };
  const activate = (t) => {
    if (active === t) return;
    if (active) { active.scroll = window.scrollY; active.view.hidden = true; }
    active = t; t.view.hidden = false;
    if (!t.sub && t.seen && t.seen !== S.load()) showList(t); // data changed while this tab was in the background
    paint(); paintNav(); setMenu(false); setSide(false);
    window.scrollTo(0, t.scroll || 0);
  };
  const open = (key, forceNew) => {
    const old = !forceNew && tabs.find((t) => t.key === key);
    if (old) return activate(old);
    const view = document.createElement('div');
    view.className = 'os-view'; view.hidden = true;
    view.innerHTML = '<header class="os-page"><span class="os-pi"></span><div><h1 class="os-h"></h1><p class="os-sub"></p></div></header><div class="os-bar" hidden><button type="button" class="btn btn-line btn-sm os-back"></button><span class="os-crumb"></span></div><div class="os-body"></div>';
    views.append(view);
    const t = { id: ++seq, key, title: LABEL[key], view, bar: $('.os-bar', view), page: $('.os-page', view), body: $('.os-body', view), sub: false, dirty: false, scroll: 0, seen: null, paint };
    tabOf.set(t.body, t);
    t.body.addEventListener('input', () => { if (t.sub) t.dirty = true; });
    $('.os-back', t.bar).onclick = async () => {
      if (t.dirty && !(await ask('Form di tab ini belum disimpan. Kembali tanpa menyimpan?', 'Kembali'))) return;
      showList(t); window.scrollTo(0, 0);
    };
    tabs.push(t);
    activate(t);
    showList(t);
  };
  const close = async (t) => {
    if (t.dirty && !(await ask(`Tab "${t.title}" punya form yang belum disimpan. Tutup tanpa menyimpan?`, 'Tutup tab'))) return;
    const i = tabs.indexOf(t);
    tabs.splice(i, 1); t.view.remove();
    if (!tabs.length) { active = null; return open('dashboard'); }
    if (active === t) { active = null; activate(tabs[Math.min(i, tabs.length - 1)]); } else paint();
  };

  $$('.os-item', root).forEach((b) => {
    b.onclick = (e) => (active?.key === b.dataset.k && active.sub && !(e.ctrlKey || e.metaKey || e.shiftKey) ? $('.os-back', active.bar).click() : open(b.dataset.k, e.ctrlKey || e.metaKey || e.shiftKey));
    b.onauxclick = (e) => { if (e.button === 1) { e.preventDefault(); open(b.dataset.k, true); } };
  });
  $$('button', menu).forEach((b) => (b.onclick = () => { setMenu(false); open(b.dataset.k, true); }));
  $('.os-new', root).onclick = () => setMenu(menu.hidden);
  $('.os-burger', root).onclick = () => setSide(true);
  scrim.onclick = () => setSide(false);
  document.addEventListener('click', (e) => { if (root.isConnected && !e.target.closest('.os-plus')) setMenu(false); });
  const tabFor = (e) => { const el = e.target.closest('.os-tab'); return el && tabs.find((x) => x.id === Number(el.dataset.id)); };
  strip.onclick = (e) => { const t = tabFor(e); if (!t) return; if (e.target.closest('.os-x')) close(t); else activate(t); };
  strip.onauxclick = (e) => { const t = tabFor(e); if (t && e.button === 1) { e.preventDefault(); close(t); } };
  strip.onkeydown = (e) => { const t = tabFor(e); if (t && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); activate(t); } };
  $('#logout', root).onclick = async (e) => { e.preventDefault(); if (await send(S.logout)) { applyBrand(); loginForm(main); } };
  // a view can ask for another section, e.g. the dashboard's "Buka pesanan" with a status filter
  root.addEventListener('os-open', (e) => {
    if (e.detail.filter != null) bookingFilter = e.detail.filter;
    open(e.detail.key);
    const t = tabs.find((x) => x.key === e.detail.key);
    if (t && !t.sub) { showList(t); window.scrollTo(0, 0); }
  });
  window.addEventListener('beforeunload', (e) => { if (root.isConnected && tabs.some((t) => t.dirty)) { e.preventDefault(); e.returnValue = ''; } });
  open('dashboard');
}

function loginForm(main) {
  document.body.classList.remove('owner-shell');
  document.body.classList.add('owner-login');
  main.innerHTML = `<div class="ol"><form class="ol-card" id="lf">
    <div class="ol-brand"><img src="img/logo.png" alt="" width="36" height="36"><span data-brand></span></div>
    <h1>Selamat datang kembali</h1><p class="muted">Masuk ke panel owner untuk mengatur paket, destinasi, dan pesanan.</p>
    <label class="field"><span>Email</span><input class="input" name="email" type="email" autocomplete="username" required></label>
    <label class="field"><span>Password</span><input class="input" name="password" type="password" autocomplete="current-password" required></label>
    <label class="field" id="codef" hidden><span>Kode autentikator (6 angka)</span><input class="input" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7"></label>
    <p class="form-error" role="alert" id="lferr" hidden></p>
    <button class="btn btn-sun btn-block">Masuk</button>
    <a class="ol-back" href="./">← Kembali ke situs</a></form></div>`;
  applyBrand();
  const f = $('#lf', main);
  f.onsubmit = async (e) => {
    e.preventDefault();
    const fd = new FormData(f);
    if (!fd.get('email').trim() || !fd.get('password')) return toast('Isi email dan password dulu.');
    $('#lferr', f).hidden = true;
    try {
      const btn = $('button:not([type="button"])', f); btn.disabled = true;
      try { await S.login(fd.get('email').trim(), fd.get('password'), (fd.get('code') || '').trim()); } finally { btn.disabled = false; }
      renderOwner(main);
    } catch (err) {
      if (err.need2fa) { $('#codef', f).hidden = false; $('input[name="code"]', f).focus(); }
      $('#lferr', f).textContent = err.message; $('#lferr', f).hidden = false;
    }
  };
}

// ---------- dashboard: today, this week, and a calendar of what happens on each date ----------
const HARI = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const dObj = (iso) => new Date(iso + 'T00:00:00');
const hariTgl = (iso, year = false) => { const d = dObj(iso); return `${HARI[d.getDay()]}, ${d.getDate()} ${BULAN[d.getMonth()]}${year ? ' ' + d.getFullYear() : ''}`; };
// one colour per kind of thing, the same in the legend, the calendar and the day list
const KIND = {
  go: { t: 'Berangkat', d: 'Rombongan open trip berangkat' },
  trip: { t: 'Sedang jalan', d: 'Rombongan masih dalam perjalanan' },
  pv: { t: 'Private / custom', d: 'Rombongan private atau custom yang sudah Anda setujui' },
  req: { t: 'Perlu disetujui', d: 'Permintaan yang belum Anda jawab' },
  pay: { t: 'Batas bayar', d: 'Hari terakhir customer membayar' },
  off: { t: 'Tutup', d: 'Tanggal yang Anda tutup untuk private trip' },
};
const dashView = { month: '', sel: '' }; // kept while the panel is open
function dashEvents(from, to) {
  const s = S.load();
  const map = new Map();
  const add = (date, ev) => { if (date < from || date > to) return; if (!map.has(date)) map.set(date, []); map.get(date).push(ev); };
  s.packages.forEach((p) => p.departures.forEach((d) => {
    const days = Math.max(1, Number(p.days) || 1);
    const booked = Number(d.booked) || 0;
    add(d.date, { k: 'go', title: p.title, line: booked ? `${booked} dari ${d.seats} kursi terisi` : `Belum ada yang pesan · ${d.seats} kursi`, open: 'paket' });
    if (booked) for (let i = 1; i < days; i++) add(S.addDays(d.date, i), { k: 'trip', title: p.title, line: `Hari ke-${i + 1} dari ${days} · ${booked} orang`, open: 'paket' });
  }));
  s.bookings.forEach((b) => {
    if (b.kind === 'private' && b.date) {
      const name = b.quote?.custom ? `Custom trip ${b.quote.country || ''}`.trim() : `Private trip ${S.getPkg(b.packageId)?.title || b.title || ''}`.trim();
      const days = Math.max(1, Number(b.quote?.days) || 1);
      if (b.status === 'permintaan') add(b.date, { k: 'req', title: name, line: `${b.name}, ${b.pax} orang, ${days} hari. Belum Anda setujui.`, open: 'pesanan', filter: 'permintaan' });
      if (b.status === 'menunggu_pembayaran' || b.status === 'lunas') {
        const paid = b.status === 'lunas' ? 'sudah lunas' : 'belum bayar';
        add(b.date, { k: 'pv', title: name, line: `Berangkat · ${b.name}, ${b.pax} orang · ${paid}`, open: 'pesanan', filter: b.status });
        for (let i = 1; i < days; i++) add(S.addDays(b.date, i), { k: 'pv', title: name, line: `Hari ke-${i + 1} dari ${days} · ${b.name}`, open: 'pesanan', filter: b.status, cont: true });
      }
    }
    if (b.status === 'menunggu_pembayaran' && b.expiresAt) add(b.expiresAt.slice(0, 10), { k: 'pay', title: `${b.name} (${b.id})`, line: `${S.rupiah(b.total)}, paling lambat jam ${b.expiresAt.slice(11, 16)}`, open: 'pesanan', filter: 'menunggu_pembayaran' });
  });
  s.packages.forEach((p) => (p.private?.enabled ? p.private.blackout || [] : []).forEach((r) => {
    for (let d = r.from; d && d <= (r.to || r.from); d = S.addDays(d, 1)) add(d, { k: 'off', title: p.title, line: 'Tidak bisa dipesan private', open: 'private' });
  }));
  const order = Object.keys(KIND);
  map.forEach((list) => list.sort((a, b) => order.indexOf(a.k) - order.indexOf(b.k)));
  return map;
}
const evItem = (e) => `<li class="dv-ev is-${e.k}"><span class="dv-bar" aria-hidden="true"></span><div class="dv-txt"><small>${KIND[e.k].t}</small><strong>${esc(e.title)}</strong><span>${esc(e.line)}</span></div>${e.open ? `<button type="button" class="btn btn-line btn-sm" data-go="${e.open}" data-f="${e.filter || ''}">Lihat</button>` : ''}</li>`;
function dashboard(pane) {
  const today = S.today();
  if (!dashView.month) dashView.month = today.slice(0, 7);
  if (!dashView.sel) dashView.sel = today;
  const [y, m] = dashView.month.split('-').map(Number);
  const first = `${dashView.month}-01`;
  const lead = (dObj(first).getDay() + 6) % 7; // weeks start on Monday
  const gridStart = S.addDays(first, -lead);
  const gridEnd = S.addDays(gridStart, 41);
  const weekEnd = S.addDays(today, 6);
  const map = dashEvents(gridStart < today ? gridStart : today, gridEnd > weekEnd ? gridEnd : weekEnd);
  const on = (d) => map.get(d) || [];
  const s = S.load();
  const todayList = on(today).filter((e) => !e.cont);
  const week = [];
  for (let i = 0; i < 7; i++) { const d = S.addDays(today, i); on(d).filter((e) => e.k === 'go' || (e.k === 'pv' && !e.cont) || e.k === 'pay' || e.k === 'req').forEach((e) => week.push({ d, e })); }
  const nReq = s.bookings.filter((b) => b.status === 'permintaan').length;
  const nPay = s.bookings.filter((b) => b.status === 'menunggu_pembayaran').length;
  const nWait = s.waitlist.filter((w) => w.status === 'baru').length;
  const cells = [];
  for (let i = 0; i < 42; i++) {
    const d = S.addDays(gridStart, i);
    const list = on(d);
    const kinds = [...new Set(list.map((e) => e.k))];
    cells.push(`<button type="button" class="dc${d.slice(0, 7) !== dashView.month ? ' is-out' : ''}${d === today ? ' is-today' : ''}${d === dashView.sel ? ' is-sel' : ''}${d < today ? ' is-past' : ''}" data-d="${d}" aria-pressed="${d === dashView.sel}" aria-label="${hariTgl(d, true)}${list.length ? `, ${list.length} jadwal` : ', kosong'}">
      <span class="dc-n">${dObj(d).getDate()}</span>
      ${kinds.length ? `<span class="dc-dots" aria-hidden="true">${kinds.map((k) => `<i class="is-${k}"></i>`).join('')}</span><span class="dc-tags" aria-hidden="true">${kinds.slice(0, 2).map((k) => `<em class="is-${k}">${KIND[k].t}${list.filter((e) => e.k === k).length > 1 ? ` (${list.filter((e) => e.k === k).length})` : ''}</em>`).join('')}${kinds.length > 2 ? `<em class="dc-more">+${kinds.length - 2} lagi</em>` : ''}</span>` : ''}</button>`);
  }
  const sel = on(dashView.sel);
  pane.innerHTML = `<div class="dv-top">
      <section class="dv-card dv-today"><h2>Hari ini <span>${hariTgl(today)}</span></h2>${todayList.length ? `<ul class="dv-list">${todayList.map(evItem).join('')}</ul>` : '<p class="dv-none">Tidak ada jadwal hari ini.</p>'}</section>
      <section class="dv-card"><h2>7 hari ke depan</h2>${week.length ? `<ul class="dv-week">${week.slice(0, 6).map(({ d, e }) => `<li class="is-${e.k}"><b>${dObj(d).getDate()} ${BULAN[dObj(d).getMonth()].slice(0, 3)}</b><span>${KIND[e.k].t}: ${esc(e.title)}</span></li>`).join('')}</ul>${week.length > 6 ? `<p class="dv-more">dan ${week.length - 6} jadwal lain di kalender</p>` : ''}` : '<p class="dv-none">Belum ada jadwal minggu ini.</p>'}</section>
      <section class="dv-card dv-todo"><h2>Perlu Anda cek</h2>
        <button type="button" class="dv-num${nReq ? ' is-req' : ''}" data-go="pesanan" data-f="permintaan"><strong>${nReq}</strong><span>permintaan private atau custom belum disetujui</span></button>
        <button type="button" class="dv-num${nPay ? ' is-pay' : ''}" data-go="pesanan" data-f="menunggu_pembayaran"><strong>${nPay}</strong><span>pesanan belum dibayar</span></button>
        <button type="button" class="dv-num" data-go="tunggu" data-f=""><strong>${nWait}</strong><span>orang di daftar tunggu</span></button></section>
    </div>
    <div class="dv-cal-wrap">
      <section class="dv-card dv-cal" aria-label="Kalender jadwal">
        <div class="dv-cal-head"><h2>${BULAN[m - 1]} ${y}</h2><div class="dv-nav"><button type="button" class="btn btn-line btn-sm" data-m="-1" aria-label="Bulan sebelumnya">‹</button><button type="button" class="btn btn-line btn-sm" data-m="0">Hari ini</button><button type="button" class="btn btn-line btn-sm" data-m="1" aria-label="Bulan berikutnya">›</button></div></div>
        <div class="dv-dow" aria-hidden="true">${['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'].map((x) => `<span>${x}</span>`).join('')}</div>
        <div class="dv-grid">${cells.join('')}</div>
        <ul class="dv-legend">${Object.entries(KIND).map(([k, v]) => `<li class="is-${k}"><i></i><span><b>${v.t}</b> ${v.d}</span></li>`).join('')}</ul>
      </section>
      <section class="dv-card dv-day" id="dvday" aria-live="polite"><h2>${hariTgl(dashView.sel, true)}</h2>${sel.length ? `<ul class="dv-list">${sel.map(evItem).join('')}</ul>` : '<p class="dv-none">Tidak ada jadwal di tanggal ini.</p>'}<p class="dv-hint">Ketuk tanggal di kalender untuk melihat jadwalnya.</p></section>
    </div>`;
  $$('[data-d]', pane).forEach((b) => (b.onclick = () => {
    dashView.sel = b.dataset.d;
    if (b.dataset.d.slice(0, 7) !== dashView.month) dashView.month = b.dataset.d.slice(0, 7);
    dashboard(pane);
    if (window.matchMedia && window.matchMedia('(max-width: 900px)').matches) $('#dvday', pane)?.scrollIntoView?.({ behavior: 'smooth', block: 'start' });
  }));
  $$('[data-m]', pane).forEach((b) => (b.onclick = () => {
    const n = Number(b.dataset.m);
    if (!n) { dashView.month = today.slice(0, 7); dashView.sel = today; } else { const d = new Date(y, m - 1 + n, 1); dashView.month = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`; }
    dashboard(pane);
  }));
  $$('[data-go]', pane).forEach((b) => (b.onclick = () => pane.dispatchEvent(new CustomEvent('os-open', { bubbles: true, detail: { key: b.dataset.go, filter: b.dataset.go === 'pesanan' ? b.dataset.f : null } }))));
}

// ---------- packages ----------
function listPackages(pane, redraw) {
  const s = S.load();
  const shown = s.packages.filter((p) => p.published).length;
  pane.innerHTML = head(`${s.packages.length} paket, ${shown} tampil di situs. Harga per orang = harga darat + tiket pesawat.`, '<button class="btn btn-sun" id="addp">Tambah paket</button>') +
    mt.table([{ t: 'Paket' }, { t: 'Arah' }, { t: 'Mulai dari', r: 1 }, { t: 'Jadwal', r: 1 }, { t: 'Status' }, { t: 'Aksi', r: 1 }],
      s.packages.map((p) => `<tr>${mt.media(cover(p), p.title, `${p.days} hari · ${p.itinerary.length ? p.itinerary.length + ' hari itinerary' : 'itinerary belum diisi'}${p.titleEn ? '' : ' · teks Inggris belum diisi'}`)}
        ${mt.text(DIR_SHORT[p.direction])}${mt.money(S.fromPrice(p))}${mt.num(`${S.upcoming(p).length} tanggal`)}${mt.pill(p.published, 'Tampil', 'Disembunyikan')}
        ${mt.acts(mt.btn(`data-edit="${esc(p.id)}"`, 'Ubah'), mt.link(`trip/${esc(p.id)}`, 'Lihat', EYE), mt.btn(`data-del="${esc(p.id)}"`, 'Hapus', BIN, ' is-del'))}</tr>`),
      'Belum ada paket. Tambah paket pertama Anda.');
  $('#addp').onclick = () => editPackage(pane, null, redraw);
  $$('[data-edit]', pane).forEach((b) => (b.onclick = () => editPackage(pane, b.dataset.edit, redraw)));
  $$('[data-del]', pane).forEach((b) => (b.onclick = async () => {
    const p = S.getPkg(b.dataset.del);
    if (!(await ask(`Hapus paket ${p.title}? Pesanan yang sudah ada tetap tersimpan.`, 'Hapus paket'))) return;
    if (await send(() => S.deletePackage(p.id))) { redraw(); toast('Paket dihapus.'); }
  }));
}

function blankPackage() {
  const d = new Date(); d.setMonth(d.getMonth() + 2);
  return { id: S.newId('p'), title: '', titleEn: '', direction: 'out', origin: 'Jakarta (CGK)', destIds: [], days: 5, landPrice: 2000000, ticketPrice: 1000000, lodging: 'Hotel bintang 3, sekamar berdua', lodgingEn: '', mealsPerDay: 1,
    includes: ['Tiket pesawat pulang pergi (jika dibelikan kami)', 'Penginapan', 'Makan 1x sehari', 'Transportasi selama trip', 'Tour leader'], excludes: ['Visa dan paspor', 'Pengeluaran pribadi'], includesEn: [], excludesEn: [],
    itinerary: [], meetingPoint: '', meetingPointEn: '', gallery: [],
    departures: [{ id: S.newId('d'), date: d.toISOString().slice(0, 10), seats: 20, booked: 0, ticketPrice: null }], allowSelfTicket: true, published: false, art: 'gate', image: '' };
}

function editPackage(pane, id, redraw) {
  const s = S.load();
  const orig = id ? S.getPkg(id) : null;
  sub(pane, orig ? orig.title : 'Paket baru');
  const p = JSON.parse(JSON.stringify(orig || blankPackage()));
  const draw = () => {
    const ds = s.destinations.filter((d) => d.direction === p.direction);
    pane.innerHTML = `<form class="block" id="pf">
      <h2>${orig ? 'Ubah paket' : 'Paket baru'}</h2>
      <div class="form-grid">
        <label class="field full"><span>Nama paket</span><input class="input" name="title" value="${esc(p.title)}" required placeholder="Misalnya: Jepang Musim Semi"></label>
        <label class="field"><span>Arah perjalanan</span><select class="input" name="direction"><option value="out" ${p.direction === 'out' ? 'selected' : ''}>${DIR_LONG.out}</option><option value="in" ${p.direction === 'in' ? 'selected' : ''}>${DIR_LONG.in}</option></select></label>
        <label class="field"><span>Kota keberangkatan</span><input class="input" name="origin" value="${esc(p.origin)}"></label>
        <div class="field full"><span>Daftar destinasi</span><div class="check-list">${ds.map((d) => `<label><input type="checkbox" name="dest" value="${esc(d.id)}" ${p.destIds.includes(d.id) ? 'checked' : ''}>${esc(d.name)}, ${esc(d.country)}</label>`).join('') || '<span class="muted">Belum ada destinasi untuk arah ini. Tambahkan di tab Destinasi.</span>'}</div></div>
        <label class="field"><span>Lama (hari)</span><input class="input" name="days" type="number" min="1" value="${p.days}"></label>
        <label class="field"><span>Makan per hari</span><input class="input" name="mealsPerDay" type="number" min="0" max="3" value="${p.mealsPerDay}"></label>
        <label class="field"><span>Harga darat per orang (Rp)</span><input class="input" name="landPrice" type="number" min="0" step="50000" value="${p.landPrice}"></label>
        <label class="field"><span>Harga tiket pesawat per orang (Rp)</span><input class="input" name="ticketPrice" type="number" min="0" step="50000" value="${p.ticketPrice}"></label>
        <div class="field full"><div class="note">Total per orang: <strong id="tot"></strong>. Harga tiket bisa diganti per tanggal di bawah.</div></div>
        <label class="field full"><span>Penginapan</span><input class="input" name="lodging" value="${esc(p.lodging)}"></label>
        <label class="field full"><span>Titik kumpul</span><input class="input" name="meetingPoint" value="${esc(p.meetingPoint)}" placeholder="Misalnya: Bandara Soekarno-Hatta Terminal 3, 3 jam sebelum terbang"></label>
        <label class="field"><span>Termasuk (satu per baris)</span><textarea class="input" name="includes" rows="6">${esc(p.includes.join('\n'))}</textarea></label>
        <label class="field"><span>Tidak termasuk (satu per baris)</span><textarea class="input" name="excludes" rows="6">${esc((p.excludes || []).join('\n'))}</textarea></label>
        <div class="field full"><span>Rencana perjalanan per hari</span><div id="days" style="display:grid;gap:10px">${p.itinerary.map((d, i) => `<fieldset class="part" data-day="${i}"><legend>Hari ${i + 1}</legend><div class="form-grid">
          <label class="field"><span>Judul</span><input class="input" data-k="title" value="${esc(d.title)}"></label>
          <label class="field"><span>Judul (Inggris)</span><input class="input" data-k="titleEn" value="${esc(d.titleEn)}"></label>
          <label class="field"><span>Keterangan</span><textarea class="input" data-k="desc" rows="2">${esc(d.desc)}</textarea></label>
          <label class="field"><span>Keterangan (Inggris)</span><textarea class="input" data-k="descEn" rows="2">${esc(d.descEn)}</textarea></label>
          </div><button type="button" class="btn btn-line btn-sm" data-rmday="${i}" style="margin-bottom:12px">Hapus hari ${i + 1}</button></fieldset>`).join('')}</div>
          <button type="button" class="btn btn-line btn-sm" id="addday" style="margin-top:10px">Tambah hari</button></div>
        <div class="field full"><span>Jadwal keberangkatan</span><div id="deps">${p.departures.map((d, i) => {
          const fl = ['go', 'back'].map((leg) => d.flights?.[leg]).filter(Boolean);
          return `<section class="dep-row" data-i="${i}">
          <header class="dep-head"><strong>Keberangkatan ${i + 1}</strong><span class="muted">${d.date ? `${S.tanggal(d.date)} – ${S.tanggal(S.addDays(d.date, Math.max(0, p.days - 1)))}` : 'Tanggal belum diisi'}</span>
            <span class="dep-seat">${d.booked || 0} dari ${d.seats} kursi terisi</span><button type="button" class="dep-rm" data-rm="${i}">Hapus</button></header>
          <div class="dep-body">
            <label class="field"><span>Tanggal berangkat</span><input class="input" type="date" data-k="date" value="${d.date}"></label>
            <label class="field"><span>Harga tiket khusus (Rp)</span><input class="input" type="number" min="0" step="50000" data-k="ticketPrice" value="${d.ticketPrice ?? ''}" placeholder="Pakai harga umum"></label>
            <label class="field"><span>Kursi</span><input class="input" type="number" min="1" data-k="seats" value="${d.seats}"></label>
            <label class="field"><span>Terisi</span><input class="input" type="number" min="0" data-k="booked" value="${d.booked || 0}"></label>
          </div>
          <div class="dep-fly">
            <div class="dep-fly-head"><strong>Penerbangan</strong><small class="muted">Isi setelah tiket dibeli. Selama kosong, customer tetap bisa memesan.</small></div>
            <div class="dep-fly-grid">
              <label class="field"><span>Nomor pesawat pergi</span><input class="input" data-k="flightGo" value="${esc(d.flightGo || '')}" placeholder="Misalnya GA874" autocapitalize="characters"></label>
              <label class="field"><span>Nomor pesawat pulang</span><input class="input" data-k="flightBack" value="${esc(d.flightBack || '')}" placeholder="Misalnya GA875" autocapitalize="characters"></label>
              <label class="field"><span>Tanggal pesawat pulang</span><input class="input" type="date" data-k="flightBackDate" value="${d.flightBackDate || ''}"><small class="muted">Kosong = hari terakhir trip</small></label>
            </div>
            ${fl.length ? `<ul class="dep-fly-info">${fl.map((x) => `<li>${esc(flightText(x))}</li>`).join('')}</ul>` : ''}
          </div></section>`;
        }).join('')}</div>
          <button type="button" class="btn btn-line btn-sm" id="adddep" style="margin-top:12px">Tambah tanggal</button></div>
        <div class="field"><span>Gambar sampul</span><input class="input" type="file" accept="image/*" id="img"><small class="muted">${p.image ? 'Sudah ada foto. ' : ''}Kalau kosong, dipakai foto destinasi pertama.</small>${p.image ? '<button type="button" class="btn btn-line btn-sm" id="rmimg" style="margin-top:6px">Hapus gambar</button>' : ''}</div>
        <div class="field"><span>Galeri (boleh pilih beberapa foto)</span><input class="input" type="file" accept="image/*" multiple id="gal"><small class="muted">${p.gallery.length} foto. Maksimal 24.</small></div>
        ${p.gallery.length ? `<div class="field full"><div class="gallery">${p.gallery.map((g, i) => `<div class="gal-item">${cover({ image: g }, 'Foto galeri ' + (i + 1))}<button type="button" class="btn btn-line btn-sm" data-rmgal="${i}">Hapus</button></div>`).join('')}</div></div>` : ''}
        <details class="field full en-box"><summary>Teks bahasa Inggris (untuk halaman /en, kosong = pakai teks Indonesia)</summary><div class="form-grid" style="margin-top:12px">
          <label class="field full"><span>Nama paket (Inggris)</span><input class="input" name="titleEn" value="${esc(p.titleEn)}" placeholder="Misalnya: Japan in Spring"></label>
          <label class="field full"><span>Penginapan (Inggris)</span><input class="input" name="lodgingEn" value="${esc(p.lodgingEn)}"></label>
          <label class="field full"><span>Titik kumpul (Inggris)</span><input class="input" name="meetingPointEn" value="${esc(p.meetingPointEn)}"></label>
          <label class="field"><span>Termasuk (Inggris, satu per baris)</span><textarea class="input" name="includesEn" rows="5">${esc((p.includesEn || []).join('\n'))}</textarea></label>
          <label class="field"><span>Tidak termasuk (Inggris, satu per baris)</span><textarea class="input" name="excludesEn" rows="5">${esc((p.excludesEn || []).join('\n'))}</textarea></label>
        </div></details>
        <div class="field full" style="display:flex;gap:22px;flex-wrap:wrap">
          <label class="switch"><input type="checkbox" name="allowSelfTicket" ${p.allowSelfTicket ? 'checked' : ''}> Customer boleh beli tiket sendiri</label>
          <label class="switch"><input type="checkbox" name="published" ${p.published ? 'checked' : ''}> Tampilkan di website</label>
        </div>
      </div>
      <div style="display:flex;gap:10px;margin-top:10px"><button class="btn btn-sun" type="submit">Simpan paket</button><button class="btn btn-line" type="button" id="cancel">Batal</button></div>
    </form>`;
    const f = $('#pf', pane);
    const enOpen = $('.en-box', f);
    if (draw.enOpen) enOpen.open = true;
    enOpen.ontoggle = () => { draw.enOpen = enOpen.open; };
    const grab = () => {
      const fd = new FormData(f);
      Object.assign(p, {
        title: fd.get('title').trim(), titleEn: fd.get('titleEn').trim(), direction: fd.get('direction'), origin: fd.get('origin').trim(),
        destIds: fd.getAll('dest'), days: Math.max(1, Number(fd.get('days')) || 1), mealsPerDay: Number(fd.get('mealsPerDay')) || 0,
        landPrice: Number(fd.get('landPrice')) || 0, ticketPrice: Number(fd.get('ticketPrice')) || 0, lodging: fd.get('lodging').trim(), lodgingEn: fd.get('lodgingEn').trim(),
        meetingPoint: fd.get('meetingPoint').trim(), meetingPointEn: fd.get('meetingPointEn').trim(),
        includes: lines(fd.get('includes')), excludes: lines(fd.get('excludes')), includesEn: lines(fd.get('includesEn')), excludesEn: lines(fd.get('excludesEn')),
        allowSelfTicket: !!fd.get('allowSelfTicket'), published: !!fd.get('published'),
      });
      $$('.dep-row', f).forEach((r) => {
        const d = p.departures[Number(r.dataset.i)];
        $$('[data-k]', r).forEach((inp) => { const k = inp.dataset.k; d[k] = TEXT_KEYS.includes(k) ? inp.value.trim().toUpperCase() : inp.value === '' ? (k === 'ticketPrice' ? null : 0) : Number(inp.value); });
      });
      $$('[data-day]', f).forEach((r) => { const d = p.itinerary[Number(r.dataset.day)]; $$('[data-k]', r).forEach((inp) => { d[inp.dataset.k] = inp.value.trim(); }); });
    };
    const total = () => { $('#tot', f).textContent = S.rupiah((Number(f.landPrice.value) || 0) + (Number(f.ticketPrice.value) || 0)); };
    total();
    f.addEventListener('input', total);
    f.direction.onchange = () => { grab(); p.destIds = []; draw(); };
    $('#adddep', f).onclick = () => { grab(); const last = p.departures[p.departures.length - 1]; p.departures.push({ id: S.newId('d'), date: last ? S.addDays(last.date, 30) : new Date().toISOString().slice(0, 10), seats: last?.seats || 20, booked: 0, ticketPrice: null }); draw(); };
    $$('[data-rm]', f).forEach((b) => (b.onclick = async () => {
      grab();
      const d = p.departures[Number(b.dataset.rm)];
      if (d.booked > 0 && !(await ask(`Hapus keberangkatan ${S.tanggal(d.date)}? Sudah ada ${d.booked} kursi terisi. Pesanan yang ada tetap tersimpan, tapi tanggal ini hilang dari website.`, 'Hapus tanggal'))) return;
      p.departures.splice(Number(b.dataset.rm), 1); draw();
    }));
    $('#addday', f).onclick = () => { grab(); p.itinerary.push({ title: '', desc: '', titleEn: '', descEn: '' }); draw(); };
    $$('[data-rmday]', f).forEach((b) => (b.onclick = () => { grab(); p.itinerary.splice(Number(b.dataset.rmday), 1); draw(); }));
    $('#img', f).onchange = async (e) => { const file = e.target.files[0]; if (!file) return; grab(); if (await send(async () => { p.image = await S.uploadImage(await shrink(file)); })) { toast('Gambar siap. Jangan lupa simpan.'); draw(); } };
    $('#rmimg', f) && ($('#rmimg', f).onclick = () => { grab(); p.image = ''; draw(); });
    $('#gal', f).onchange = async (e) => {
      const files = [...e.target.files].slice(0, 24 - p.gallery.length); if (!files.length) return; grab();
      e.target.disabled = true;
      for (const file of files) { if (!(await send(async () => { p.gallery.push(await S.uploadImage(await shrink(file))); }))) break; }
      toast('Foto galeri siap. Jangan lupa simpan.'); draw();
    };
    $$('[data-rmgal]', f).forEach((b) => (b.onclick = () => { grab(); p.gallery.splice(Number(b.dataset.rmgal), 1); draw(); }));
    $('#cancel', f).onclick = redraw;
    f.onsubmit = async (e) => {
      e.preventDefault(); grab();
      if (!p.title) return toast('Isi nama paket dulu.');
      if (!p.destIds.length) return toast('Pilih minimal satu destinasi.');
      if (p.departures.some((d) => !d.date)) return toast('Ada tanggal keberangkatan yang kosong.');
      p.departures.sort((a, b) => a.date.localeCompare(b.date));
      if (await submitting(f, () => S.savePackage(p))) { toast('Paket tersimpan.'); redraw(); }
    };
  };
  draw();
  window.scrollTo(0, 0);
}

// ---------- destinations ----------
function listDests(pane, redraw) {
  const s = S.load();
  pane.innerHTML = head('Destinasi ini dipakai untuk paket open trip. Custom trip diatur di menu Master custom trip.', '<button class="btn btn-sun" id="addd">Tambah destinasi</button>') +
    mt.table([{ t: 'Destinasi' }, { t: 'Arah' }, { t: 'Lama', r: 1 }, { t: 'Private / orang', r: 1 }, { t: 'Tiket / orang', r: 1 }, { t: 'Persyaratan' }, { t: 'Aksi', r: 1 }],
      s.destinations.map((d) => `<tr>${mt.media(cover(d, d.name), d.name, d.country)}${mt.text(DIR_SHORT[d.direction])}${mt.num(`${d.days} hari`)}${mt.money(d.privatePrice)}${mt.money(d.privateTicket)}
        ${mt.pill(!!d.requirements, 'Lengkap', 'Belum diisi')}${mt.acts(mt.btn(`data-edit="${esc(d.id)}"`, 'Ubah'), mt.btn(`data-del="${esc(d.id)}"`, 'Hapus', BIN, ' is-del'))}</tr>`),
      'Belum ada destinasi. Tambah destinasi pertama Anda.');
  $('#addd').onclick = () => editDest(pane, null, redraw);
  $$('[data-edit]', pane).forEach((b) => (b.onclick = () => editDest(pane, b.dataset.edit, redraw)));
  $$('[data-del]', pane).forEach((b) => (b.onclick = async () => {
    const d = S.getDest(b.dataset.del);
    const used = s.packages.filter((p) => p.destIds.includes(d.id));
    if (used.length) return toast(`${d.name} masih dipakai di ${used.length} paket. Lepas dulu dari paket itu.`);
    if (!(await ask(`Hapus destinasi ${d.name}?`, 'Hapus destinasi'))) return;
    if (await send(() => S.deleteDest(d.id))) redraw();
  }));
}

function editDest(pane, id, redraw) {
  const s = S.load();
  const orig = id ? S.getDest(id) : null;
  sub(pane, orig ? orig.name : 'Destinasi baru');
  const d = JSON.parse(JSON.stringify(orig || { id: S.newId('t'), name: '', nameEn: '', country: '', countryEn: '', direction: 'out', days: 3, privatePrice: 4000000, privateTicket: 3000000, desc: '', descEn: '', requirements: '', requirementsEn: '', art: 'gate', image: '' }));
  const draw = () => {
    pane.innerHTML = `<form class="block" id="df"><h2>${orig ? 'Ubah destinasi' : 'Destinasi baru'}</h2>
      <div class="form-grid">
        <label class="field"><span>Nama destinasi</span><input class="input" name="name" value="${esc(d.name)}" required placeholder="Misalnya: Tokyo"></label>
        <label class="field"><span>Negara</span><input class="input" name="country" value="${esc(d.country)}"></label>
        <div class="field full"><span>Lokasi di peta rute beranda</span><div class="form-grid" style="grid-template-columns:2fr 1fr 1fr .8fr">
          <label class="field"><span>Cari kota</span><input class="input" id="cityq" list="citylist" placeholder="Ketik nama kota, mis. Tokyo" autocomplete="off"><datalist id="citylist">${CITIES.map((c) => `<option value="${esc(cityLabel(c))}">`).join('')}</datalist></label>
          <label class="field"><span>Lintang</span><input class="input" name="lat" inputmode="decimal" value="${d.lat ?? ''}" placeholder="35.69"></label>
          <label class="field"><span>Bujur</span><input class="input" name="lon" inputmode="decimal" value="${d.lon ?? ''}" placeholder="139.69"></label>
          <label class="field"><span>Bandara</span><input class="input" name="airport" maxlength="3" value="${esc(d.airport || '')}" placeholder="HND" autocapitalize="characters"></label>
        </div><small class="muted">Pilih kota dari daftar untuk mengisi otomatis, atau isi lintang/bujur sendiri (dari Google Maps). Kosong = tidak tampil di peta.</small></div>
        <label class="field"><span>Arah perjalanan</span><select class="input" name="direction"><option value="out" ${d.direction === 'out' ? 'selected' : ''}>${DIR_LONG.out}</option><option value="in" ${d.direction === 'in' ? 'selected' : ''}>${DIR_LONG.in}</option></select></label>
        <label class="field"><span>Lama untuk private trip (hari)</span><input class="input" name="days" type="number" min="1" value="${d.days}"></label>
        <label class="field"><span>Harga private per orang (Rp)</span><input class="input" name="privatePrice" type="number" min="0" step="50000" value="${d.privatePrice}"></label>
        <label class="field"><span>Harga coret per orang (Rp, opsional)</span><input class="input" name="privateStrike" type="number" min="0" step="50000" value="${d.privateStrike || ''}"><small class="muted">Tampil dicoret di atas harga private di halaman Private trip. Harus lebih besar dari harga private. Kosongkan kalau tidak ada. Hanya tampilan, tidak mengubah hitungan harga.</small></label>
        <label class="field"><span>Perkiraan tiket per orang (Rp)</span><input class="input" name="privateTicket" type="number" min="0" step="50000" value="${d.privateTicket}"></label>
        <label class="field full"><span>Deskripsi singkat</span><textarea class="input" name="desc" rows="3">${esc(d.desc)}</textarea></label>
        <label class="field full"><span>Persyaratan (visa, dokumen)</span><textarea class="input" name="requirements" rows="3" placeholder="Kosong = tampil teks umum: paspor berlaku minimal 6 bulan">${esc(d.requirements)}</textarea></label>
        <div class="field"><span>Foto destinasi (wajib)</span><input class="input" type="file" accept="image/*" id="img"><small class="muted">${d.image ? 'Sudah ada foto.' : 'Pakai foto asli, misalnya dari Pexels.'}</small>${d.image ? '<button type="button" class="btn btn-line btn-sm" id="rmimg" style="margin-top:6px">Hapus gambar</button>' : ''}</div>
        <div class="field"><span>Foto latar halaman Destinasi (opsional)</span><input class="input" type="file" accept="image/*" id="bgimg"><small class="muted">${d.bgImage ? 'Sudah ada foto latar.' : 'Kosong = pakai foto destinasi. Pilih foto lebar (landscape) yang cerah, minimal 1600 px.'}</small>${d.bgImage ? '<button type="button" class="btn btn-line btn-sm" id="rmbg" style="margin-top:6px">Hapus foto latar</button>' : ''}</div>
        <details class="field full en-box"><summary>Teks bahasa Inggris (untuk halaman /en, kosong = pakai teks Indonesia)</summary><div class="form-grid" style="margin-top:12px">
          <label class="field"><span>Nama destinasi (Inggris)</span><input class="input" name="nameEn" value="${esc(d.nameEn)}" placeholder="Kosongkan kalau sama"></label>
          <label class="field"><span>Negara (Inggris)</span><input class="input" name="countryEn" value="${esc(d.countryEn)}" placeholder="Misalnya: Japan"></label>
          <label class="field full"><span>Deskripsi (Inggris)</span><textarea class="input" name="descEn" rows="3">${esc(d.descEn)}</textarea></label>
          <label class="field full"><span>Persyaratan (Inggris)</span><textarea class="input" name="requirementsEn" rows="3">${esc(d.requirementsEn)}</textarea></label>
        </div></details>
      </div>
      <div style="display:flex;gap:10px;margin-top:10px"><button class="btn btn-sun">Simpan destinasi</button><button class="btn btn-line" type="button" id="cancel">Batal</button></div></form>`;
    const f = $('#df', pane);
    const grab = () => { const fd = new FormData(f); Object.assign(d, { name: fd.get('name').trim(), nameEn: fd.get('nameEn').trim(), country: fd.get('country').trim(), lat: fd.get('lat').trim(), lon: fd.get('lon').trim(), airport: fd.get('airport').trim().toUpperCase(), countryEn: fd.get('countryEn').trim(), direction: fd.get('direction'), days: Math.max(1, Number(fd.get('days')) || 1), privatePrice: Number(fd.get('privatePrice')) || 0, privateStrike: Number(fd.get('privateStrike')) || 0, privateTicket: Number(fd.get('privateTicket')) || 0, desc: fd.get('desc').trim(), descEn: fd.get('descEn').trim(), requirements: fd.get('requirements').trim(), requirementsEn: fd.get('requirementsEn').trim() }); };
    $('#img', f).onchange = async (e) => { const file = e.target.files[0]; if (!file) return; grab(); if (await send(async () => { d.image = await S.uploadImage(await shrink(file)); })) draw(); };
    $('#rmimg', f) && ($('#rmimg', f).onclick = () => { grab(); d.image = ''; draw(); });
    // wide background for the Destinasi page: kept larger than card photos
    $('#bgimg', f).onchange = async (e) => { const file = e.target.files[0]; if (!file) return; grab(); if (await send(async () => { d.bgImage = await S.uploadImage(await shrink(file, 2000)); })) { toast('Foto latar siap. Jangan lupa simpan.'); draw(); } };
    $('#rmbg', f) && ($('#rmbg', f).onclick = () => { grab(); d.bgImage = ''; draw(); });
    $('#cancel', f).onclick = redraw;
    // picking a city from the list fills the map position and airport
    $('#cityq', f).onchange = (e) => { const c = findCity(e.target.value); if (c) { f.lat.value = c.lat; f.lon.value = c.lon; f.airport.value = c.code; } };
    f.onsubmit = async (e) => {
      e.preventDefault(); grab();
      if (!d.name) return toast('Isi nama destinasi dulu.');
      if (!d.image) return toast('Tambahkan foto destinasi dulu.');
      if (orig && orig.direction !== d.direction && s.packages.some((p) => p.destIds.includes(d.id) && p.direction !== d.direction)) return toast('Destinasi ini dipakai paket dengan arah lain. Ubah paketnya dulu.');
      if (await submitting(f, () => S.saveDest(d))) { toast('Destinasi tersimpan.'); redraw(); }
    };
  };
  draw();
  window.scrollTo(0, 0);
}

// ---------- master data tables ----------
// Every master table looks the same: light header row with small grey labels, the name in bold with a grey line
// under it, codes in monospace, amounts on the right, a status pill and "Ubah" on the right, a short help line under
// the table. Add and edit forms open in the same tab (with the back bar) as a card of the same look.
const PENCIL = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20h4L19 9l-4-4L4 16zM14 6l4 4"/></svg>';
const mt = {
  table: (cols, rows, empty, help = '') => `<div class="mt-card"><div class="mt-scroll"><table class="mt"><thead><tr>${cols.map((c) => `<th${c.r ? ' class="r"' : ''}>${c.t}</th>`).join('')}</tr></thead>
    <tbody>${rows.length ? rows.join('') : `<tr><td colspan="${cols.length}" class="mt-empty">${empty}</td></tr>`}</tbody></table></div></div>${help ? `<p class="mt-help">${help}</p>` : ''}`,
  name: (title, line) => `<td><div class="mt-name"><strong>${esc(title)}</strong>${line ? `<small>${esc(line)}</small>` : ''}</div></td>`,
  two: (top, code) => `<td><div class="mt-two"><span>${esc(top)}</span>${code ? `<code class="mt-mono">${esc(code)}</code>` : ''}</div></td>`,
  text: (t) => `<td>${t === '' || t == null ? '<span class="mt-dash">-</span>' : esc(t)}</td>`,
  mono: (t) => `<td>${t ? `<code class="mt-mono">${esc(t)}</code>` : '<span class="mt-dash">-</span>'}</td>`,
  num: (t) => `<td class="r">${esc(t)}</td>`,
  money: (n) => `<td class="r">${S.rupiah(n)}</td>`,
  pill: (on, yes = 'Aktif', no = 'Nonaktif') => `<td><span class="mt-pill${on ? '' : ' is-off'}">${on ? yes : no}</span></td>`,
  act: (attr) => `<td class="r"><button type="button" class="mt-act" ${attr}>${PENCIL}<span>Ubah</span></button></td>`,
  // photo + name + grey line
  media: (img, title, line) => `<td><div class="mt-media"><div class="cover mt-thumb">${img}</div><div class="mt-name"><strong>${esc(title)}</strong>${line ? `<small>${esc(line)}</small>` : ''}</div></div></td>`,
  acts: (...items) => `<td class="r"><div class="mt-acts">${items.join('')}</div></td>`,
  btn: (attr, label, icon = PENCIL, cls = '') => `<button type="button" class="mt-act${cls}" ${attr} aria-label="${label}">${icon}<span>${label}</span></button>`,
  link: (href, label, icon) => `<a class="mt-act" href="${href}" target="_blank" rel="noopener" aria-label="${label}">${icon}<span>${label}</span></a>`,
};
// column names on each cell, so a table can read as cards on a phone
function labelTables() {
  document.querySelectorAll('.os table.mt:not([data-l])').forEach((t) => {
    const names = [...(t.tHead?.rows[0]?.cells || [])].map((c) => c.textContent.trim());
    [...t.tBodies].forEach((tb) => [...tb.rows].forEach((r) => [...r.cells].forEach((c, i) => { if (!c.colSpan || c.colSpan === 1) c.dataset.l = names[i] || ''; })));
    t.dataset.l = '1';
  });
}
if (typeof MutationObserver !== 'undefined') new MutationObserver(() => labelTables()).observe(document.documentElement, { childList: true, subtree: true });
const EYE = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="2.8"/></svg>';
const BIN = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4.5 7h15M9.5 7V4.5h5V7M6.5 7l1 12.5h9l1-12.5"/></svg>';
// form card: title strip, fields, then Hapus (when editing) on the left and Batal/Simpan on the right
const mtForm = (title, body, { del = '', note = '' } = {}) => `<form class="mt-card mt-form" novalidate>
  <div class="mt-form-head"><h2>${title}</h2></div>
  <div class="mt-form-body"><div class="form-grid">${body}</div>${note ? `<p class="mt-help">${note}</p>` : ''}</div>
  <div class="mt-form-foot">${del ? `<button type="button" class="btn btn-line btn-sm mt-del" data-del>${del}</button>` : '<span></span>'}<span class="mt-form-btns"><button type="button" class="btn btn-line" data-cancel>Batal</button><button class="btn btn-sun">Simpan</button></span></div></form>`;
const fld = (label, input, hint = '', full = false) => `<label class="field${full ? ' full' : ''}"><span>${label}</span>${input}${hint ? `<small class="muted">${hint}</small>` : ''}</label>`;
const inpt = (name, v, attrs = '') => `<input class="input" name="${name}" value="${esc(v ?? '')}" ${attrs}>`;
const numIn = (name, v, attrs = '') => `<input class="input" name="${name}" type="number" inputmode="decimal" value="${v ?? ''}" ${attrs}>`;
const opts = (list, v) => list.map(([k, t]) => `<option value="${esc(k)}"${k === v ? ' selected' : ''}>${esc(t)}</option>`).join('');
const nOr = (v, d) => (v === '' || v == null || Number.isNaN(Number(v)) ? d : Number(v));
// straight-line distance in km (same as App\Libraries\Geo::km)
function km(a, b) {
  if (a?.lat == null || b?.lat == null) return null;
  const r = Math.PI / 180;
  const h = Math.sin((b.lat - a.lat) * r / 2) ** 2 + Math.cos(a.lat * r) * Math.cos(b.lat * r) * Math.sin((b.lon - a.lon) * r / 2) ** 2;
  return Math.round(6371 * 2 * Math.asin(Math.min(1, Math.sqrt(h))));
}
const like = (q, ...texts) => !q || texts.some((t) => String(t || '').toLowerCase().includes(q.toLowerCase()));

// free world list (GeoNames + OurAirports), asked once per panel visit
let geoInfo = null;
async function geoList() {
  if (!geoInfo) { try { geoInfo = await S.geoCountries(); } catch (e) { geoInfo = { ready: false, countries: [], credit: '' }; } }
  return geoInfo;
}
const GEO_EMPTY = 'Data negara dan kota dunia belum diisi di server. Jalankan <code>php spark geo:import</code> sekali (gratis, dari GeoNames dan OurAirports), lalu buka lagi menu ini. Sampai itu, semua kolom tetap bisa diisi manual.';

// ---------- custom trip master data: countries, regions, cities, attractions, travel times, limits ----------
// The customer's builder follows these numbers (public/js/customtrip.js); the server checks them again.
// Every change saves the whole country through the same endpoint (Trips::saveCustomCountry), which checks it all.
const hrs = (n) => String(Math.round(Number(n) * 10) / 10).replace('.', ',');
const CT_TABS = { negara: 'Negara', wilayah: 'Wilayah', kota: 'Kota', wisata: 'Tempat wisata', rute: 'Rute antar kota', aturan: 'Aturan trip' };
const CT_ADD = { negara: 'Tambah negara', wilayah: 'Tambah wilayah', kota: 'Tambah kota', wisata: 'Tambah tempat wisata', rute: 'Tambah rute' };
const ctView = { tab: 'negara', country: '', q: '' }; // kept while the panel is open
const ctList = () => S.load().custom || [];
const ctGet = (id) => JSON.parse(JSON.stringify(ctList().find((x) => x.id === id) || null));
const cityOf = (c, id) => c.cities.find((x) => x.id === id);
const regionOf = (c, id) => c.regions.find((x) => x.id === id);

const CT_TABLE = {
  negara: (list, q) => mt.table([{ t: 'Negara' }, { t: 'Kode' }, { t: 'Isi' }, { t: 'Lama trip', r: 1 }, { t: 'Min. orang', r: 1 }, { t: 'Tiket PP / orang', r: 1 }, { t: 'Status' }, { t: 'Aksi', r: 1 }],
    list.filter((c) => like(q, c.name, c.nameEn, c.iso2)).map((c) => `<tr>${mt.name(c.name, DIR_LONG[c.direction])}${mt.mono(c.iso2)}
      <td><div class="mt-two"><span>${c.regions.length} wilayah · ${c.cities.length} kota</span><small>${c.spots.length} tempat wisata · ${c.legs.length} rute</small></div></td>
      ${mt.num(`${c.minDays}–${c.maxDays} hari`)}${mt.num(c.minPax)}${mt.money(c.ticketPrice)}${mt.pill(c.active)}${mt.act(`data-e="negara|${esc(c.id)}"`)}</tr>`),
    'Belum ada negara. Tambah sendiri, atau muat contoh China dan Korea lalu ubah sesuai kebutuhan.',
    'Negara nonaktif tidak tampil di halaman Custom trip. Customer memilih satu negara, lalu satu kota per hari. Permintaannya masuk ke Pesanan untuk Anda setujui.'),
  wilayah: (list, q) => mt.table([{ t: 'Wilayah' }, { t: 'Negara' }, { t: 'Kode provinsi' }, { t: 'Kota', r: 1 }, { t: 'Bandara internasional' }, { t: 'Aksi', r: 1 }],
    list.flatMap((c) => c.regions.filter((r) => like(q, r.name, r.nameEn)).map((r) => {
      const cs = c.cities.filter((x) => x.regionId === r.id);
      const air = cs.filter((x) => x.intlAirport).map((x) => x.name + (x.airport ? ` (${x.airport})` : '')).join(', ');
      return `<tr>${mt.name(r.name, r.nameEn || 'Nama Inggris belum diisi')}${mt.text(c.name)}${mt.mono(r.geoCode)}${mt.num(cs.length)}${mt.text(air)}${mt.act(`data-e="wilayah|${esc(c.id)}|${esc(r.id)}"`)}</tr>`;
    })), 'Belum ada wilayah.',
    'Kota yang berdekatan dikelompokkan dalam satu wilayah. Satu trip hanya di satu wilayah, kecuali trip yang cukup panjang (lihat Aturan trip).'),
  kota: (list, q) => mt.table([{ t: 'Kota' }, { t: 'Negara' }, { t: 'Bandara' }, { t: 'Tempat wisata', r: 1 }, { t: 'Rute', r: 1 }, { t: 'Harga per hari', r: 1 }, { t: 'Aksi', r: 1 }],
    list.flatMap((c) => c.cities.filter((x) => like(q, x.name, x.nameEn, x.airport)).map((x) => `<tr>${mt.name(x.name, regionOf(c, x.regionId)?.name || '')}${mt.text(c.name)}
      ${mt.two(x.intlAirport ? 'Internasional' : x.airport ? 'Domestik' : 'Tidak ada', x.airport)}${mt.num(c.spots.filter((y) => y.cityId === x.id).length)}
      ${mt.num(c.legs.filter((l) => l.a === x.id || l.b === x.id).length)}${mt.money(x.dayPrice)}${mt.act(`data-e="kota|${esc(c.id)}|${esc(x.id)}"`)}</tr>`)),
    'Belum ada kota.', 'Harga per hari mencakup hotel, pemandu, dan kendaraan per orang. Hari pertama dan terakhir trip harus di kota dengan bandara internasional.'),
  wisata: (list, q) => mt.table([{ t: 'Tempat wisata' }, { t: 'Negara' }, { t: 'Lama kunjungan', r: 1 }, { t: 'Tiket / orang', r: 1 }, { t: 'Aksi', r: 1 }],
    list.flatMap((c) => c.spots.filter((x) => like(q, x.name, x.nameEn, cityOf(c, x.cityId)?.name)).map((x) => {
      const city = cityOf(c, x.cityId);
      return `<tr>${mt.name(x.name, [city?.name, regionOf(c, city?.regionId)?.name].filter(Boolean).join(' · '))}${mt.text(c.name)}${mt.num(hrs(x.hours) + ' jam')}
        ${x.price ? mt.money(x.price) : mt.num('Gratis')}${mt.act(`data-e="wisata|${esc(c.id)}|${esc(x.id)}"`)}</tr>`;
    })), 'Belum ada tempat wisata.', 'Lama kunjungan dipakai untuk menghitung apakah satu hari masih cukup (batas jam per hari ada di Aturan trip). Tiket per orang.'),
  rute: (list, q) => mt.table([{ t: 'Rute' }, { t: 'Negara' }, { t: 'Jarak garis lurus', r: 1 }, { t: 'Waktu tempuh', r: 1 }, { t: 'Harga / orang', r: 1 }, { t: 'Jenis' }, { t: 'Aksi', r: 1 }],
    list.flatMap((c) => c.legs.map((l, i) => [l, i]).filter(([l]) => like(q, cityOf(c, l.a)?.name, cityOf(c, l.b)?.name, l.mode)).map(([l, i]) => {
      const a = cityOf(c, l.a); const b = cityOf(c, l.b); const d = km(a, b);
      const far = l.hours > c.longLegHours;
      return `<tr>${mt.name(`${a?.name || '?'} ↔ ${b?.name || '?'}`, l.mode || 'Moda belum diisi')}${mt.text(c.name)}${mt.num(d == null ? '-' : `${d.toLocaleString('id-ID')} km`)}${mt.num(hrs(l.hours) + ' jam')}${mt.money(l.price)}
        <td>${far ? `<span class="mt-pill is-warn">${c.longLegMode === 'block' ? 'Tidak bisa disambung' : 'Hari perjalanan'}</span>` : '<span class="mt-pill">Biasa</span>'}</td>${mt.act(`data-e="rute|${esc(c.id)}|${i}"`)}</tr>`;
    })), 'Belum ada rute antar kota.', 'Hanya kota yang punya rute di sini yang bisa disambung di hari berikutnya. Rute di atas batas perjalanan jauh mengikuti Aturan trip.'),
  aturan: (list, q) => mt.table([{ t: 'Negara' }, { t: 'Lama trip', r: 1 }, { t: 'Min. orang', r: 1 }, { t: 'Pesan paling lambat', r: 1 }, { t: 'Jam / hari', r: 1 }, { t: 'Tempat / hari', r: 1 }, { t: 'Perjalanan jauh' }, { t: 'Dua wilayah' }, { t: 'Aksi', r: 1 }],
    list.filter((c) => like(q, c.name)).map((c) => `<tr>${mt.name(c.name, DIR_LONG[c.direction])}${mt.num(`${c.minDays}–${c.maxDays} hari`)}${mt.num(c.minPax)}${mt.num(`${c.leadDays} hari`)}
      ${mt.num(hrs(c.maxHoursDay) + ' jam')}${mt.num(c.maxSpotsDay)}${mt.two(`di atas ${hrs(c.longLegHours)} jam`, c.longLegMode === 'block' ? 'tidak boleh' : `hari perjalanan, ${c.travelDaySpots} tempat`)}
      ${mt.text(c.twoRegionDays ? `mulai ${c.twoRegionDays} hari` : 'Selalu satu wilayah')}${mt.act(`data-e="aturan|${esc(c.id)}"`)}</tr>`),
    'Belum ada negara.', 'Angka ini menjaga supaya customer tidak memilih tempat yang terlalu jauh di hari yang sama. Server mengecek aturan yang sama saat permintaan dikirim.'),
};

function listCustom(pane, redraw) {
  const list = ctList();
  if (ctView.country && !list.some((c) => c.id === ctView.country)) ctView.country = '';
  const pick = ctView.tab !== 'negara' && ctView.tab !== 'aturan';
  const shown = () => list.filter((c) => !pick || !ctView.country || c.id === ctView.country);
  pane.innerHTML = `<div class="mt-tools">
      <div class="seg mt-tabs" role="group" aria-label="Master data custom trip">${Object.entries(CT_TABS).map(([k, v]) => `<button type="button" data-ctab="${k}" aria-pressed="${k === ctView.tab}">${v}</button>`).join('')}</div>
      <div class="mt-tools-r">
        ${pick ? `<select class="input" id="ctc" aria-label="Negara"><option value="">Semua negara</option>${opts(list.map((c) => [c.id, c.name]), ctView.country)}</select>` : ''}
        <input class="input" type="search" id="ctq" placeholder="Cari nama" aria-label="Cari nama" value="${esc(ctView.q)}">
        ${ctView.tab === 'negara' ? '<button class="btn btn-line" id="ctdemo" type="button">Muat contoh China dan Korea</button>' : ''}
        ${ctView.tab === 'kota' ? '<button class="btn btn-line" id="ctimp" type="button">Impor dari data dunia</button>' : ''}
        ${CT_ADD[ctView.tab] ? `<button class="btn btn-sun" id="ctadd" type="button"${ctView.tab !== 'negara' && !list.length ? ' disabled' : ''}>${CT_ADD[ctView.tab]}</button>` : ''}
      </div></div>
    <div id="ctt">${CT_TABLE[ctView.tab](shown(), ctView.q)}</div>`;
  const bindRows = () => $$('[data-e]', pane).forEach((b) => (b.onclick = () => {
    const [k, cid, x] = b.dataset.e.split('|');
    CT_EDIT[k](pane, cid, x, redraw);
  }));
  bindRows();
  $$('[data-ctab]', pane).forEach((b) => (b.onclick = () => { ctView.tab = b.dataset.ctab; ctView.q = ''; listCustom(pane, redraw); }));
  $('#ctc', pane) && ($('#ctc', pane).onchange = (e) => { ctView.country = e.target.value; listCustom(pane, redraw); });
  $('#ctq', pane).oninput = (e) => { ctView.q = e.target.value; $('#ctt', pane).innerHTML = CT_TABLE[ctView.tab](shown(), ctView.q); bindRows(); };
  $('#ctadd', pane) && ($('#ctadd', pane).onclick = () => CT_EDIT[ctView.tab](pane, ctView.tab === 'negara' ? null : ctView.country || list[0].id, null, redraw));
  $('#ctimp', pane) && ($('#ctimp', pane).onclick = () => importCities(pane, ctView.country || '', redraw));
  $('#ctdemo', pane) && ($('#ctdemo', pane).onclick = async () => {
    if (!(await ask('Muat contoh China dan Korea Selatan? Negara contoh dengan ID yang sama akan ditimpa. Negara lain dan pesanan tidak berubah.', 'Muat contoh'))) return;
    if (await send(S.customDemo)) { toast('Contoh China dan Korea dimuat.'); redraw(); }
  });
}

// shows a form in the tab and wires Batal, Hapus and Simpan; save(f) returns a promise or false (when the form is not ready)
function showForm(pane, crumb, html, { save, del, redraw, after }) {
  sub(pane, crumb);
  pane.innerHTML = html;
  const f = $('form', pane);
  $('[data-cancel]', f).onclick = redraw;
  if (del) $('[data-del]', f).onclick = del;
  f.onsubmit = async (e) => {
    e.preventDefault();
    const job = save(f);
    if (!job) return;
    if (await submitting(f, () => job)) { toast('Tersimpan.'); redraw(); }
  };
  after?.(f);
  window.scrollTo(0, 0);
  return f;
}
// a new region/city/attraction/route belongs to a country: pick it first when the list shows several
const countryPick = (cid) => fld('Negara', `<select class="input" name="cid">${opts(ctList().map((c) => [c.id, c.name]), cid)}</select>`);
const onCountry = (f, redo) => f.cid && (f.cid.onchange = () => redo(f.cid.value));

function blankCustom() {
  const r = S.newId('r'); const c = S.newId('c');
  return { id: S.newId('ct'), name: '', nameEn: '', iso2: '', direction: 'out', active: false, image: '', desc: '', descEn: '', ticketPrice: 7000000,
    minDays: 4, maxDays: 10, minPax: 2, leadDays: 30, maxHoursDay: 8, maxSpotsDay: 4, longLegHours: 4, longLegMode: 'travel', travelDaySpots: 1, twoRegionDays: 7,
    regions: [{ id: r, name: '', nameEn: '', geoCode: '' }], cities: [{ id: c, regionId: r, name: '', nameEn: '', intlAirport: true, airport: '', dayPrice: 1500000, geoId: null, lat: null, lon: null }], spots: [], legs: [] };
}

const CT_EDIT = {
  // country: names, ISO code (links it to the world list), direction, ticket estimate, photo, shown or not.
  // A new country also needs its first city with an international airport, because a trip starts and ends there.
  negara(pane, id, _x, redraw) {
    const orig = id ? ctGet(id) : null;
    const c = orig || blankCustom();
    const first = c.cities[0]; const firstReg = c.regions[0];
    const html = mtForm(orig ? `Ubah negara ${esc(c.name)}` : 'Negara baru', `
      <div class="field full mt-geo" hidden><span>Ambil dari data dunia</span><input class="input" id="geoc" list="geoc-list" placeholder="Ketik nama negara, misalnya Jepang" autocomplete="off"><datalist id="geoc-list"></datalist><small class="muted">Mengisi nama, nama Inggris, dan kode negara${orig ? '' : ', juga ibu kota sebagai kota pertama'}.</small></div>
      ${fld('Nama negara', inpt('name', c.name, 'required placeholder="Misalnya: China"'))}
      ${fld('Nama (Inggris)', inpt('nameEn', c.nameEn, 'placeholder="China"'))}
      ${fld('Kode negara (ISO)', inpt('iso2', c.iso2, 'maxlength="2" class="input mt-mono-in" placeholder="CN" autocapitalize="characters"'), 'Dua huruf. Dipakai untuk mengimpor kota dari data dunia.')}
      ${fld('Arah perjalanan', `<select class="input" name="direction">${opts([['out', DIR_LONG.out], ['in', DIR_LONG.in]], c.direction)}</select>`)}
      ${fld('Perkiraan tiket pesawat pulang pergi per orang (Rp)', numIn('ticketPrice', c.ticketPrice, 'min="0" step="50000"'))}
      <label class="check-row" style="align-self:end"><input type="checkbox" name="active"${c.active ? ' checked' : ''}><span>Aktif, tampil di halaman Custom trip</span></label>
      ${fld('Deskripsi singkat', `<textarea class="input" name="desc" rows="2">${esc(c.desc)}</textarea>`, '', true)}
      ${fld('Deskripsi (Inggris)', `<textarea class="input" name="descEn" rows="2">${esc(c.descEn)}</textarea>`, '', true)}
      <div class="field full"><span>Foto negara</span><input class="input" type="file" accept="image/*" id="img"><small class="muted" id="imgnote">${c.image ? 'Sudah ada foto. Pilih file lain untuk mengganti.' : 'Opsional. Pakai foto asli.'}</small></div>
      ${orig ? '' : `<div class="field full mt-sec"><span>Kota pertama</span><small class="muted">Kota dengan bandara internasional, tempat trip dimulai dan berakhir. Kota lain ditambah sesudahnya di tab Kota.</small></div>
      ${fld('Wilayah', inpt('r0', firstReg.name, 'required placeholder="Misalnya: Beijing dan sekitarnya"'))}
      ${fld('Kota', inpt('c0', first.name, 'required placeholder="Misalnya: Beijing"'))}
      ${fld('Kode bandara', inpt('a0', first.airport, 'maxlength="3" class="input mt-mono-in" placeholder="PEK" autocapitalize="characters"'))}
      ${fld('Harga per hari per orang (Rp)', numIn('p0', first.dayPrice, 'min="0" step="50000"'), 'Hotel, pemandu, dan kendaraan.')}`}`,
    { del: orig ? 'Hapus negara' : '' });
    showForm(pane, orig ? c.name : 'Negara baru', html, {
      redraw,
      del: async () => {
        if (!(await ask(`Hapus ${c.name} dari custom trip? Semua wilayah, kota, tempat wisata, dan rutenya ikut terhapus. Pesanan yang sudah masuk tetap tersimpan.`, 'Hapus negara'))) return;
        if (await send(() => S.deleteCustom(c.id))) { toast('Negara dihapus.'); redraw(); }
      },
      save: (f) => {
        const v = Object.fromEntries(new FormData(f));
        Object.assign(c, { name: v.name.trim(), nameEn: v.nameEn.trim(), iso2: v.iso2.trim().toUpperCase(), direction: v.direction, ticketPrice: nOr(v.ticketPrice, 0),
          active: !!v.active, desc: v.desc, descEn: v.descEn });
        if (!c.name) return toast('Isi nama negara dulu.'), false;
        if (c.iso2 && !/^[A-Z]{2}$/.test(c.iso2)) return toast('Kode negara harus 2 huruf, misalnya CN.'), false;
        if (!orig) {
          Object.assign(firstReg, { name: v.r0.trim() });
          Object.assign(first, { name: v.c0.trim(), airport: v.a0.trim().toUpperCase(), dayPrice: nOr(v.p0, 0), intlAirport: true });
          if (!firstReg.name || !first.name) return toast('Isi wilayah dan kota pertama dulu.'), false;
        }
        return S.saveCustom(c);
      },
      after: async (f) => {
        $('#img', f).onchange = async (e) => {
          const file = e.target.files[0]; if (!file) return;
          if (await send(async () => { c.image = await S.uploadImage(await shrink(file)); })) $('#imgnote', f).textContent = 'Foto baru siap. Jangan lupa simpan.';
        };
        const g = await geoList();
        if (!g.ready || !f.isConnected) return;
        $('.mt-geo', f).hidden = false;
        $('#geoc-list', f).innerHTML = g.countries.map((x) => `<option value="${esc(x.nameId)}">${esc(x.name)} · ${x.iso2}</option>`).join('');
        $('#geoc', f).onchange = async (e) => {
          const x = g.countries.find((y) => y.nameId === e.target.value || y.name === e.target.value);
          if (!x) return;
          f.name.value = x.nameId; f.nameEn.value = x.name; f.iso2.value = x.iso2;
          if (orig || !x.capital) return;
          // the capital as the first city, with its province and airport when the world list knows them
          try {
            const cap = (await S.geoCities(x.iso2, { q: x.capital, limit: 5 })).cities.find((y) => y.name === x.capital || y.ascii === x.capital);
            f.c0.value = x.capital;
            if (cap) {
              f.r0.value = cap.regionName || x.capital; f.a0.value = cap.airport;
              Object.assign(first, { geoId: cap.geoId, lat: cap.lat, lon: cap.lon, nameEn: cap.ascii }); firstReg.geoCode = cap.region;
            }
          } catch (err) { /* the owner can still type the city */ }
        };
      },
    });
  },

  // region: a group of nearby cities; may be linked to a province of the world list
  wilayah(pane, cid, rid, redraw) {
    const draw = (cid) => {
      const c = ctGet(cid);
      const orig = rid ? regionOf(c, rid) : null;
      const r = orig || { id: S.newId('r'), name: '', nameEn: '', geoCode: '' };
      const html = mtForm(orig ? `Ubah wilayah ${esc(r.name)}` : 'Wilayah baru', `
        ${orig ? fld('Negara', `<input class="input" value="${esc(c.name)}" disabled>`) : countryPick(cid)}
        <label class="field mt-geo" hidden><span>Provinsi di data dunia</span><select class="input" name="geoCode"><option value="">Tidak dihubungkan</option></select><small class="muted">Kota yang diimpor dari provinsi ini masuk ke wilayah ini.</small></label>
        ${fld('Nama wilayah', inpt('name', r.name, 'required placeholder="Misalnya: Beijing dan sekitarnya"'))}
        ${fld('Nama (Inggris)', inpt('nameEn', r.nameEn))}`, { del: orig ? 'Hapus wilayah' : '' });
      showForm(pane, orig ? r.name : 'Wilayah baru', html, {
        redraw,
        del: async () => {
          if (c.cities.some((y) => y.regionId === r.id)) return toast('Wilayah ini masih punya kota. Pindahkan atau hapus kotanya dulu.');
          if (!(await ask(`Hapus wilayah ${r.name}?`, 'Hapus wilayah'))) return;
          c.regions = c.regions.filter((y) => y.id !== r.id);
          if (await send(() => S.saveCustom(c))) { toast('Wilayah dihapus.'); redraw(); }
        },
        save: (f) => {
          const v = Object.fromEntries(new FormData(f));
          Object.assign(r, { name: v.name.trim(), nameEn: v.nameEn.trim(), geoCode: v.geoCode || '' });
          if (!r.name) return toast('Isi nama wilayah dulu.'), false;
          if (!orig) c.regions.push(r);
          return S.saveCustom(c);
        },
        after: async (f) => {
          onCountry(f, draw);
          if (!c.iso2 || !(await geoList()).ready) return;
          try {
            const list = (await S.geoRegions(c.iso2)).regions;
            if (!f.isConnected) return;
            f.geoCode.innerHTML = '<option value="">Tidak dihubungkan</option>' + opts(list.map((x) => [x.code, `${x.name} (${x.cities} kota)`]), r.geoCode);
            $('.mt-geo', f).hidden = false;
            f.geoCode.onchange = () => { if (!f.name.value.trim() && f.geoCode.value) f.name.value = list.find((x) => x.code === f.geoCode.value)?.name || ''; };
          } catch (e) { /* stays manual */ }
        },
      });
    };
    draw(cid);
  },

  // city: region, airport, price per day; search the world list to fill name, airport code and coordinates
  kota(pane, cid, id, redraw) {
    const draw = (cid) => {
      const c = ctGet(cid);
      const orig = id ? cityOf(c, id) : null;
      const x = orig || { id: S.newId('c'), regionId: c.regions[0]?.id || '', name: '', nameEn: '', intlAirport: false, airport: '', dayPrice: c.cities[c.cities.length - 1]?.dayPrice ?? 1500000, geoId: null, lat: null, lon: null };
      let newRegion = null; // {code, name} when a picked city's province has no region yet
      const regionOpts = () => opts(c.regions.map((r) => [r.id, r.name]), x.regionId) + (newRegion ? `<option value="__new" selected>Wilayah baru: ${esc(newRegion.name)}</option>` : '');
      const html = mtForm(orig ? `Ubah kota ${esc(x.name)}` : 'Kota baru', `
        ${orig ? fld('Negara', `<input class="input" value="${esc(c.name)}" disabled>`) : countryPick(cid)}
        <div class="field full mt-geo" hidden><span>Cari di data dunia</span><input class="input" type="search" id="geoq" placeholder="Ketik nama kota" autocomplete="off"><div class="mt-picks" id="geor"></div></div>
        ${fld('Nama kota', inpt('name', x.name, 'required'))}
        ${fld('Nama (Inggris)', inpt('nameEn', x.nameEn))}
        ${fld('Wilayah', `<select class="input" name="regionId">${regionOpts()}</select>`)}
        ${fld('Harga per hari per orang (Rp)', numIn('dayPrice', x.dayPrice, 'min="0" step="50000"'), 'Hotel, pemandu, dan kendaraan.')}
        ${fld('Kode bandara', inpt('airport', x.airport, 'maxlength="3" class="input mt-mono-in" placeholder="PEK" autocapitalize="characters"'))}
        <label class="check-row" style="align-self:end"><input type="checkbox" name="intlAirport"${x.intlAirport ? ' checked' : ''}><span>Bandara internasional (trip boleh mulai dan selesai di sini)</span></label>
        ${fld('Lintang', numIn('lat', x.lat ?? '', 'step="any" min="-90" max="90" class="input mt-mono-in"'), 'Terisi otomatis dari data dunia. Dipakai untuk menghitung jarak antar kota.')}
        ${fld('Bujur', numIn('lon', x.lon ?? '', 'step="any" min="-180" max="180" class="input mt-mono-in"'))}`, { del: orig ? 'Hapus kota' : '' });
      showForm(pane, orig ? x.name : 'Kota baru', html, {
        redraw,
        del: async () => {
          const n = c.spots.filter((y) => y.cityId === x.id).length + c.legs.filter((y) => y.a === x.id || y.b === x.id).length;
          if (!(await ask(`Hapus ${x.name}?${n ? ` ${n} tempat wisata dan rutenya ikut terhapus.` : ''}`, 'Hapus kota'))) return;
          c.cities = c.cities.filter((y) => y.id !== x.id); c.spots = c.spots.filter((y) => y.cityId !== x.id); c.legs = c.legs.filter((y) => y.a !== x.id && y.b !== x.id);
          if (await send(() => S.saveCustom(c))) { toast('Kota dihapus.'); redraw(); }
        },
        save: (f) => {
          const v = Object.fromEntries(new FormData(f));
          Object.assign(x, { name: v.name.trim(), nameEn: v.nameEn.trim(), dayPrice: nOr(v.dayPrice, 0), airport: v.airport.trim().toUpperCase(), intlAirport: !!v.intlAirport,
            lat: v.lat === '' ? null : Number(v.lat), lon: v.lon === '' ? null : Number(v.lon) });
          if (!x.name) return toast('Isi nama kota dulu.'), false;
          if (x.airport && !/^[A-Z]{3}$/.test(x.airport)) return toast('Kode bandara harus 3 huruf, misalnya PEK.'), false;
          if (v.regionId === '__new' && newRegion) {
            const r = { id: S.newId('r'), name: newRegion.name, nameEn: '', geoCode: newRegion.code };
            c.regions.push(r); x.regionId = r.id;
          } else x.regionId = v.regionId;
          if (!x.regionId) return toast('Pilih wilayahnya dulu, atau tambah wilayah di tab Wilayah.'), false;
          if (!orig) c.cities.push(x);
          return S.saveCustom(c);
        },
        after: async (f) => {
          onCountry(f, draw);
          if (!c.iso2 || !(await geoList()).ready || !f.isConnected) return;
          $('.mt-geo', f).hidden = false;
          let timer; let found = [];
          const show = () => {
            $('#geor', f).innerHTML = found.map((g, i) => `<button type="button" class="mt-pick" data-g="${i}"><strong>${esc(g.name)}</strong><span>${esc(g.regionName || '-')} · ${g.population.toLocaleString('id-ID')} penduduk${g.airport ? ` · <code class="mt-mono">${esc(g.airport)}</code>` : ''}</span></button>`).join('')
              || '<p class="muted" style="margin:6px 0 0">Tidak ketemu. Isi manual saja.</p>';
            $$('[data-g]', f).forEach((b) => (b.onclick = () => {
              const g = found[Number(b.dataset.g)];
              f.name.value = g.name; f.nameEn.value = g.ascii !== g.name ? g.ascii : ''; f.lat.value = g.lat; f.lon.value = g.lon;
              if (g.airport) { f.airport.value = g.airport; f.intlAirport.checked = g.airportBig; }
              x.geoId = g.geoId;
              const r = c.regions.find((y) => (g.region && y.geoCode === g.region) || y.name.toLowerCase() === g.regionName.toLowerCase());
              newRegion = r || !g.regionName ? null : { code: g.region, name: g.regionName };
              if (r) x.regionId = r.id;
              f.regionId.innerHTML = regionOpts();
              $('#geor', f).innerHTML = `<p class="muted" style="margin:6px 0 0">Terisi dari ${esc(g.name)}. Cek kode bandara dan centang internasional sebelum simpan.</p>`;
            }));
          };
          $('#geoq', f).oninput = (e) => {
            clearTimeout(timer);
            const q = e.target.value.trim();
            if (q.length < 2) { $('#geor', f).innerHTML = ''; return; }
            timer = setTimeout(async () => { try { found = (await S.geoCities(c.iso2, { q, limit: 8 })).cities; if (f.isConnected) show(); } catch (err) { toast(err.message); } }, 250);
          };
        },
      });
    };
    draw(cid);
  },

  // attraction: city, visit length, ticket
  wisata(pane, cid, id, redraw) {
    const draw = (cid) => {
      const c = ctGet(cid);
      const orig = id ? c.spots.find((y) => y.id === id) : null;
      const x = orig || { id: S.newId('s'), cityId: c.spots[c.spots.length - 1]?.cityId || c.cities[0]?.id || '', name: '', nameEn: '', hours: 2, price: 0 };
      const html = mtForm(orig ? `Ubah tempat wisata ${esc(x.name)}` : 'Tempat wisata baru', `
        ${orig ? fld('Negara', `<input class="input" value="${esc(c.name)}" disabled>`) : countryPick(cid)}
        ${fld('Kota', `<select class="input" name="cityId">${opts(c.cities.map((y) => [y.id, `${y.name} · ${regionOf(c, y.regionId)?.name || ''}`]), x.cityId)}</select>`)}
        ${fld('Nama tempat', inpt('name', x.name, 'required placeholder="Misalnya: Tembok Besar Mutianyu"'))}
        ${fld('Nama (Inggris)', inpt('nameEn', x.nameEn))}
        ${fld('Lama kunjungan (jam)', numIn('hours', x.hours, 'min="0.5" max="16" step="0.5"'))}
        ${fld('Tiket per orang (Rp)', numIn('price', x.price, 'min="0" step="10000"'), '0 kalau gratis.')}`, { del: orig ? 'Hapus tempat wisata' : '' });
      showForm(pane, orig ? x.name : 'Tempat wisata baru', html, {
        redraw,
        del: async () => {
          if (!(await ask(`Hapus ${x.name}?`, 'Hapus'))) return;
          c.spots = c.spots.filter((y) => y.id !== x.id);
          if (await send(() => S.saveCustom(c))) { toast('Tempat wisata dihapus.'); redraw(); }
        },
        save: (f) => {
          const v = Object.fromEntries(new FormData(f));
          Object.assign(x, { cityId: v.cityId, name: v.name.trim(), nameEn: v.nameEn.trim(), hours: nOr(v.hours, 0), price: nOr(v.price, 0) });
          if (!x.name || !x.cityId) return toast('Isi nama tempat dan kotanya dulu.'), false;
          if (!orig) c.spots.push(x);
          return S.saveCustom(c);
        },
        after: (f) => onCountry(f, draw),
      });
    };
    draw(cid);
  },

  // route between two cities: hours, price, mode; shows the straight-line distance when both cities have coordinates
  rute(pane, cid, idx, redraw) {
    const draw = (cid) => {
      const c = ctGet(cid);
      const orig = idx != null ? c.legs[Number(idx)] : null;
      const l = orig || { a: c.cities[0]?.id, b: c.cities[1]?.id, hours: 2, price: 0, mode: '', modeEn: '' };
      const cityOpts = (v) => opts(c.cities.map((y) => [y.id, y.name]), v);
      const html = mtForm(orig ? 'Ubah rute antar kota' : 'Rute antar kota baru', `
        ${orig ? fld('Negara', `<input class="input" value="${esc(c.name)}" disabled>`) : countryPick(cid)}
        <span></span>
        ${fld('Dari', `<select class="input" name="a">${cityOpts(l.a)}</select>`)}
        ${fld('Ke', `<select class="input" name="b">${cityOpts(l.b)}</select>`)}
        <p class="note full mt-dist" hidden></p>
        ${fld('Waktu tempuh (jam)', numIn('hours', l.hours, 'min="0.1" max="48" step="0.5"'))}
        ${fld('Harga per orang (Rp)', numIn('price', l.price, 'min="0" step="10000"'))}
        ${fld('Moda', inpt('mode', l.mode, 'placeholder="kereta cepat"'))}
        ${fld('Moda (Inggris)', inpt('modeEn', l.modeEn, 'placeholder="high-speed train"'))}`, { del: orig ? 'Hapus rute' : '' });
      showForm(pane, orig ? 'Rute' : 'Rute baru', html, {
        redraw,
        del: async () => {
          if (!(await ask('Hapus rute ini? Dua kota ini tidak bisa lagi disambung di hari berikutnya.', 'Hapus rute'))) return;
          c.legs.splice(Number(idx), 1);
          if (await send(() => S.saveCustom(c))) { toast('Rute dihapus.'); redraw(); }
        },
        save: (f) => {
          const v = Object.fromEntries(new FormData(f));
          Object.assign(l, { a: v.a, b: v.b, hours: nOr(v.hours, 0), price: nOr(v.price, 0), mode: v.mode.trim(), modeEn: v.modeEn.trim() });
          if (!l.a || !l.b || l.a === l.b) return toast('Pilih dua kota yang berbeda.'), false;
          if (c.legs.some((y) => y !== l && ((y.a === l.a && y.b === l.b) || (y.a === l.b && y.b === l.a)))) return toast('Rute dua kota ini sudah ada. Ubah yang itu saja.'), false;
          if (!orig) c.legs.push(l);
          return S.saveCustom(c);
        },
        after: (f) => {
          onCountry(f, draw);
          const hint = () => {
            const d = km(cityOf(c, f.a.value), cityOf(c, f.b.value)); const h = Number(f.hours.value);
            const el = $('.mt-dist', f); el.hidden = d == null || f.a.value === f.b.value;
            if (!el.hidden) el.textContent = `Jarak garis lurus sekitar ${d.toLocaleString('id-ID')} km. Jalan darat biasanya lebih jauh.` + (h > c.longLegHours ? ` Lebih dari ${hrs(c.longLegHours)} jam, jadi ${c.longLegMode === 'block' ? 'dua kota ini tidak bisa disambung' : 'hari itu jadi hari perjalanan'} (Aturan trip).` : '');
          };
          f.a.onchange = f.b.onchange = f.hours.oninput = hint; hint();
        },
      });
    };
    draw(cid);
  },

  // limits of a trip in one country
  aturan(pane, cid, _x, redraw) {
    const c = ctGet(cid);
    const html = mtForm(`Aturan trip ${esc(c.name)}`, `
      ${fld('Lama trip minimal (hari)', numIn('minDays', c.minDays, 'min="1" max="30"'))}
      ${fld('Lama trip maksimal (hari)', numIn('maxDays', c.maxDays, 'min="1" max="30"'))}
      ${fld('Minimal orang', numIn('minPax', c.minPax, 'min="1" max="60"'))}
      ${fld('Pesan paling lambat (hari sebelum berangkat)', numIn('leadDays', c.leadDays, 'min="0" max="365"'))}
      ${fld('Maksimal jam per hari', numIn('maxHoursDay', c.maxHoursDay, 'min="1" max="16" step="0.5"'), 'Waktu di tempat wisata ditambah waktu pindah kota.')}
      ${fld('Maksimal tempat wisata per hari', numIn('maxSpotsDay', c.maxSpotsDay, 'min="1" max="10"'))}
      ${fld('Perjalanan dianggap jauh di atas (jam)', numIn('longLegHours', c.longLegHours, 'min="0.5" max="24" step="0.5"'))}
      ${fld('Kalau perjalanan jauh', `<select class="input" name="longLegMode">${opts([['travel', 'Jadi hari perjalanan'], ['block', 'Tidak boleh disambung']], c.longLegMode)}</select>`)}
      ${fld('Tempat wisata di hari perjalanan', numIn('travelDaySpots', c.travelDaySpots, 'min="0" max="10"'))}
      ${fld('Boleh dua wilayah mulai (hari)', numIn('twoRegionDays', c.twoRegionDays, 'min="0" max="30"'), '0 = selalu satu wilayah.')}`);
    showForm(pane, `Aturan ${c.name}`, html, {
      redraw,
      save: (f) => {
        const v = Object.fromEntries(new FormData(f));
        for (const k of ['minDays', 'maxDays', 'minPax', 'leadDays', 'maxHoursDay', 'maxSpotsDay', 'longLegHours', 'travelDaySpots', 'twoRegionDays']) c[k] = nOr(v[k], c[k]);
        c.longLegMode = v.longLegMode;
        return S.saveCustom(c);
      },
    });
  },
};

// Import many cities of one country from the world list at once: biggest first, filter by province or name, tick the
// ones to add. Each city goes into the region linked to its province (made when missing), or into one chosen region.
async function importCities(pane, cid, redraw) {
  sub(pane, 'Impor kota');
  const g = await geoList();
  const withIso = ctList().filter((c) => c.iso2);
  const body = (inner) => `<div class="mt-card mt-form"><div class="mt-form-head"><h2>Impor kota dari data dunia</h2></div><div class="mt-form-body">${inner}</div></div>`;
  if (!g.ready) { pane.innerHTML = body(`<p>${GEO_EMPTY}</p>`); return; }
  if (!withIso.length) { pane.innerHTML = body('<p>Isi dulu kode negara (ISO, dua huruf) di tab Negara, supaya kotanya bisa dicari.</p>'); return; }
  if (!withIso.some((c) => c.id === cid)) cid = withIso[0].id;
  const st = { q: '', region: '', offset: 0, rows: [], total: 0, picked: new Map() };
  const c = ctGet(cid);
  const have = new Set(c.cities.map((x) => x.geoId).filter(Boolean));
  const haveName = new Set(c.cities.map((x) => x.name.toLowerCase()));
  pane.innerHTML = `<div class="mt-tools"><div class="mt-tools-r" style="margin-left:0">
      <select class="input" id="imc" aria-label="Negara">${opts(withIso.map((x) => [x.id, `${x.name} (${x.iso2})`]), cid)}</select>
      <select class="input" id="imr" aria-label="Provinsi"><option value="">Semua provinsi</option></select>
      <input class="input" type="search" id="imq" placeholder="Cari nama kota" aria-label="Cari nama kota"></div></div>
    <div id="imt"></div>
    <div class="mt-more"><button type="button" class="btn btn-line btn-sm" id="immore" hidden>Muat lebih banyak</button></div>
    <form class="mt-card mt-form" id="imf" novalidate><div class="mt-form-body"><div class="form-grid">
      ${fld('Harga per hari per orang untuk kota baru (Rp)', numIn('dayPrice', c.cities[c.cities.length - 1]?.dayPrice ?? 1500000, 'min="0" step="50000"'), 'Bisa diubah per kota sesudahnya.')}
      ${fld('Masukkan ke wilayah', `<select class="input" name="into"><option value="">Ikuti provinsinya (wilayah baru dibuat kalau belum ada)</option>${opts(c.regions.map((r) => [r.id, r.name]), '')}</select>`)}
    </div><p class="mt-help">${esc(g.credit)} Kode bandara dan tanda internasional hanya saran, cek lagi sebelum kota dipakai sebagai awal atau akhir trip.</p></div>
    <div class="mt-form-foot"><span class="muted" id="imn">Belum ada kota dipilih.</span><span class="mt-form-btns"><button type="button" class="btn btn-line" data-cancel>Batal</button><button class="btn btn-sun" disabled>Impor kota</button></span></div></form>`;
  const f = $('#imf', pane);
  $('[data-cancel]', f).onclick = redraw;
  $('#imc', pane).onchange = (e) => { ctView.country = e.target.value; importCities(pane, e.target.value, redraw); };
  const count = () => {
    const n = st.picked.size;
    $('#imn', pane).textContent = n ? `${n} kota dipilih.` : 'Belum ada kota dipilih.';
    $('button:not([type="button"])', f).disabled = !n;
    $('button:not([type="button"])', f).textContent = n ? `Impor ${n} kota` : 'Impor kota';
  };
  const table = () => {
    $('#imt', pane).innerHTML = mt.table([{ t: '' }, { t: 'Kota' }, { t: 'Provinsi' }, { t: 'Penduduk', r: 1 }, { t: 'Bandara' }, { t: 'Status' }],
      st.rows.map((x) => {
        const inList = have.has(x.geoId) || haveName.has(x.name.toLowerCase());
        return `<tr><td><input type="checkbox" data-pick="${x.geoId}"${st.picked.has(x.geoId) ? ' checked' : ''}${inList ? ' disabled' : ''} aria-label="Pilih ${esc(x.name)}"></td>${mt.name(x.name, x.ascii !== x.name ? x.ascii : '')}${mt.text(x.regionName)}
          ${mt.num(x.population.toLocaleString('id-ID'))}${mt.two(x.airport ? (x.airportBig ? 'Bandara besar' : 'Bandara kecil') : 'Tidak ada', x.airport)}${mt.pill(!inList, 'Baru', 'Sudah ada')}</tr>`;
      }), 'Tidak ada kota yang cocok.', `${st.total.toLocaleString('id-ID')} kota cocok, diurutkan dari penduduk terbanyak.`);
    $$('[data-pick]', pane).forEach((b) => (b.onchange = () => {
      const x = st.rows.find((y) => y.geoId === Number(b.dataset.pick));
      if (b.checked) st.picked.set(x.geoId, x); else st.picked.delete(x.geoId);
      count();
    }));
    $('#immore', pane).hidden = st.rows.length >= st.total;
  };
  const load = async (more) => {
    st.offset = more ? st.rows.length : 0;
    try {
      const r = await S.geoCities(c.iso2, { q: st.q, region: st.region, limit: 50, offset: st.offset });
      st.rows = more ? st.rows.concat(r.cities) : r.cities; st.total = r.total;
      if (pane.isConnected) table();
    } catch (e) { toast(e.message); }
  };
  let timer;
  $('#imq', pane).oninput = (e) => { clearTimeout(timer); timer = setTimeout(() => { st.q = e.target.value.trim(); load(false); }, 250); };
  $('#imr', pane).onchange = (e) => { st.region = e.target.value; load(false); };
  $('#immore', pane).onclick = () => load(true);
  S.geoRegions(c.iso2).then((r) => { $('#imr', pane).innerHTML = '<option value="">Semua provinsi</option>' + opts(r.regions.map((x) => [x.code, `${x.name} (${x.cities})`]), ''); }).catch(() => {});
  f.onsubmit = async (e) => {
    e.preventDefault();
    const v = Object.fromEntries(new FormData(f));
    const price = nOr(v.dayPrice, 0);
    for (const x of st.picked.values()) {
      let regionId = v.into;
      if (!regionId) {
        let r = c.regions.find((y) => (x.region && y.geoCode === x.region) || y.name.toLowerCase() === (x.regionName || '').toLowerCase());
        if (!r) { r = { id: S.newId('r'), name: x.regionName || c.name, nameEn: '', geoCode: x.region || '' }; c.regions.push(r); }
        regionId = r.id;
      }
      c.cities.push({ id: S.newId('c'), regionId, name: x.name, nameEn: x.ascii !== x.name ? x.ascii : '', intlAirport: !!x.airportBig, airport: x.airport || '', dayPrice: price, geoId: x.geoId, lat: x.lat, lon: x.lon });
    }
    if (await submitting(f, () => S.saveCustom(c))) { toast(`${st.picked.size} kota diimpor ke ${c.name}.`); ctView.tab = 'kota'; ctView.country = c.id; redraw(); }
  };
  count();
  load(false);
  window.scrollTo(0, 0);
}

// ---------- private trip settings per package (same master table look) ----------
// per person price the customer sees = private land price (or the package's land price) + the package's flight ticket
const pvUnit = (p) => Number(p.private?.price) || Number(p.landPrice) || 0;
function listPrivate(pane, redraw) {
  const s = S.load();
  const on = s.packages.filter((p) => p.private?.enabled).length;
  pane.innerHTML = head(`${on} dari ${s.packages.length} paket bisa dipesan private. Customer memilih tanggal dan jumlah orang sendiri, cek ketersediaan, lalu mengirim permintaan. Anda setujui di Pesanan, baru tagihan Midtrans terkirim.`, '<a class="btn btn-line" href="private-trip" target="_blank" rel="noopener">Lihat halaman ↗</a>') +
    '<div class="pv-table">' + mt.table([{ t: 'Paket' }, { t: 'Rombongan' }, { t: 'Harga per orang', r: 1 }, { t: 'Contoh total', r: 1 }, { t: 'Status' }, { t: 'Aksi', r: 1 }],
      s.packages.map((p) => {
        const v = p.private || {};
        const unit = pvUnit(p); const ticket = Number(p.ticketPrice) || 0; const sur = Number(v.surcharge) || 0;
        const strike = v.strike ? v.strike + ticket : 0;
        const ex = v.enabled ? (unit + ticket) * v.minPax + sur : 0;
        return `<tr>${mt.name(p.title, `${p.days} hari · ${DIR_SHORT[p.direction]}`)}
          ${v.enabled ? `<td><div class="mt-name"><strong>${v.minPax} sampai ${v.maxPax} orang</strong><small>${v.groups ? `Maks. ${v.groups} rombongan per tanggal` : 'Tanpa batas rombongan'}</small><small>Pesan paling lambat ${v.leadDays} hari sebelum berangkat</small></div></td>` : '<td><span class="mt-dash">-</span></td>'}
          <td class="r"><div class="mt-two r"><span>${strike ? `<s class="mt-strike">${S.rupiah(strike)}</s> ` : ''}<b>${S.rupiah(unit + ticket)}</b></span><small>darat ${S.rupiah(unit)}${v.price ? '' : ' (harga paket)'}</small><small>+ tiket ${S.rupiah(ticket)}</small></div></td>
          <td class="r">${v.enabled ? `<div class="mt-two r"><span>${S.rupiah(ex)}</span><small>${v.minPax} orang${sur ? `, sudah termasuk biaya rombongan ${S.rupiah(sur)}` : ''}</small></div>` : '<span class="mt-dash">-</span>'}</td>
          ${mt.pill(v.enabled && p.published, 'Aktif', v.enabled ? 'Paket disembunyikan' : 'Nonaktif')}${mt.act(`data-pv="${esc(p.id)}"`)}</tr>`;
      }), 'Belum ada paket. Tambah dulu di menu Paket.',
      'Harga per orang yang tampil ke customer = harga darat private (atau harga darat paket kalau dikosongkan) + tiket pesawat dari menu Paket. Customer yang beli tiket sendiri tidak membayar tiket. Biaya rombongan dibayar sekali per rombongan, bukan per orang.') + '</div>';
  $$('[data-pv]', pane).forEach((b) => (b.onclick = () => editPrivate(pane, b.dataset.pv, redraw)));
}

function editPrivate(pane, id, redraw) {
  const p = JSON.parse(JSON.stringify(S.getPkg(id)));
  const v = p.private || { enabled: false, minPax: 2, maxPax: 15, price: 0, strike: 0, surcharge: 0, leadDays: 14, groups: 1, blackout: [] };
  v.blackout = v.blackout || [];
  const rows = () => v.blackout.map((b, i) => `<div class="mt-row2"><label class="field"><span>Dari</span><input class="input" type="date" data-bo="${i}|from" value="${b.from}"></label><label class="field"><span>Sampai</span><input class="input" type="date" data-bo="${i}|to" value="${b.to}"></label><button type="button" class="btn btn-line btn-sm" data-borm="${i}">Hapus</button></div>`).join('');
  const html = mtForm(`Private trip ${esc(p.title)}`, `
    <label class="check-row full"><input type="checkbox" name="enabled"${v.enabled ? ' checked' : ''}><span>Paket ini bisa dipesan sebagai private trip</span></label>
    <div class="mt-sec full"><h3>Harga</h3></div>
    ${fld('Harga darat private per orang (Rp)', numIn('price', v.price || '', `min="0" step="50000" placeholder="${p.landPrice}"`), `Kosong atau 0 = pakai harga darat paket, ${S.rupiah(p.landPrice)}.`)}
    <div class="field"><span>Tiket pesawat per orang</span><div class="pv-ro"><b>${S.rupiah(p.ticketPrice)}</b><small>Dari menu Paket, ditambahkan otomatis${p.allowSelfTicket ? '. Tidak dibayar customer yang beli tiket sendiri.' : '.'}</small></div></div>
    ${fld('Harga coret darat per orang (Rp)', numIn('strike', v.strike || '', 'min="0" step="50000" placeholder="Opsional"'), 'Harga darat sebelum promo, harus lebih tinggi dari harga darat private. Di situs tiket ikut ditambahkan ke harga coret.')}
    ${fld('Biaya rombongan private (Rp)', numIn('surcharge', v.surcharge || '', 'min="0" step="50000" placeholder="0"'), 'Sekali per rombongan, bukan per orang. Misalnya kendaraan dan pemandu khusus.')}
    <div class="pv-sum full" id="pvsum" aria-live="polite"></div>
    <div class="mt-sec full"><h3>Rombongan dan tanggal</h3></div>
    ${fld('Minimal orang', numIn('minPax', v.minPax, 'min="1" max="50"'))}
    ${fld('Maksimal orang', numIn('maxPax', v.maxPax, 'min="1" max="50"'))}
    ${fld('Pesan paling lambat (hari sebelum berangkat)', numIn('leadDays', v.leadDays, 'min="0" max="365"'))}
    ${fld('Rombongan private sekaligus', numIn('groups', v.groups, 'min="0" max="20"'), '0 = tanpa batas. Hanya permintaan yang sudah Anda setujui yang memakai tanggal.')}
    <div class="field full"><span>Tanggal tutup</span><small class="muted">Tanggal yang tidak bisa dipesan private, misalnya libur tim atau musim ramai.</small><div id="bo">${rows()}</div><button type="button" class="btn btn-line btn-sm" id="boadd" style="justify-self:start;margin-top:8px">Tambah tanggal tutup</button></div>`);
  showForm(pane, p.title, html, {
    redraw,
    save: (f) => {
      const x = Object.fromEntries(new FormData(f));
      Object.assign(v, { enabled: !!x.enabled, minPax: nOr(x.minPax, 2), maxPax: nOr(x.maxPax, 15), price: nOr(x.price, 0), strike: nOr(x.strike, 0), surcharge: nOr(x.surcharge, 0),
        leadDays: nOr(x.leadDays, 14), groups: nOr(x.groups, 1) });
      $$('[data-bo]', f).forEach((el) => { const [i, k] = el.dataset.bo.split('|'); v.blackout[Number(i)][k] = el.value; });
      v.blackout = v.blackout.filter((b) => b.from);
      if (v.maxPax < v.minPax) return toast('Maksimal orang tidak boleh kurang dari minimal.'), false;
      if (v.strike && v.strike <= (v.price || p.landPrice)) return toast('Harga coret darat harus lebih tinggi dari harga darat private.'), false;
      p.private = v;
      return S.savePackage(p);
    },
    after: (f) => {
      // live sum, so the owner sees exactly what the customer will pay
      const sum = () => {
        const unit = nOr(f.elements.price.value, 0) || Number(p.landPrice) || 0; const ticket = Number(p.ticketPrice) || 0;
        const strike = nOr(f.elements.strike.value, 0); const sur = nOr(f.elements.surcharge.value, 0);
        const pax = Math.max(1, nOr(f.elements.minPax.value, 2));
        const per = unit + ticket;
        const bad = strike && strike <= unit;
        $('#pvsum', f).innerHTML = `<div class="pv-sum-h">Yang dibayar customer</div>
          <div class="pv-line"><span>Harga darat${nOr(f.elements.price.value, 0) ? ' private' : ' paket'}</span><b>${S.rupiah(unit)}</b></div>
          <div class="pv-line"><span>Tiket pesawat</span><b>+ ${S.rupiah(ticket)}</b></div>
          <div class="pv-line pv-tot"><span>Harga per orang di situs</span><b>${strike && !bad ? `<s>${S.rupiah(strike + ticket)}</s> ` : ''}${S.rupiah(per)}</b></div>
          ${bad ? '<p class="pv-warn">Harga coret darat harus lebih tinggi dari harga darat private. Kalau tidak, form ini tidak bisa disimpan.</p>' : ''}
          <div class="pv-line pv-ex"><span>Contoh rombongan ${pax} orang: ${pax} × ${S.rupiah(per)}${sur ? ` + biaya rombongan ${S.rupiah(sur)}` : ''}</span><b>${S.rupiah(per * pax + sur)}</b></div>`;
      };
      ['price', 'strike', 'surcharge', 'minPax'].forEach((k) => f.elements[k].addEventListener('input', sum));
      sum();
      const grab = () => $$('[data-bo]', f).forEach((el) => { const [i, k] = el.dataset.bo.split('|'); v.blackout[Number(i)][k] = el.value; });
      const bind = () => $$('[data-borm]', f).forEach((b) => (b.onclick = () => { grab(); v.blackout.splice(Number(b.dataset.borm), 1); $('#bo', f).innerHTML = rows(); bind(); }));
      $('#boadd', f).onclick = () => { grab(); const d = S.addDays(S.today(), 30); v.blackout.push({ from: d, to: d }); $('#bo', f).innerHTML = rows(); bind(); };
      bind();
    },
  });
}

// ---------- bookings ----------
function payInfo(b) {
  if (b.kind !== 'open') return '';
  const note = b.payNote ? ` <span class="badge" style="background:#f6e3df;color:var(--coral)">${esc(b.payNote)}</span>` : '';
  if (b.paidAt) return `<div>Dibayar lewat Midtrans ${S.tanggal(b.paidAt)} ${b.paidAt.slice(11, 16)}${b.payMethod ? ' (' + esc(b.payMethod) + ')' : ''}${note}</div>`;
  if (b.status !== 'menunggu_pembayaran' || !b.expiresAt) return note ? `<div>${note}</div>` : '';
  return `<div>Bayar lunas ${S.rupiah(b.total)}, batas ${S.tanggal(b.expiresAt)} ${b.expiresAt.slice(11, 16)}</div>`;
}

function listBookings(pane) {
  const s = S.load();
  if (!s.bookings.length) { pane.innerHTML = '<div class="empty">Belum ada pesanan. Coba pesan satu trip dari halaman jadwal.</div>'; return; }
  const list = s.bookings.filter((b) => !bookingFilter || b.status === bookingFilter);
  const n = (k) => s.bookings.filter((b) => b.status === k).length;
  const stat = (k, label) => `<button type="button" class="os-stat" data-bf="${k}" data-s="${k}" aria-pressed="${bookingFilter === k}"><small><i></i>${label}</small><strong>${k ? n(k) : s.bookings.length}</strong></button>`;
  const kind = (b) => (b.kind === 'open' ? 'Open trip' : b.quote?.custom ? 'Custom trip' : 'Private trip');
  pane.innerHTML = `<div class="os-stats">${stat('permintaan', 'Menunggu persetujuan')}${stat('menunggu_pembayaran', 'Menunggu pembayaran')}${stat('lunas', 'Lunas')}${stat('', 'Semua pesanan')}</div>
    <div class="os-chips" role="group" aria-label="Saring menurut status"><button type="button" class="os-chip" data-bf="" aria-pressed="${!bookingFilter}">Semua <span>${s.bookings.length}</span></button>${Object.entries(S.STATUS).map(([k, v]) => `<button type="button" class="os-chip" data-bf="${k}" aria-pressed="${k === bookingFilter}">${v} <span>${n(k)}</span></button>`).join('')}</div>
    <p class="mt-help os-chips-help">Pembayaran Midtrans mengubah status ke "Lunas" otomatis. Pembayaran di luar Midtrans: ubah status ke "Lunas" setelah dana masuk. Pesanan yang lewat batas bayar otomatis jadi "Kedaluwarsa" dan kursinya dilepas.</p>
    <div class="rows">${list.map((b) => `<div class="bk">
    <div class="bk-top"><div class="bk-who"><code class="mt-mono">${esc(b.id)}</code><strong>${esc(b.name)}</strong><span class="bk-kind">${kind(b)}</span>${b.lang === 'en' ? '<span class="bk-kind">EN</span>' : ''}</div><select class="input bk-st" data-st="${esc(b.id)}" data-s="${esc(b.status)}" aria-label="Status pesanan ${esc(b.id)}">${Object.entries(S.STATUS).map(([k, v]) => `<option value="${k}" ${k === b.status ? 'selected' : ''}>${v}</option>`).join('')}</select></div>
    <div class="bk-main">${b.kind === 'open' ? `${esc(b.title)}, berangkat ${S.tanggal(b.date)}, ${b.qty} tiket` : `${b.quote?.custom ? `Custom trip ${esc(b.quote.country || '')}` : b.quote?.private ? `Private trip paket ${esc(S.getPkg(b.packageId)?.title || b.title || '')}` : `Private trip: ${esc((b.destIds || []).map((x) => S.getDest(x)?.name || x).join(', '))}`}, ${b.pax} orang${b.quote?.days ? ', ' + b.quote.days + ' hari' : ''}${b.date ? (b.quote?.days ? `, ${S.tanggal(b.date)} sampai ${S.tanggal(S.addDays(b.date, b.quote.days - 1))}` : ', mulai ' + S.tanggal(b.date)) : ''}`}</div>
    ${b.quote?.private ? `<div class="muted">Darat ${S.rupiah(b.quote.landUnit)} x ${b.pax}${b.quote.surcharge ? ` · biaya rombongan private ${S.rupiah(b.quote.surcharge)}` : ''}${b.status === 'permintaan' ? ' · cek kesiapan tim di tanggal itu sebelum menyetujui' : ''}</div>` : ''}
    ${b.quote?.itinerary ? `<details${b.status === 'permintaan' ? ' open' : ''}><summary>Rencana per hari</summary><ol class="ct-itin" style="margin-top:8px">${b.quote.itinerary.map((d, i) => `<li><strong>Hari ${i + 1} · ${esc(d.city)}${d.region ? ` <span class="muted">(${esc(d.region)})</span>` : ''}${d.travelDay ? ' · hari perjalanan' : ''}</strong>${d.leg ? `<small>Dari ${esc(d.leg.from)}${d.leg.mode ? ', ' + esc(d.leg.mode) : ''}, sekitar ${hrs(d.leg.hours)} jam</small><br>` : ''}${d.spots.length ? esc(d.spots.map((x) => `${x.name} (${hrs(x.hours)} jam)`).join(', ')) : '<span class="muted">Hari bebas</span>'}</li>`).join('')}</ol></details>` : ''}
    ${b.ownerNote && b.status === 'dibatalkan' ? `<div class="muted">Ditolak: ${esc(b.ownerNote)}</div>` : ''}
    <div class="muted">Tiket: ${b.ticketMode === 'self' ? 'beli sendiri' : 'dibelikan owner'} · total ${b.kind === 'private' ? 'sementara ' : ''}${S.rupiah(b.total)}${b.discount ? ` (promo ${esc(b.promoCode)} −${S.rupiah(b.discount)})` : ''} · <a href="${waLink(b.wa)}" target="_blank" rel="noopener">WA ${esc(b.wa)}</a>${b.email ? ' · ' + esc(b.email) : ''}</div>
    ${payInfo(b)}
    ${b.kind === 'private' && (b.status === 'permintaan' || b.status === 'menunggu_pembayaran') && !b.paidAt ? `<form class="pp" data-pp="${esc(b.id)}"><label class="field"><span>Harga final total (Rp)</span><input class="input" name="total" type="number" min="10000" step="1000" value="${b.total}" required></label><button class="btn btn-sun btn-sm">${b.status === 'permintaan' ? 'Setujui dan kirim tagihan' : 'Ubah tagihan'}</button>${b.status === 'permintaan' ? `<button type="button" class="btn btn-line btn-sm" data-rj="${esc(b.id)}">Tolak</button>` : ''}<small class="muted">${b.status === 'permintaan' ? 'Cek rute dan harga dengan customer dulu. Setelah disetujui, customer bisa membayar lewat Midtrans di halaman pesanannya.' : 'Batas bayar dihitung ulang dari sekarang.'}</small></form>` : ''}
    ${b.note ? `<div class="muted">Catatan: ${esc(b.note)}</div>` : ''}
    <details class="bk-more"><summary>Data peserta (${b.participants.length} dari ${b.kind === 'open' ? b.qty : b.pax})</summary>${b.participants.length ? `<div class="mt-scroll"><table class="owner-table"><thead><tr><th>Nama</th><th>Paspor</th><th>Berlaku s/d</th><th>Lahir</th></tr></thead><tbody>${b.participants.map((x) => `<tr><td>${esc(x.name)}</td><td>${esc(x.passport)}</td><td>${S.tanggal(x.passportExpiry)}</td><td>${S.tanggal(x.birthDate)}</td></tr>`).join('')}</tbody></table></div>` : '<p class="muted">Customer belum mengisi.</p>'}</details>
    </div>`).join('') || '<div class="empty">Tidak ada pesanan dengan status ini.</div>'}</div>`;
  $$('[data-bf]', pane).forEach((b) => (b.onclick = () => { bookingFilter = bookingFilter === b.dataset.bf && b.classList.contains('os-stat') ? '' : b.dataset.bf; listBookings(pane); }));
  $$('[data-pp]', pane).forEach((f) => (f.onsubmit = async (e) => {
    e.preventDefault();
    const total = Number(f.total.value);
    const b = s.bookings.find((x) => x.id === f.dataset.pp);
    const approve = b && b.status === 'permintaan';
    if (!(await ask(approve ? `Setujui ${f.dataset.pp} dengan harga final ${S.rupiah(total)}? Customer langsung bisa membayar dan menerima email tagihan.` : `Ubah tagihan ${f.dataset.pp} jadi ${S.rupiah(total)}? Customer menerima email tagihan baru.`, approve ? 'Setujui dan kirim' : 'Kirim tagihan'))) return;
    if (await submitting(f, () => S.setPrivatePrice(f.dataset.pp, total))) { toast('Tagihan disimpan. ' + (S.load().mail || '')); listBookings(pane); }
  }));
  // reject a custom trip request with a reason the customer sees on their booking page
  $$('[data-rj]', pane).forEach((btn) => (btn.onclick = () => {
    const id = btn.dataset.rj;
    const m = modal(`<form id="rjf"><h2 style="font-size:26px">Tolak permintaan ${esc(id)}?</h2><label class="field"><span>Alasan untuk customer</span><textarea class="input" name="reason" rows="3" maxlength="500" required placeholder="Misalnya: jadwal tanggal itu sudah penuh. Silakan pilih tanggal lain."></textarea></label><div style="display:flex;gap:10px;flex-wrap:wrap"><button class="btn btn-sun">Tolak permintaan</button><button type="button" class="btn btn-line" data-close>Batal</button></div></form>`);
    const f = $('#rjf');
    f.onsubmit = async (e) => {
      e.preventDefault();
      const reason = f.reason.value.trim();
      if (!reason) return toast('Tulis alasannya dulu, supaya customer tahu.');
      if (await submitting(f, () => S.rejectBooking(id, reason))) { m.close(); toast('Permintaan ditolak.'); listBookings(pane); }
    };
  }));
  $$('[data-st]', pane).forEach((sel) => (sel.onchange = async () => {
    const b = s.bookings.find((x) => x.id === sel.dataset.st);
    sel.disabled = true;
    if (await send(() => S.setBookingStatus(b.id, sel.value))) { toast('Status pesanan diubah.'); listBookings(pane); }
    else { sel.value = b.status; sel.disabled = false; }
  }));
}

// ---------- waiting list ----------
function listWaitlist(pane, redraw) {
  const s = S.load();
  pane.innerHTML = head('Hubungi lewat WhatsApp kalau ada kursi kosong, lalu tandai sudah dihubungi.') +
    mt.table([{ t: 'Nama' }, { t: 'Trip' }, { t: 'WhatsApp' }, { t: 'Didaftarkan' }, { t: 'Status' }, { t: 'Aksi', r: 1 }],
      s.waitlist.map((w) => `<tr>${mt.name(w.name, `${w.qty} orang${w.lang === 'en' ? ' · EN' : ''}`)}${mt.name(w.title, `berangkat ${S.tanggal(w.date)}`)}
        <td><a href="${waLink(w.wa)}" target="_blank" rel="noopener">${esc(w.wa)}</a></td>${mt.text(S.tanggal(w.createdAt))}
        <td><select class="input mt-select" data-ws="${w.id}" aria-label="Status ${esc(w.name)}"><option value="baru" ${w.status === 'baru' ? 'selected' : ''}>Baru</option><option value="dihubungi" ${w.status === 'dihubungi' ? 'selected' : ''}>Sudah dihubungi</option></select></td>
        ${mt.acts(mt.btn(`data-wd="${w.id}"`, 'Hapus', BIN, ' is-del'))}</tr>`),
      'Belum ada yang masuk daftar tunggu. Tombolnya muncul di halaman paket kalau ada tanggal yang penuh.');
  $$('[data-ws]', pane).forEach((sel) => (sel.onchange = async () => { if (await send(() => S.setWaitStatus(sel.dataset.ws, sel.value))) { toast('Status diubah.'); redraw(); } }));
  $$('[data-wd]', pane).forEach((b) => (b.onclick = async () => { if (await ask('Hapus dari daftar tunggu?', 'Hapus')) { if (await send(() => S.deleteWait(b.dataset.wd))) redraw(); } }));
}

// ---------- activity log ----------
function listAudit(pane) {
  const rows = S.load().audit || [];
  pane.innerHTML = head('150 aktivitas terakhir: login (termasuk yang gagal) dan setiap perubahan yang dibuat dari panel ini. Waktu server.') +
    mt.table([{ t: 'Waktu' }, { t: 'Siapa' }, { t: 'IP' }, { t: 'Aksi' }, { t: 'Detail' }],
      rows.map((r) => `<tr><td class="mt-nowrap">${esc(r.at)}</td>${mt.text(r.actor)}${mt.mono(r.ip)}${mt.text(r.action === 'owner_write' ? r.target : r.action + (r.target ? ' ' + r.target : ''))}<td class="mt-wrap">${esc(r.detail || '')}</td></tr>`),
      'Belum ada aktivitas tercatat.');
}

// ---------- FAQ ----------
const FAQ_CATS = { open: 'Pesan open trip', private: 'Pesan custom trip', price: 'Harga dan tiket pesawat', payment: 'Pembayaran dan pembatalan', after: 'Setelah memesan' };
function listFaqs(pane, redraw) {
  const s = S.load();
  pane.innerHTML = head('Tampil di halaman FAQ dan di beranda (5 teratas). Urutan di sini sama dengan urutan tampil. Jawaban boleh beberapa baris.', '<button class="btn btn-sun" id="addfq">Tambah FAQ</button>') +
    mt.table([{ t: 'Pertanyaan' }, { t: 'Kategori' }, { t: 'Inggris' }, { t: 'Urutan' }, { t: 'Aksi', r: 1 }],
      s.faqs.map((f, i) => `<tr><td class="mt-wrap"><div class="mt-name"><strong>${esc(f.question)}</strong><small>${esc(f.answer.length > 110 ? f.answer.slice(0, 110) + '…' : f.answer)}</small></div></td>
        ${mt.text(FAQ_CATS[f.category])}${mt.pill(!!(f.questionEn && f.answerEn), 'Ada', 'Kosong')}
        <td><div class="mt-order"><button type="button" class="mt-ord" data-fu="${f.id}" ${i === 0 ? 'disabled' : ''} aria-label="Naikkan">↑</button><button type="button" class="mt-ord" data-fd="${f.id}" ${i === s.faqs.length - 1 ? 'disabled' : ''} aria-label="Turunkan">↓</button></div></td>
        ${mt.acts(mt.btn(`data-fe="${f.id}"`, 'Ubah'), mt.btn(`data-fx="${f.id}"`, 'Hapus', BIN, ' is-del'))}</tr>`),
      'Belum ada FAQ.', 'Kalau teks Inggris kosong, halaman /en memakai teks Indonesia.');
  $('#addfq').onclick = () => editFaq(pane, null, redraw);
  $$('[data-fe]', pane).forEach((b) => (b.onclick = () => editFaq(pane, s.faqs.find((x) => x.id === Number(b.dataset.fe)), redraw)));
  $$('[data-fu]', pane).forEach((b) => (b.onclick = async () => { if (await send(() => S.moveFaq(Number(b.dataset.fu), -1))) redraw(); }));
  $$('[data-fd]', pane).forEach((b) => (b.onclick = async () => { if (await send(() => S.moveFaq(Number(b.dataset.fd), 1))) redraw(); }));
  $$('[data-fx]', pane).forEach((b) => (b.onclick = async () => { if (await ask('Hapus FAQ ini?', 'Hapus FAQ')) { if (await send(() => S.deleteFaq(Number(b.dataset.fx)))) redraw(); } }));
}

function editFaq(pane, orig, redraw) {
  sub(pane, orig ? 'Ubah FAQ' : 'FAQ baru');
  const f = orig || { id: 0, category: 'open', question: '', answer: '', questionEn: '', answerEn: '' };
  pane.innerHTML = `<form class="block" id="faqf"><h2>${orig ? 'Ubah FAQ' : 'FAQ baru'}</h2><div class="form-grid">
    <label class="field full"><span>Kategori</span><select class="input" name="category">${Object.entries(FAQ_CATS).map(([k, l]) => `<option value="${k}" ${f.category === k ? 'selected' : ''}>${l}</option>`).join('')}</select></label>
    <label class="field full"><span>Pertanyaan (Indonesia)</span><input class="input" name="question" maxlength="255" value="${esc(f.question)}"></label>
    <label class="field full"><span>Jawaban (Indonesia)</span><textarea class="input" name="answer" rows="6">${esc(f.answer)}</textarea></label>
    <div class="en-box full"><div class="field"><span>Bahasa Inggris (kosong = halaman /en memakai teks Indonesia)</span></div>
      <label class="field"><span>Question</span><input class="input" name="questionEn" maxlength="255" value="${esc(f.questionEn)}"></label>
      <label class="field"><span>Answer</span><textarea class="input" name="answerEn" rows="6">${esc(f.answerEn)}</textarea></label></div>
  </div><div style="display:flex;gap:10px;margin-top:10px"><button class="btn btn-sun">Simpan FAQ</button><button class="btn btn-line" type="button" id="cancel">Batal</button></div></form>`;
  const form = $('#faqf', pane);
  $('#cancel', form).onclick = redraw;
  form.onsubmit = async (e) => {
    e.preventDefault();
    const fd = Object.fromEntries(new FormData(form));
    if (await submitting(form, () => S.saveFaq({ id: f.id, category: fd.category, question: fd.question.trim(), answer: fd.answer.trim(), questionEn: fd.questionEn.trim(), answerEn: fd.answerEn.trim() }))) { toast('FAQ tersimpan.'); redraw(); }
  };
}

// ---------- promo codes ----------
function listPromos(pane, redraw) {
  const s = S.load();
  const desc = (p) => (p.kind === 'percent' ? `${p.value}%` : S.rupiah(p.value));
  pane.innerHTML = head('Kode promo dipotong dari total pesanan open trip.', '<button class="btn btn-sun" id="addpr">Tambah kode</button>') +
    mt.table([{ t: 'Kode' }, { t: 'Potongan', r: 1 }, { t: 'Dipakai', r: 1 }, { t: 'Berlaku sampai' }, { t: 'Status' }, { t: 'Aksi', r: 1 }],
      s.promos.map((p) => `<tr><td><code class="mt-mono mt-code">${esc(p.code)}</code></td>${mt.num(desc(p))}${mt.num(p.quota ? `${p.used} dari ${p.quota}` : `${p.used} kali`)}
        ${mt.text(p.validUntil ? S.tanggal(p.validUntil) : 'Tanpa batas')}${mt.pill(p.active)}${mt.acts(mt.btn(`data-pe="${esc(p.code)}"`, 'Ubah'), mt.btn(`data-pd="${esc(p.code)}"`, 'Hapus', BIN, ' is-del'))}</tr>`),
      'Belum ada kode promo.', 'Kuota kosong berarti tanpa batas pemakaian.');
  $('#addpr').onclick = () => editPromo(pane, null, redraw);
  $$('[data-pe]', pane).forEach((b) => (b.onclick = () => editPromo(pane, s.promos.find((x) => x.code === b.dataset.pe), redraw)));
  $$('[data-pd]', pane).forEach((b) => (b.onclick = async () => { if (await ask(`Hapus kode ${b.dataset.pd}? Pesanan yang sudah memakai tetap tersimpan.`, 'Hapus kode')) { if (await send(() => S.deletePromo(b.dataset.pd))) redraw(); } }));
}

function editPromo(pane, orig, redraw) {
  sub(pane, orig ? orig.code : 'Kode promo baru');
  const p = orig || { code: '', kind: 'percent', value: 10, validUntil: '', quota: null, active: true };
  pane.innerHTML = `<form class="block" id="prf"><h2>${orig ? 'Ubah kode promo' : 'Kode promo baru'}</h2><div class="form-grid">
    <label class="field"><span>Kode</span><input class="input" name="code" value="${esc(p.code)}" ${orig ? 'readonly' : ''} placeholder="Misalnya: EARLYBIRD" autocapitalize="characters"></label>
    <label class="field"><span>Jenis potongan</span><select class="input" name="kind"><option value="percent" ${p.kind === 'percent' ? 'selected' : ''}>Persen dari total</option><option value="fixed" ${p.kind === 'fixed' ? 'selected' : ''}>Nominal rupiah</option></select></label>
    <label class="field"><span>Besar potongan (persen atau Rp)</span><input class="input" name="value" type="number" min="1" value="${p.value}"></label>
    <label class="field"><span>Berlaku sampai (kosong = tanpa batas)</span><input class="input" name="validUntil" type="date" value="${p.validUntil || ''}"></label>
    <label class="field"><span>Kuota pemakaian (kosong = tanpa batas)</span><input class="input" name="quota" type="number" min="1" value="${p.quota ?? ''}"></label>
    <div class="field" style="align-self:end"><label class="switch"><input type="checkbox" name="active" ${p.active ? 'checked' : ''}> Aktif</label></div>
  </div><div style="display:flex;gap:10px;margin-top:10px"><button class="btn btn-sun">Simpan kode</button><button class="btn btn-line" type="button" id="cancel">Batal</button></div></form>`;
  const f = $('#prf', pane);
  $('#cancel', f).onclick = redraw;
  f.onsubmit = async (e) => {
    e.preventDefault();
    const fd = new FormData(f);
    const next = { code: fd.get('code').trim().toUpperCase(), kind: fd.get('kind'), value: Number(fd.get('value')) || 0, validUntil: fd.get('validUntil'), quota: fd.get('quota') === '' ? null : Number(fd.get('quota')), active: !!fd.get('active') };
    if (!next.code) return toast('Isi kode promo dulu.');
    if (await submitting(f, () => S.savePromo(next))) { toast('Kode promo tersimpan.'); redraw(); }
  };
}

// ---------- reviews ----------
function listReviews(pane, redraw) {
  const s = S.load();
  if (!s.reviews.length) { pane.innerHTML = '<div class="empty">Belum ada ulasan. Customer bisa menulis ulasan dari halaman pesanan setelah trip selesai dan lunas.</div>'; return; }
  pane.innerHTML = head('Ulasan baru tampil di halaman paket setelah Anda setujui.') + `<div class="rows">${s.reviews.map((r) => `<div class="bk">
    <div class="bk-top"><div class="bk-who"><strong>${esc(r.name)}</strong><span class="bk-stars" aria-label="${r.rating} dari 5">${'★'.repeat(r.rating)}<i>${'★'.repeat(5 - r.rating)}</i></span></div><span class="mt-pill${r.approved ? '' : ' is-warn'}">${r.approved ? 'Tampil' : 'Menunggu persetujuan'}</span></div>
    <div class="muted">${esc(S.getPkg(r.packageId)?.title || r.packageId)} · pesanan ${esc(r.bookingId)} · ${S.tanggal(r.createdAt)}</div>
    <div class="bk-body">${esc(r.body)}</div>
    <div class="bk-acts"><button class="btn btn-line btn-sm" data-ra="${r.id}" data-v="${r.approved ? 0 : 1}">${r.approved ? 'Sembunyikan' : 'Setujui dan tampilkan'}</button><button class="btn btn-line btn-sm" data-rd="${r.id}">Hapus</button></div></div>`).join('')}</div>`;
  $$('[data-ra]', pane).forEach((b) => (b.onclick = async () => { if (await send(() => S.setReviewApproved(b.dataset.ra, b.dataset.v === '1'))) { toast('Ulasan diperbarui.'); redraw(); } }));
  $$('[data-rd]', pane).forEach((b) => (b.onclick = async () => { if (await ask('Hapus ulasan ini?', 'Hapus ulasan')) { if (await send(() => S.deleteReview(b.dataset.rd))) redraw(); } }));
}

// ---------- settings ----------
// ---------- flights ----------
function listFlights(pane) {
  const s = S.load();
  const a = s.airlabs;
  const rows = flightRows(s).filter(({ f }) => f.date >= S.addDays(S.today(), -1));
  pane.innerHTML = (a.key ? '' : '<div class="owner-warn">API key AirLabs belum diatur. Isi <code>AIRLABS_KEY</code> di file <code>.env</code> server, lalu simpan ulang paketnya.</div>')
    + head(`Kuota AirLabs hari ini: ${a.used} dari ${a.limit} request. Cek status otomatis berhenti di ${a.statusLimit}, sisanya untuk mengambil jadwal. Status dicek mulai 9 jam sebelum berangkat. Jam dalam waktu setempat bandara.`)
    + mt.table([{ t: 'Tanggal' }, { t: 'Paket' }, { t: 'Penerbangan' }, { t: 'Jadwal' }, { t: 'Status' }, { t: 'Dicek' }, { t: 'Catatan' }],
      rows.map(({ p, leg, f }) => `<tr><td class="mt-nowrap">${S.tanggal(f.date)}</td>${mt.name(p.title, leg === 'go' ? 'Pergi' : 'Pulang')}${mt.mono(f.no)}${mt.text(flightTime(f))}
        <td>${f.delay > 0 || f.status === 'cancelled' ? `<span class="mt-pill is-bad">${esc(flightStatus(f))}</span>` : flightStatus(f) ? `<span class="mt-pill is-off">${esc(flightStatus(f))}</span>` : '<span class="mt-dash">-</span>'}</td>
        ${mt.text(f.checkedAt ? `${S.tanggal(f.checkedAt)} ${f.checkedAt.slice(11, 16)}` : '')}<td class="mt-wrap">${esc(f.note)}</td></tr>`),
      'Belum ada nomor penerbangan. Isi di form paket, bagian jadwal keberangkatan.');
}

function settings(pane, redraw) {
  const s = S.load(); const st = s.settings;
  pane.innerHTML = `<form class="block" id="sf"><h2>Pengaturan</h2><div class="form-grid">
    <label class="field"><span>Nama brand</span><input class="input" name="brand" value="${esc(st.brand)}"></label>
    <div class="field full"><span>Kontak dan media sosial</span><small class="muted">Tampil di bagian bawah setiap halaman. Kosongkan yang tidak dipakai.</small></div>
    <label class="field"><span>Nomor WhatsApp admin</span><input class="input" name="whatsapp" type="tel" value="${esc(st.whatsapp)}" placeholder="Contoh: 62812xxxx"></label>
    <label class="field"><span>Nomor telepon (opsional)</span><input class="input" name="phone" type="tel" value="${esc(st.phone)}" placeholder="Contoh: 021 1234 5678"></label>
    <label class="field"><span>Email admin</span><input class="input" name="email" type="email" value="${esc(st.email)}"></label>
    <label class="field"><span>Instagram</span><input class="input" name="instagram" value="${esc(st.instagram)}" placeholder="@akun atau link profil"></label>
    <label class="field"><span>TikTok</span><input class="input" name="tiktok" value="${esc(st.tiktok)}" placeholder="@akun atau link profil"></label>
    <label class="field"><span>Facebook</span><input class="input" name="facebook" value="${esc(st.facebook)}" placeholder="Nama halaman atau link"></label>
    <label class="field"><span>YouTube</span><input class="input" name="youtube" value="${esc(st.youtube)}" placeholder="@channel atau link"></label>
    <div class="field full"><span>Foto atas halaman Custom trip</span><small class="muted">Foto lebar di bagian atas halaman Custom trip. Kosong = foto bawaan.</small>
      <div id="heroprev" style="margin:8px 0"><img src="${esc(st.privateHero || 'img/private-hero.webp')}" alt="" style="width:100%;max-width:420px;aspect-ratio:16/7;object-fit:cover;border-radius:12px"></div>
      <div style="display:flex;gap:10px;flex-wrap:wrap"><label class="btn btn-line btn-sm" for="heroin">Ganti foto</label><input type="file" id="heroin" accept="image/*" hidden><button type="button" class="btn btn-line btn-sm" id="herorm"${st.privateHero ? '' : ' hidden'}>Pakai foto bawaan</button></div></div>
    <div class="field full"><span>Notifikasi pesanan</span><small class="muted">Saat customer mengirim permintaan custom trip, owner diberi tahu otomatis. Pesannya berisi nama, nomor WhatsApp (dengan tautan untuk membalas) dan email customer, negara, rencana per hari, jumlah orang, estimasi, dan catatan.</small></div>
    <label class="field"><span>Beri tahu lewat</span><select class="input" name="notifyChannel">${[['off', 'Tidak ada'], ['telegram', 'Telegram'], ['email', 'Email (Gmail)'], ['both', 'Telegram dan email']].map(([k, l]) => `<option value="${k}" ${st.notifyChannel === k ? 'selected' : ''}>${l}</option>`).join('')}</select></label>
    <label class="field"><span>Chat ID Telegram penerima</span><input class="input" name="notifyChat" value="${esc(st.notifyChat)}" placeholder="Kosong = TELEGRAM_OWNER_CHAT_ID di .env"></label>
    <label class="field"><span>Email penerima</span><input class="input" name="notifyEmail" type="email" value="${esc(st.notifyEmail)}" placeholder="Kosong = email admin di atas"></label>
    <div class="field full"><div class="note">Bot Telegram: <b>${s.notify?.telegram ? 'siap' : 'belum diatur'}</b>${s.notify?.telegram ? '' : ' (isi <code>TELEGRAM_BOT_TOKEN</code> dan <code>TELEGRAM_OWNER_CHAT_ID</code> di .env server)'} · Pengirim email (SMTP): <b>${s.notify?.email ? 'siap' : 'belum diatur'}</b>${s.notify?.email ? '' : ' (isi <code>email.*</code> di .env server)'}. Simpan pengaturan dulu, lalu tekan tombol uji.</div>
      <div style="margin-top:8px"><button type="button" class="btn btn-line btn-sm" id="ntest">Kirim pesan uji</button> <span class="muted" id="nres" style="white-space:pre-line"></span></div></div>
    <div class="field full"><span>Pemesanan</span></div>
    <label class="field"><span>Batas bayar setelah pesan (jam)</span><input class="input" name="payExpiryHours" type="number" min="1" max="720" value="${st.payExpiryHours}"></label>
    <div class="field full"><div class="note">Customer membayar lunas saat memesan. Pesanan yang lewat batas bayar otomatis kedaluwarsa dan kursinya dilepas. Aturan baru berlaku untuk pesanan berikutnya.</div></div>
    <div class="field full"><span>Pembayaran</span><div class="note">Midtrans belum disambungkan. Nanti di sini diisi kunci Midtrans di sisi server, bukan di browser.</div></div>
  </div><div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:10px"><button class="btn btn-sun">Simpan</button><button type="button" class="btn btn-line" id="reset">Kembalikan data contoh</button></div></form>`;
  const f = $('#sf', pane);
  // banner photo: uploaded at once (preview below), but only becomes live when the form is saved
  let hero = st.privateHero || '';
  $('#heroin', f).onchange = async (e) => { const file = e.target.files[0]; if (!file) return; if (await send(async () => { hero = await S.uploadImage(await shrink(file, 2000)); })) { $('#heroprev img', f).src = hero; $('#herorm', f).hidden = false; toast('Foto siap. Jangan lupa simpan.'); } };
  $('#herorm', f).onclick = () => { hero = ''; $('#heroprev img', f).src = 'img/private-hero.webp'; $('#herorm', f).hidden = true; };
  f.onsubmit = async (e) => {
    e.preventDefault(); const fd = new FormData(f);
    const next = { brand: fd.get('brand').trim() || 'Jelajah Awan', whatsapp: fd.get('whatsapp').trim(), email: fd.get('email').trim(),
      ...Object.fromEntries(['phone', 'instagram', 'tiktok', 'facebook', 'youtube'].map((k) => [k, fd.get(k).trim()])),
      payExpiryHours: Number(fd.get('payExpiryHours')) || 24, privateHero: hero, notifyChannel: fd.get('notifyChannel'), notifyChat: fd.get('notifyChat').trim(), notifyEmail: fd.get('notifyEmail').trim() };
    if (await submitting(f, () => S.saveSettings(next))) { applyBrand(); toast('Pengaturan tersimpan.'); redraw(); }
  };
  $('#ntest', f).onclick = async () => {
    const b = $('#ntest', f); b.disabled = true; $('#nres', f).textContent = 'Mengirim…';
    try { $('#nres', f).textContent = (await S.notifyTest()).result.join('\n'); } catch (e) { $('#nres', f).textContent = e.message; } finally { b.disabled = false; }
  };
  $('#reset', f).onclick = async () => { if (await ask('Hapus semua perubahan, pesanan, daftar tunggu, promo, dan ulasan, lalu pakai data contoh lagi?', 'Pulihkan data contoh')) { if (await send(S.reset)) { applyBrand(); toast('Data contoh dipulihkan.'); redraw(); } } };
}

// downscale a photo before upload (max 1200px, JPEG)
function shrink(file, max = 1200) {
  return new Promise((res, rej) => {
    const img = new Image(); const url = URL.createObjectURL(file);
    img.onload = () => { const k = Math.min(1, max / Math.max(img.width, img.height)); const c = document.createElement('canvas'); c.width = Math.round(img.width * k); c.height = Math.round(img.height * k); c.getContext('2d').drawImage(img, 0, 0, c.width, c.height); URL.revokeObjectURL(url); c.toBlob((blob) => (blob ? res(blob) : rej(new Error('Gambar tidak bisa diproses.'))), 'image/jpeg', 0.8); };
    img.onerror = () => { URL.revokeObjectURL(url); rej(new Error('Gambar tidak bisa dibaca.')); };
    img.src = url;
  });
}
