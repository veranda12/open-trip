// Owner panel. Needs a login; every change is sent to the server through store.js,
// which answers with the fresh data, and the panel redraws from that. Indonesian only.
import * as S from './store.js';
import { cover, toast, esc, ask, applyBrand, submitting, modal } from './app.js';
import { CITIES, cityLabel, findCity } from './places.js';

const $ = (sel, el = document) => el.querySelector(sel);
const $$ = (sel, el = document) => [...el.querySelectorAll(sel)];
const DIR_LONG = { out: 'Dari Indonesia ke luar negeri', in: 'Dari luar negeri ke Indonesia' };
const LABEL = { pesanan: 'Pesanan', tunggu: 'Daftar tunggu', pesawat: 'Penerbangan', ulasan: 'Ulasan', paket: 'Paket', destinasi: 'Destinasi', custom: 'Custom trip', promo: 'Promo', faq: 'FAQ', pengaturan: 'Pengaturan', log: 'Aktivitas' };
const GROUPS = [['Operasional', ['pesanan', 'tunggu', 'pesawat', 'ulasan']], ['Katalog', ['paket', 'destinasi', 'custom', 'promo', 'faq']], ['Sistem', ['pengaturan', 'log']]];
const VIEW = () => ({ paket: listPackages, destinasi: listDests, custom: listCustom, pesanan: listBookings, tunggu: listWaitlist, promo: listPromos, faq: listFaqs, log: listAudit, ulasan: listReviews, pesawat: listFlights, pengaturan: settings });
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
const head = (text, btn) => `<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;gap:10px;flex-wrap:wrap"><p class="muted" style="margin:0">${text}</p>${btn || ''}</div>`;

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
  t.bar.hidden = false;
  $('.os-crumb', t.bar).textContent = label;
  $('.os-back', t.bar).textContent = `← ${LABEL[t.key]}`;
  t.title = `${LABEL[t.key]} · ${label}`;
  t.paint();
}

function mountShell(main) {
  document.body.classList.add('owner-shell');
  const owner = S.load().owner;
  const tabs = [];
  let active = null; let seq = 0;
  const counts = () => {
    const s = S.load();
    return { pesanan: s.bookings.filter((b) => ['menunggu_pembayaran', 'permintaan'].includes(b.status)).length, tunggu: s.waitlist.filter((w) => w.status === 'baru').length, ulasan: s.reviews.filter((r) => !r.approved).length, pesawat: flightRows(s).filter(({ f }) => f.date >= S.today() && (f.delay > 0 || f.status === 'cancelled')).length };
  };
  main.innerHTML = `<div class="os" id="os">
    <aside class="os-side" aria-label="Menu panel owner">
      <div class="os-brand"><img src="img/logo.png" alt="" width="28" height="28"><span data-brand></span></div>
      <nav>${GROUPS.map(([g, keys]) => `<div class="os-group"><h3>${g}</h3>${keys.map((k) => `<button type="button" class="os-item" data-k="${k}"><span>${LABEL[k]}</span><span class="os-n" hidden></span></button>`).join('')}</div>`).join('')}</nav>
      <div class="os-foot"><a href="./" target="_blank" rel="noopener">Lihat situs ↗</a><span class="muted">Masuk sebagai ${esc(owner)}</span><a href="owner" id="logout">Keluar</a></div>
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
  };
  const showList = (t) => {
    t.sub = false; t.dirty = false; t.bar.hidden = true;
    t.title = LABEL[t.key]; t.seen = S.load();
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
    view.innerHTML = '<div class="os-bar" hidden><button type="button" class="btn btn-line btn-sm os-back"></button><span class="os-crumb"></span></div><div class="os-body"></div>';
    views.append(view);
    const t = { id: ++seq, key, title: LABEL[key], view, bar: $('.os-bar', view), body: $('.os-body', view), sub: false, dirty: false, scroll: 0, seen: null, paint };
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
    if (!tabs.length) { active = null; return open('pesanan'); }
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
  window.addEventListener('beforeunload', (e) => { if (root.isConnected && tabs.some((t) => t.dirty)) { e.preventDefault(); e.returnValue = ''; } });
  open('pesanan');
}

function loginForm(main) {
  document.body.classList.remove('owner-shell');
  main.innerHTML = `<div class="wrap" style="max-width:560px"><div class="page-head"><h1>Panel owner</h1><p class="muted">Masuk untuk mengatur paket, destinasi, dan pesanan.</p></div>
    <form class="block" id="lf"><label class="field"><span>Email</span><input class="input" name="email" type="email" autocomplete="username" required></label>
    <label class="field"><span>Password</span><input class="input" name="password" type="password" autocomplete="current-password" required></label>
    <label class="field" id="codef" hidden><span>Kode autentikator (6 angka)</span><input class="input" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7"></label>
    <p class="form-error" role="alert" id="lferr" hidden></p>
    <button class="btn btn-sun btn-block">Masuk</button></form><div style="height:60px"></div></div>`;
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

// ---------- packages ----------
function listPackages(pane, redraw) {
  const s = S.load();
  pane.innerHTML = head(`${s.packages.length} paket. Harga per orang = harga darat + tiket pesawat.`, '<button class="btn btn-sun" id="addp">Tambah paket</button>') + `
    <div class="rows">${s.packages.map((p) => `<div class="row"><div class="cover">${cover(p)}</div><div><strong>${esc(p.title)}</strong><div class="muted" style="font-size:14px">${DIR_LONG[p.direction]} · ${p.days} hari · mulai ${S.rupiah(S.fromPrice(p))} · ${S.upcoming(p).length} jadwal · ${p.itinerary.length ? p.itinerary.length + ' hari itinerary' : 'belum ada itinerary'}${p.titleEn ? '' : ' · teks Inggris belum diisi'}</div>${p.published ? '<span class="badge badge-sea">Tampil</span>' : '<span class="badge">Disembunyikan</span>'}</div>
      <div class="acts"><button class="btn btn-line btn-sm" data-edit="${esc(p.id)}">Ubah</button><a class="btn btn-line btn-sm" href="trip/${esc(p.id)}">Lihat</a><button class="btn btn-line btn-sm" data-del="${esc(p.id)}">Hapus</button></div></div>`).join('')}</div>`;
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
  pane.innerHTML = head('Destinasi ini dipakai untuk paket open trip. Custom trip diatur di menu Custom trip.', '<button class="btn btn-sun" id="addd">Tambah destinasi</button>') + `
    <div class="rows">${s.destinations.map((d) => `<div class="row"><div class="cover">${cover(d, d.name)}</div><div><strong>${esc(d.name)}, ${esc(d.country)}</strong><div class="muted" style="font-size:14px">${DIR_LONG[d.direction]} · ${d.days} hari · private ${S.rupiah(d.privatePrice)} + tiket ${S.rupiah(d.privateTicket)} per orang${d.requirements ? '' : ' · persyaratan belum diisi'}</div></div>
      <div class="acts"><button class="btn btn-line btn-sm" data-edit="${esc(d.id)}">Ubah</button><button class="btn btn-line btn-sm" data-del="${esc(d.id)}">Hapus</button></div></div>`).join('')}</div>`;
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

// ---------- custom trip: countries, regions, cities, attractions, travel times ----------
// The customer's builder follows these numbers (public/js/customtrip.js); the server checks them again.
const hrs = (n) => String(Math.round(Number(n) * 10) / 10).replace('.', ',');
function listCustom(pane, redraw) {
  const s = S.load();
  const list = s.custom || [];
  pane.innerHTML = head(`${list.length} negara untuk custom trip. Customer memilih satu negara, lalu satu kota per hari dari wilayah yang Anda buat. Permintaan masuk ke Pesanan untuk Anda setujui.`, '<span style="display:flex;gap:8px;flex-wrap:wrap"><button class="btn btn-line" id="ctdemo">Muat contoh China dan Korea</button><button class="btn btn-sun" id="addc">Tambah negara</button></span>') + `
    <div class="rows">${list.map((c) => `<div class="row"><div class="cover">${cover(c, c.name)}</div><div><strong>${esc(c.name)}</strong><div class="muted" style="font-size:14px">${DIR_LONG[c.direction]} · ${c.regions.length} wilayah · ${c.cities.length} kota · ${c.spots.length} tempat wisata · ${c.legs.length} rute · ${c.minDays} sampai ${c.maxDays} hari · min. ${c.minPax} orang</div>${c.active ? '<span class="badge badge-sea">Tampil</span>' : '<span class="badge">Disembunyikan</span>'}</div>
      <div class="acts"><button class="btn btn-line btn-sm" data-edit="${esc(c.id)}">Ubah</button><a class="btn btn-line btn-sm" href="custom-trip?country=${encodeURIComponent(c.id)}${c.direction === 'in' ? '&dir=in' : ''}">Lihat</a><button class="btn btn-line btn-sm" data-del="${esc(c.id)}">Hapus</button></div></div>`).join('') || '<div class="empty">Belum ada negara. Tambah sendiri, atau muat contoh China dan Korea lalu ubah sesuai kebutuhan.</div>'}</div>`;
  $('#addc').onclick = () => editCustom(pane, null, redraw);
  $('#ctdemo').onclick = async () => {
    if (!(await ask('Muat contoh China dan Korea Selatan? Negara contoh dengan ID yang sama akan ditimpa. Negara lain dan pesanan tidak berubah.', 'Muat contoh'))) return;
    if (await send(S.customDemo)) { toast('Contoh China dan Korea dimuat.'); redraw(); }
  };
  $$('[data-edit]', pane).forEach((b) => (b.onclick = () => editCustom(pane, b.dataset.edit, redraw)));
  $$('[data-del]', pane).forEach((b) => (b.onclick = async () => {
    const c = list.find((x) => x.id === b.dataset.del);
    if (!(await ask(`Hapus ${c.name} dari custom trip? Semua wilayah, kota, tempat wisata, dan rutenya ikut terhapus. Pesanan yang sudah masuk tetap tersimpan.`, 'Hapus negara'))) return;
    if (await send(() => S.deleteCustom(c.id))) { toast('Negara dihapus.'); redraw(); }
  }));
}

function blankCustom() {
  const r = S.newId('r'); const c = S.newId('c');
  return { id: S.newId('ct'), name: '', nameEn: '', direction: 'out', active: false, image: '', desc: '', descEn: '', ticketPrice: 7000000,
    minDays: 4, maxDays: 10, minPax: 2, leadDays: 30, maxHoursDay: 8, maxSpotsDay: 4, longLegHours: 4, longLegMode: 'travel', travelDaySpots: 1, twoRegionDays: 7,
    regions: [{ id: r, name: '', nameEn: '' }], cities: [{ id: c, regionId: r, name: '', nameEn: '', intlAirport: true, airport: '', dayPrice: 1500000 }], spots: [], legs: [] };
}

function editCustom(pane, id, redraw) {
  const s = S.load();
  const orig = id ? (s.custom || []).find((x) => x.id === id) : null;
  sub(pane, orig ? orig.name : 'Negara baru');
  const c = JSON.parse(JSON.stringify(orig || blankCustom()));
  const NUM = new Set(['ticketPrice', 'minDays', 'maxDays', 'minPax', 'leadDays', 'maxHoursDay', 'maxSpotsDay', 'longLegHours', 'travelDaySpots', 'twoRegionDays', 'dayPrice', 'hours', 'price']);
  // every input carries data-p="field" or data-p="list|index|field"; typing updates c, adding or removing redraws
  const inp = (p, v, attrs = '') => `<input class="input" data-p="${p}" value="${esc(v ?? '')}" ${attrs}>`;
  const num = (p, v, attrs = '') => `<input class="input" data-p="${p}" type="number" inputmode="decimal" value="${v ?? ''}" ${attrs}>`;
  const cityName = (cid) => c.cities.find((x) => x.id === cid)?.name || '(tanpa nama)';
  const citySel = (p, v) => `<select class="input" data-p="${p}">${c.cities.map((x) => `<option value="${esc(x.id)}"${x.id === v ? ' selected' : ''}>${esc(x.name || '(tanpa nama)')}</option>`).join('')}</select>`;
  const del = (list, i) => `<button type="button" class="btn btn-line btn-sm" data-rm="${list}|${i}" aria-label="Hapus">Hapus</button>`;
  const draw = () => {
    pane.innerHTML = `<form class="block ct-edit" id="cf" novalidate><h2>${orig ? 'Ubah negara custom trip' : 'Negara custom trip baru'}</h2>
      <div class="form-grid">
        <label class="field"><span>Nama negara</span>${inp('name', c.name, 'required placeholder="Misalnya: China"')}</label>
        <label class="field"><span>Arah perjalanan</span><select class="input" data-p="direction"><option value="out"${c.direction === 'out' ? ' selected' : ''}>${DIR_LONG.out}</option><option value="in"${c.direction === 'in' ? ' selected' : ''}>${DIR_LONG.in}</option></select></label>
        <label class="field"><span>Perkiraan tiket pesawat pulang pergi per orang (Rp)</span>${num('ticketPrice', c.ticketPrice, 'min="0" step="50000"')}</label>
        <label class="check-row" style="align-self:end"><input type="checkbox" data-p="active"${c.active ? ' checked' : ''}><span>Tampilkan di halaman Custom trip</span></label>
        <label class="field full"><span>Deskripsi singkat</span><textarea class="input" data-p="desc" rows="2">${esc(c.desc)}</textarea></label>
        <div class="field full"><span>Foto negara</span><input class="input" type="file" accept="image/*" id="img"><small class="muted">${c.image ? 'Sudah ada foto.' : 'Opsional. Pakai foto asli.'}</small>${c.image ? '<button type="button" class="btn btn-line btn-sm" id="rmimg" style="margin-top:6px">Hapus foto</button>' : ''}</div>
        <details class="field full en-box"><summary>Teks bahasa Inggris (kosong = pakai teks Indonesia)</summary><div class="form-grid" style="margin-top:12px">
          <label class="field"><span>Nama negara (Inggris)</span>${inp('nameEn', c.nameEn)}</label>
          <label class="field full"><span>Deskripsi (Inggris)</span><textarea class="input" data-p="descEn" rows="2">${esc(c.descEn)}</textarea></label>
        </div></details>

        <div class="field full"><span>Aturan</span><small class="muted">Angka ini menjaga supaya customer tidak memilih tempat yang terlalu jauh di hari yang sama.</small></div>
        <label class="field"><span>Lama trip minimal (hari)</span>${num('minDays', c.minDays, 'min="1" max="30"')}</label>
        <label class="field"><span>Lama trip maksimal (hari)</span>${num('maxDays', c.maxDays, 'min="1" max="30"')}</label>
        <label class="field"><span>Minimal orang</span>${num('minPax', c.minPax, 'min="1" max="60"')}</label>
        <label class="field"><span>Pesan paling lambat (hari sebelum berangkat)</span>${num('leadDays', c.leadDays, 'min="0" max="365"')}</label>
        <label class="field"><span>Maksimal jam per hari</span>${num('maxHoursDay', c.maxHoursDay, 'min="1" max="16" step="0.5"')}<small class="muted">Waktu di tempat wisata ditambah waktu pindah kota.</small></label>
        <label class="field"><span>Maksimal tempat wisata per hari</span>${num('maxSpotsDay', c.maxSpotsDay, 'min="1" max="10"')}</label>
        <label class="field"><span>Perjalanan dianggap jauh di atas (jam)</span>${num('longLegHours', c.longLegHours, 'min="0.5" max="24" step="0.5"')}</label>
        <label class="field"><span>Kalau perjalanan jauh</span><select class="input" data-p="longLegMode"><option value="travel"${c.longLegMode === 'travel' ? ' selected' : ''}>Jadi hari perjalanan</option><option value="block"${c.longLegMode === 'block' ? ' selected' : ''}>Tidak boleh disambung</option></select></label>
        <label class="field"><span>Tempat wisata di hari perjalanan</span>${num('travelDaySpots', c.travelDaySpots, 'min="0" max="10"')}</label>
        <label class="field"><span>Boleh dua wilayah mulai (hari)</span>${num('twoRegionDays', c.twoRegionDays, 'min="0" max="30"')}<small class="muted">0 = selalu satu wilayah.</small></label>

        <div class="field full"><span>Wilayah (${c.regions.length})</span><small class="muted">Kota yang berdekatan dikelompokkan dalam satu wilayah. Satu trip hanya di satu wilayah, kecuali trip panjang di atas.</small></div>
        <div class="full ct-erows">${c.regions.map((r, i) => `<div class="ct-erow ct-erow-r"><label class="field"><span>Nama wilayah</span>${inp(`regions|${i}|name`, r.name, 'placeholder="Misalnya: Beijing dan sekitarnya"')}</label><label class="field"><span>Nama (Inggris)</span>${inp(`regions|${i}|nameEn`, r.nameEn)}</label>${del('regions', i)}</div>`).join('')}
          <button type="button" class="btn btn-line btn-sm" data-add="regions">Tambah wilayah</button></div>

        <div class="field full"><span>Kota (${c.cities.length})</span><small class="muted">Harga per hari mencakup hotel, pemandu, dan kendaraan per orang. Hari pertama dan terakhir harus di kota dengan bandara internasional.</small></div>
        <div class="full ct-erows">${c.cities.map((x, i) => `<div class="ct-erow ct-erow-c"><label class="field"><span>Nama kota</span>${inp(`cities|${i}|name`, x.name)}</label><label class="field"><span>Nama (Inggris)</span>${inp(`cities|${i}|nameEn`, x.nameEn)}</label>
            <label class="field"><span>Wilayah</span><select class="input" data-p="cities|${i}|regionId">${c.regions.map((r) => `<option value="${esc(r.id)}"${r.id === x.regionId ? ' selected' : ''}>${esc(r.name || '(tanpa nama)')}</option>`).join('')}</select></label>
            <label class="field"><span>Harga per hari (Rp)</span>${num(`cities|${i}|dayPrice`, x.dayPrice, 'min="0" step="50000"')}</label>
            <label class="field"><span>Kode bandara</span>${inp(`cities|${i}|airport`, x.airport, 'maxlength="3" placeholder="PEK" autocapitalize="characters"')}</label>
            <label class="check-row"><input type="checkbox" data-p="cities|${i}|intlAirport"${x.intlAirport ? ' checked' : ''}><span>Bandara internasional</span></label>${del('cities', i)}</div>`).join('')}
          <button type="button" class="btn btn-line btn-sm" data-add="cities"${c.regions.length ? '' : ' disabled'}>Tambah kota</button></div>

        <div class="field full"><span>Tempat wisata (${c.spots.length})</span><small class="muted">Lama kunjungan dipakai untuk menghitung apakah satu hari masih cukup. Harga tiket per orang, 0 kalau gratis.</small></div>
        <div class="full ct-erows">${c.spots.map((x, i) => `<div class="ct-erow ct-erow-s"><label class="field"><span>Nama tempat</span>${inp(`spots|${i}|name`, x.name)}</label><label class="field"><span>Nama (Inggris)</span>${inp(`spots|${i}|nameEn`, x.nameEn)}</label>
            <label class="field"><span>Kota</span>${citySel(`spots|${i}|cityId`, x.cityId)}</label>
            <label class="field"><span>Lama (jam)</span>${num(`spots|${i}|hours`, x.hours, 'min="0.5" max="16" step="0.5"')}</label>
            <label class="field"><span>Tiket (Rp)</span>${num(`spots|${i}|price`, x.price, 'min="0" step="10000"')}</label>${del('spots', i)}</div>`).join('')}
          <button type="button" class="btn btn-line btn-sm" data-add="spots"${c.cities.length ? '' : ' disabled'}>Tambah tempat wisata</button></div>

        <div class="field full"><span>Waktu tempuh antar kota (${c.legs.length})</span><small class="muted">Hanya kota yang punya rute di sini yang bisa disambung di hari berikutnya. Contoh: Beijing ke Shanghai, kereta cepat, 4,5 jam. Harga per orang.</small></div>
        <div class="full ct-erows">${c.legs.map((l, i) => `<div class="ct-erow ct-erow-l"><label class="field"><span>Dari</span>${citySel(`legs|${i}|a`, l.a)}</label><label class="field"><span>Ke</span>${citySel(`legs|${i}|b`, l.b)}</label>
            <label class="field"><span>Jam</span>${num(`legs|${i}|hours`, l.hours, 'min="0.1" max="48" step="0.5"')}</label>
            <label class="field"><span>Harga (Rp)</span>${num(`legs|${i}|price`, l.price, 'min="0" step="10000"')}</label>
            <label class="field"><span>Moda</span>${inp(`legs|${i}|mode`, l.mode, 'placeholder="kereta cepat"')}</label>
            <label class="field"><span>Moda (Inggris)</span>${inp(`legs|${i}|modeEn`, l.modeEn, 'placeholder="high-speed train"')}</label>${del('legs', i)}</div>`).join('')}
          <button type="button" class="btn btn-line btn-sm" data-add="legs"${c.cities.length > 1 ? '' : ' disabled'}>Tambah waktu tempuh</button></div>
      </div>
      <div style="display:flex;gap:10px;margin-top:14px;flex-wrap:wrap"><button class="btn btn-sun">Simpan negara</button><button class="btn btn-line" type="button" id="cancel">Batal</button></div></form>`;
    const f = $('#cf', pane);
    const set = (el) => {
      const parts = el.dataset.p.split('|');
      const key = parts[parts.length - 1];
      const target = parts.length === 3 ? c[parts[0]][Number(parts[1])] : c;
      target[key] = el.type === 'checkbox' ? el.checked : NUM.has(key) ? (el.value === '' ? '' : Number(el.value)) : (key === 'airport' ? el.value.trim().toUpperCase() : el.value);
    };
    f.addEventListener('input', (e) => { if (e.target.dataset.p) set(e.target); });
    f.addEventListener('change', (e) => { if (e.target.dataset.p) set(e.target); });
    // a renamed region or city shows up in the lists below once it loses focus
    f.addEventListener('focusout', (e) => { const p = e.target.dataset?.p || ''; if (/^(regions|cities)\|\d+\|name$/.test(p)) { const y = scrollY; draw(); window.scrollTo(0, y); } });
    $$('[data-add]', f).forEach((b) => (b.onclick = () => {
      const k = b.dataset.add;
      if (k === 'regions') c.regions.push({ id: S.newId('r'), name: '', nameEn: '' });
      if (k === 'cities') c.cities.push({ id: S.newId('c'), regionId: c.regions[c.regions.length - 1].id, name: '', nameEn: '', intlAirport: false, airport: '', dayPrice: c.cities[c.cities.length - 1]?.dayPrice ?? 1500000 });
      if (k === 'spots') c.spots.push({ id: S.newId('s'), cityId: c.spots[c.spots.length - 1]?.cityId || c.cities[0].id, name: '', nameEn: '', hours: 2, price: 0 });
      if (k === 'legs') c.legs.push({ a: c.cities[0].id, b: c.cities[1].id, hours: 2, price: 0, mode: '', modeEn: '' });
      draw();
      const rows = $$(`[data-p^="${k}|"]`, pane); rows.length && rows[rows.length - 1].closest('.ct-erow').querySelector('input')?.focus();
    }));
    $$('[data-rm]', f).forEach((b) => (b.onclick = async () => {
      const [k, i] = b.dataset.rm.split('|'); const x = c[k][Number(i)];
      if (k === 'regions' && c.cities.some((y) => y.regionId === x.id)) return toast('Wilayah ini masih punya kota. Pindahkan atau hapus kotanya dulu.');
      if (k === 'cities') {
        const n = c.spots.filter((y) => y.cityId === x.id).length + c.legs.filter((y) => y.a === x.id || y.b === x.id).length;
        if (n && !(await ask(`Hapus ${x.name || 'kota ini'}? ${n} tempat wisata dan waktu tempuhnya ikut terhapus.`, 'Hapus kota'))) return;
        c.spots = c.spots.filter((y) => y.cityId !== x.id); c.legs = c.legs.filter((y) => y.a !== x.id && y.b !== x.id);
      }
      c[k].splice(Number(i), 1); draw();
    }));
    $('#img', f).onchange = async (e) => { const file = e.target.files[0]; if (!file) return; if (await send(async () => { c.image = await S.uploadImage(await shrink(file)); })) draw(); };
    $('#rmimg', f) && ($('#rmimg', f).onclick = () => { c.image = ''; draw(); });
    $('#cancel', f).onclick = redraw;
    f.onsubmit = async (e) => {
      e.preventDefault();
      if (!c.name.trim()) return toast('Isi nama negara dulu.');
      const unnamed = c.cities.find((x) => !x.name.trim()) || c.spots.find((x) => !x.name.trim()) || c.regions.find((x) => !x.name.trim());
      if (unnamed) return toast('Ada wilayah, kota, atau tempat wisata yang belum diberi nama.');
      if (c.legs.some((l) => l.a === l.b)) return toast('Waktu tempuh: kota asal dan tujuan harus berbeda.');
      if (await submitting(f, () => S.saveCustom(c))) { toast(`${c.name} tersimpan.`); redraw(); }
    };
  };
  draw();
  window.scrollTo(0, 0);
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
  pane.innerHTML = `<div class="filters" style="margin-bottom:14px"><label class="field"><span>Status</span><select class="input" id="bf"><option value="">Semua (${s.bookings.length})</option>${Object.entries(S.STATUS).map(([k, v]) => `<option value="${k}" ${k === bookingFilter ? 'selected' : ''}>${v} (${s.bookings.filter((b) => b.status === k).length})</option>`).join('')}</select></label>
    <p class="muted" style="margin:0;font-size:13px;flex:2">Pembayaran Midtrans mengubah status ke "Lunas" otomatis. Pembayaran di luar Midtrans: ubah status ke "Lunas" setelah dana masuk. Pesanan yang lewat batas bayar otomatis jadi "Kedaluwarsa" dan kursinya dilepas.</p></div>
    <div class="rows">${list.map((b) => `<div class="bk">
    <div class="bk-top"><strong>${esc(b.id)} · ${esc(b.name)}${b.lang === 'en' ? ' · EN' : ''}</strong><select class="input" data-st="${esc(b.id)}" style="width:auto;padding:6px 10px">${Object.entries(S.STATUS).map(([k, v]) => `<option value="${k}" ${k === b.status ? 'selected' : ''}>${v}</option>`).join('')}</select></div>
    <div>${b.kind === 'open' ? `${esc(b.title)}, berangkat ${S.tanggal(b.date)}, ${b.qty} tiket` : `${b.quote?.custom ? `Custom trip ${esc(b.quote.country || '')}` : `Private trip: ${esc((b.destIds || []).map((x) => S.getDest(x)?.name || x).join(', '))}`}, ${b.pax} orang${b.quote?.days ? ', ' + b.quote.days + ' hari' : ''}${b.date ? ', mulai ' + S.tanggal(b.date) : ''}`}</div>
    ${b.quote?.itinerary ? `<details${b.status === 'permintaan' ? ' open' : ''}><summary>Rencana per hari</summary><ol class="ct-itin" style="margin-top:8px">${b.quote.itinerary.map((d, i) => `<li><strong>Hari ${i + 1} · ${esc(d.city)}${d.region ? ` <span class="muted">(${esc(d.region)})</span>` : ''}${d.travelDay ? ' · hari perjalanan' : ''}</strong>${d.leg ? `<small>Dari ${esc(d.leg.from)}${d.leg.mode ? ', ' + esc(d.leg.mode) : ''}, sekitar ${hrs(d.leg.hours)} jam</small><br>` : ''}${d.spots.length ? esc(d.spots.map((x) => `${x.name} (${hrs(x.hours)} jam)`).join(', ')) : '<span class="muted">Hari bebas</span>'}</li>`).join('')}</ol></details>` : ''}
    ${b.ownerNote && b.status === 'dibatalkan' ? `<div class="muted">Ditolak: ${esc(b.ownerNote)}</div>` : ''}
    <div class="muted">Tiket: ${b.ticketMode === 'self' ? 'beli sendiri' : 'dibelikan owner'} · ${b.kind === 'private' ? 'estimasi ' : ''}${S.rupiah(b.total)}${b.discount ? ` (promo ${esc(b.promoCode)} −${S.rupiah(b.discount)})` : ''} · <a href="${waLink(b.wa)}" target="_blank" rel="noopener">WA ${esc(b.wa)}</a>${b.email ? ' · ' + esc(b.email) : ''}</div>
    ${payInfo(b)}
    ${b.kind === 'private' && (b.status === 'permintaan' || b.status === 'menunggu_pembayaran') && !b.paidAt ? `<form class="pp" data-pp="${esc(b.id)}"><label class="field"><span>Harga final total (Rp)</span><input class="input" name="total" type="number" min="10000" step="1000" value="${b.total}" required></label><button class="btn btn-sun btn-sm">${b.status === 'permintaan' ? 'Setujui dan kirim tagihan' : 'Ubah tagihan'}</button>${b.status === 'permintaan' ? `<button type="button" class="btn btn-line btn-sm" data-rj="${esc(b.id)}">Tolak</button>` : ''}<small class="muted">${b.status === 'permintaan' ? 'Cek rute dan harga dengan customer dulu. Setelah disetujui, customer bisa membayar lewat Midtrans di halaman pesanannya.' : 'Batas bayar dihitung ulang dari sekarang.'}</small></form>` : ''}
    ${b.note ? `<div class="muted">Catatan: ${esc(b.note)}</div>` : ''}
    <details><summary>Data peserta (${b.participants.length} dari ${b.kind === 'open' ? b.qty : b.pax})</summary>${b.participants.length ? `<div style="overflow-x:auto"><table class="owner-table"><thead><tr><th>Nama</th><th>Paspor</th><th>Berlaku s/d</th><th>Lahir</th></tr></thead><tbody>${b.participants.map((x) => `<tr><td>${esc(x.name)}</td><td>${esc(x.passport)}</td><td>${S.tanggal(x.passportExpiry)}</td><td>${S.tanggal(x.birthDate)}</td></tr>`).join('')}</tbody></table></div>` : '<p class="muted">Customer belum mengisi.</p>'}</details>
    </div>`).join('') || '<div class="empty">Tidak ada pesanan dengan status ini.</div>'}</div>`;
  $('#bf', pane).onchange = (e) => { bookingFilter = e.target.value; listBookings(pane); };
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
  if (!s.waitlist.length) { pane.innerHTML = '<div class="empty">Belum ada yang masuk daftar tunggu. Tombolnya muncul di halaman paket kalau ada tanggal yang penuh.</div>'; return; }
  pane.innerHTML = head('Hubungi lewat WhatsApp kalau ada kursi kosong, lalu tandai sudah dihubungi.') + `<div class="rows">${s.waitlist.map((w) => `<div class="bk">
    <div class="bk-top"><strong>${esc(w.name)} · ${w.qty} orang${w.lang === 'en' ? ' · EN' : ''}</strong><select class="input" data-ws="${w.id}" style="width:auto;padding:6px 10px"><option value="baru" ${w.status === 'baru' ? 'selected' : ''}>Baru</option><option value="dihubungi" ${w.status === 'dihubungi' ? 'selected' : ''}>Sudah dihubungi</option></select></div>
    <div>${esc(w.title)}, berangkat ${S.tanggal(w.date)}</div>
    <div class="muted"><a href="${waLink(w.wa)}" target="_blank" rel="noopener">WA ${esc(w.wa)}</a> · daftar ${S.tanggal(w.createdAt)} · <button type="button" class="btn btn-line btn-sm" data-wd="${w.id}">Hapus</button></div></div>`).join('')}</div>`;
  $$('[data-ws]', pane).forEach((sel) => (sel.onchange = async () => { if (await send(() => S.setWaitStatus(sel.dataset.ws, sel.value))) { toast('Status diubah.'); redraw(); } }));
  $$('[data-wd]', pane).forEach((b) => (b.onclick = async () => { if (await ask('Hapus dari daftar tunggu?', 'Hapus')) { if (await send(() => S.deleteWait(b.dataset.wd))) redraw(); } }));
}

// ---------- activity log ----------
function listAudit(pane) {
  const rows = S.load().audit || [];
  pane.innerHTML = head('150 aktivitas terakhir: login (termasuk yang gagal) dan setiap perubahan yang dibuat dari panel ini. Waktu server.')
    + (rows.length ? `<div style="overflow-x:auto"><table class="owner-table"><thead><tr><th>Waktu</th><th>Siapa</th><th>IP</th><th>Aksi</th><th>Detail</th></tr></thead><tbody>${rows.map((r) => `<tr><td>${esc(r.at)}</td><td>${esc(r.actor)}</td><td>${esc(r.ip)}</td><td>${esc(r.action === 'owner_write' ? r.target : r.action + (r.target ? ' ' + r.target : ''))}</td><td style="white-space:normal">${esc(r.detail || '')}</td></tr>`).join('')}</tbody></table></div>` : '<div class="empty">Belum ada aktivitas tercatat.</div>');
}

// ---------- FAQ ----------
const FAQ_CATS = { open: 'Pesan open trip', private: 'Pesan custom trip', price: 'Harga dan tiket pesawat', payment: 'Pembayaran dan pembatalan', after: 'Setelah memesan' };
function listFaqs(pane, redraw) {
  const s = S.load();
  pane.innerHTML = head('Pertanyaan yang tampil di halaman FAQ dan di beranda (5 teratas). Urutan di sini = urutan tampil. Jawaban boleh beberapa baris, misalnya langkah 1., 2., 3.', '<button class="btn btn-sun" id="addfq">Tambah FAQ</button>')
    + `<div class="rows">${s.faqs.map((f, i) => `<div class="bk">
    <div class="bk-top"><strong>${esc(f.question)}</strong><span class="badge">${FAQ_CATS[f.category]}</span></div>
    <div class="muted" style="white-space:pre-line">${esc(f.answer.length > 160 ? f.answer.slice(0, 160) + '…' : f.answer)}</div>
    <div class="muted">${f.questionEn && f.answerEn ? 'Bahasa Inggris: ada' : 'Bahasa Inggris: kosong, halaman EN memakai teks Indonesia'}</div>
    <div class="acts" style="display:flex;gap:6px;flex-wrap:wrap"><button class="btn btn-line btn-sm" data-fu="${f.id}" ${i === 0 ? 'disabled' : ''} aria-label="Naikkan">↑</button><button class="btn btn-line btn-sm" data-fd="${f.id}" ${i === s.faqs.length - 1 ? 'disabled' : ''} aria-label="Turunkan">↓</button><button class="btn btn-line btn-sm" data-fe="${f.id}">Ubah</button><button class="btn btn-line btn-sm" data-fx="${f.id}">Hapus</button></div></div>`).join('') || '<div class="empty">Belum ada FAQ.</div>'}</div>`;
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
  pane.innerHTML = head('Kode promo dipotong dari total pesanan open trip.', '<button class="btn btn-sun" id="addpr">Tambah kode</button>') + `<div class="rows">${s.promos.map((p) => `<div class="bk">
    <div class="bk-top"><strong>${esc(p.code)} · potong ${desc(p)}</strong>${p.active ? '<span class="badge badge-sea">Aktif</span>' : '<span class="badge">Nonaktif</span>'}</div>
    <div class="muted">Dipakai ${p.used}${p.quota ? ` dari ${p.quota}` : ' kali, tanpa batas'} · ${p.validUntil ? 'berlaku sampai ' + S.tanggal(p.validUntil) : 'tanpa batas tanggal'}</div>
    <div class="acts" style="display:flex;gap:6px"><button class="btn btn-line btn-sm" data-pe="${esc(p.code)}">Ubah</button><button class="btn btn-line btn-sm" data-pd="${esc(p.code)}">Hapus</button></div></div>`).join('') || '<div class="empty">Belum ada kode promo.</div>'}</div>`;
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
    <div class="bk-top"><strong>${esc(r.name)} · ${'★'.repeat(r.rating)}</strong>${r.approved ? '<span class="badge badge-sea">Tampil</span>' : '<span class="badge">Menunggu persetujuan</span>'}</div>
    <div class="muted">${esc(S.getPkg(r.packageId)?.title || r.packageId)} · pesanan ${esc(r.bookingId)} · ${S.tanggal(r.createdAt)}</div>
    <div>${esc(r.body)}</div>
    <div style="display:flex;gap:6px;margin-top:6px"><button class="btn btn-line btn-sm" data-ra="${r.id}" data-v="${r.approved ? 0 : 1}">${r.approved ? 'Sembunyikan' : 'Setujui dan tampilkan'}</button><button class="btn btn-line btn-sm" data-rd="${r.id}">Hapus</button></div></div>`).join('')}</div>`;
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
    + (rows.length ? `<div style="overflow-x:auto"><table class="owner-table"><thead><tr><th>Tanggal</th><th>Paket</th><th>Arah</th><th>Penerbangan</th><th>Jadwal</th><th>Status</th><th>Dicek</th><th>Catatan</th></tr></thead><tbody>${rows.map(({ p, leg, f }) => `<tr>
      <td>${S.tanggal(f.date)}</td><td>${esc(p.title)}</td><td>${leg === 'go' ? 'Pergi' : 'Pulang'}</td><td>${esc(f.no)}</td><td>${esc(flightTime(f)) || '-'}</td>
      <td>${f.delay > 0 || f.status === 'cancelled' ? `<span class="badge" style="background:#f6e3df;color:var(--coral)">${esc(flightStatus(f))}</span>` : esc(flightStatus(f)) || '-'}</td>
      <td>${f.checkedAt ? `${S.tanggal(f.checkedAt)} ${f.checkedAt.slice(11, 16)}` : '-'}</td><td style="white-space:normal">${esc(f.note)}</td></tr>`).join('')}</tbody></table></div>`
      : '<div class="empty">Belum ada nomor penerbangan. Isi di form paket, bagian jadwal keberangkatan.</div>');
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
