// Pages are rendered by CodeIgniter (app/Views/pages). This file adds the interactive parts on top:
// intro, finder and filters, booking widget, private-trip builder, toasts, modals, and the owner panel.
import * as S from './store.js';
import { posterSVG } from './posters.js';
import { runIntro } from './intro.js';

const $ = (sel, el = document) => el.querySelector(sel);
const $$ = (sel, el = document) => [...el.querySelectorAll(sel)];
const main = $('#main');
const page = document.body.dataset.page;
export const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const T = S.T;
const DIR_LONG = T('dirLong');

// links shared before the move to real URLs looked like /#/trip/x: send them to /trip/x
const legacyHash = () => { if (location.hash.startsWith('#/')) location.replace(location.hash.slice(2) || './'); };
legacyHash();
addEventListener('hashchange', legacyHash);

export function cover(item, label, wide = false) {
  const alt = esc(label || item.title || item.name);
  let src = item.image;
  if (!src && item.destIds) { const d = S.load().destinations.find((x) => item.destIds.includes(x.id) && x.image); src = d && d.image; }
  if (src) {
    const m = /^img\/trip\/([\w-]+)\.webp$/.exec(src);
    if (m) return `<img src="${wide ? `img/trip/${m[1]}-w.webp` : src}" srcset="img/trip/${m[1]}.webp 800w, img/trip/${m[1]}-w.webp 1600w" sizes="${wide ? '100vw' : '(max-width: 600px) 92vw, 420px'}" alt="${alt}" loading="${wide ? 'eager' : 'lazy'}" decoding="async">`;
    return `<img src="${esc(src)}" alt="${alt}" loading="lazy" decoding="async">`;
  }
  return posterSVG(item.art === 'photo' ? 'karst' : item.art, alt);
}
// the server leaves a placeholder when an item has no photo at all
const fillPosters = (el = document) => $$('svg[data-poster]', el).forEach((s) => { s.outerHTML = posterSVG(s.dataset.poster, s.dataset.alt); });

export function toast(msg) {
  const t = $('#toast'); t.textContent = msg; t.classList.add('is-on');
  clearTimeout(toast._t); toast._t = setTimeout(() => t.classList.remove('is-on'), 3200);
}
export function modal(html) {
  const m = $('#modal'); $('.modal-card', m).innerHTML = html; m.hidden = false;
  const close = () => { m.hidden = true; };
  $$('[data-close]', m).forEach((b) => (b.onclick = close));
  const first = $('.modal-card button, .modal-card a, .modal-card input', m); first && first.focus();
  return { el: m, close };
}
document.addEventListener('keydown', (e) => { if (e.key === 'Escape') $('#modal').hidden = true; });

export function ask(question, yes = 'Ya, lanjutkan') {
  return new Promise((res) => {
    const m = modal(`<h2 style="font-size:26px">${esc(question)}</h2><div style="display:flex;gap:10px;margin-top:16px;flex-wrap:wrap"><button class="btn btn-sun" id="ask-yes">${esc(yes)}</button><button class="btn btn-line" data-close>${esc(T('cancel'))}</button></div>`);
    let done = false;
    $('#ask-yes').onclick = () => { done = true; m.close(); res(true); };
    $$('[data-close]', m.el).forEach((b) => b.addEventListener('click', () => { if (!done) res(false); }));
  });
}
const waNumber = () => (S.load().settings.whatsapp || '').replace(/\D/g, '');
// the server already prints brand and WhatsApp links; this refreshes them after the owner changes settings
export function applyBrand() {
  const s = S.load().settings;
  const n = waNumber();
  $$('a[data-wa]').forEach((a) => { if (n) { a.setAttribute('href', `https://wa.me/${n}?text=${encodeURIComponent(S.lang() === 'en' ? 'Hi, I have a question about your group trips.' : 'Halo, saya mau tanya soal open trip.')}`); a.setAttribute('target', '_blank'); a.setAttribute('rel', 'noopener'); } else { a.setAttribute('href', '#'); a.removeAttribute('target'); } });
  $$('[data-brand]').forEach((el) => (el.textContent = s.brand || 'Jelajah Awan'));
}
document.addEventListener('click', (e) => {
  const wa = e.target.closest('[data-wa]');
  if (wa && !waNumber()) { e.preventDefault(); toast(T('waTodo')); }
  const fq = e.target.closest('[data-faq]');
  if (fq && $('#faq')) { e.preventDefault(); $('#faq').scrollIntoView({ behavior: 'smooth' }); }
});

// disables the submit button while the server works; shows the server's message if it fails
export async function submitting(form, fn) {
  const btn = form.querySelector('button:not([type="button"])');
  if (btn) btn.disabled = true;
  try { return await fn(); } catch (e) { toast(e.message); return null; } finally { if (btn && btn.isConnected) btn.disabled = false; }
}
function keepScroll(fn) { const y = scrollY; fn(); window.scrollTo(0, y); }
// runs an account-only request; when the session has ended, goes to the sign-in page and comes back here
async function orLogin(hash, fn) {
  try { return await fn(); } catch (e) { if (e.status === 401) { location.href = S.loginUrl(hash); return new Promise(() => {}); } throw e; }
}

// ---------- home ----------
function initHome() {
  const f = $('#finder');
  const dirBtns = $$('[data-dir]', f);
  dirBtns.forEach((b) => (b.onclick = () => { f.dir.value = b.dataset.dir; dirBtns.forEach((x) => x.setAttribute('aria-pressed', String(x === b))); }));
  $('#replay').onclick = () => { window.scrollTo(0, 0); playIntro(); };
  if ($('#intro')) playIntro();
  // destination cards stack while scrolling: a card being covered by the next one shrinks a little (--p 0..1)
  const stk = $$('.stk-card');
  if (stk.length > 1 && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
    let raf = 0, on = false;
    const tick = () => {
      raf = 0;
      for (let i = 0; i < stk.length - 1; i++) {
        const a = stk[i].getBoundingClientRect(), b = stk[i + 1].getBoundingClientRect();
        stk[i].style.setProperty('--p', Math.min(1, Math.max(0, (a.bottom - b.top) / a.height)).toFixed(3));
      }
    };
    const onScroll = () => { if (on && !raf) raf = requestAnimationFrame(tick); };
    new IntersectionObserver((es) => { on = es[0].isIntersecting; onScroll(); }).observe($('#stk'));
    addEventListener('scroll', onScroll, { passive: true });
  }
  // photos settle in as each card comes into view
  const seen = new IntersectionObserver((es) => es.forEach((e) => { if (e.isIntersecting) { e.target.classList.add('is-in'); seen.unobserve(e.target); } }), { threshold: 0.25 });
  stk.forEach((c) => seen.observe(c));
  // route map: its module loads only on the home page; the section stays hidden when no destination has a map position
  // (shown before drawing, so the map has a size when it centres itself)
  import('./routemap.js').then((m) => { $('#routes').hidden = false; $('#routes').hidden = !m.mountRouteMap($('#routemap')); }).catch(() => {});
}

function playIntro() {
  let root = $('#intro');
  if (root && ['is-gone', 'is-fallback', 'is-revealing'].some((c) => root.classList.contains(c))) { root.removeAttribute('id'); root.remove(); root = null; }
  if (!root) {
    root = document.createElement('div');
    root.id = 'intro'; root.className = 'intro'; root.setAttribute('aria-hidden', 'true');
    root.innerHTML = '<canvas></canvas><div class="intro-white"></div><div class="intro-black"></div><button class="intro-skip" type="button" tabindex="-1">Lewati intro</button>';
    document.body.prepend(root);
  }
  document.body.classList.remove('is-revealed');
  document.documentElement.classList.add('intro-on');
  const img = $('#hero-img');
  runIntro({ root, photo: img, onReveal: () => document.body.classList.add('is-revealed') });
}

// ---------- trip list ----------
function initTrips() {
  $('#flt').onchange = (e) => { const q = new URLSearchParams(new FormData(e.currentTarget)); location.href = S.P() + 'trip?' + q.toString(); };
}

// ---------- trip detail: booking widget ----------
// same markup as open_breakdown() in app/Helpers/trip_helper.php
function openBreakdown(q, date, promo, points = 0) {
  const discount = S.promoDiscount(promo, q.total);
  const payable = q.total - discount - points;
  return {
    payable,
    html: `
      <div><span>${T('landX', S.rupiah(q.landUnit), q.qty)}</span><span>${S.rupiah(q.land)}</span></div>
      <div><span>${q.ticketMode === 'self' ? T('ticketSelf') : T('ticketX', S.rupiah(q.ticket), q.qty)}</span><span>${S.rupiah(q.tickets)}</span></div>` + (discount ? `
      <div><span>${T('discount', esc(promo.code))}</span><span>− ${S.rupiah(discount)}</span></div>` : '') + (points ? `
      <div><span>${T('pointsOffLine')}</span><span>− ${S.rupiah(points)}</span></div>` : '') + `
      <div class="muted"><span>${T('date')}</span><span>${S.tanggal(date)}</span></div>
      <div class="total"><span>${T('total')}</span><span>${S.rupiah(payable)}</span></div>
      <div><span>${T('payFullLine')}</span><span>${S.rupiah(payable)}</span></div>`,
  };
}

function initTrip() {
  const p = S.getPkg(decodeURIComponent(location.pathname.split('/').filter(Boolean).pop() || ''));
  if (!p) return;
  const firstOpen = S.upcoming(p).find((d) => S.seatsLeft(d) > 0);
  const st = { dep: firstOpen?.id, qty: 1, mode: 'owner', promo: null };
  $('#mbgo').onclick = (e) => { e.preventDefault(); $('#book').scrollIntoView({ behavior: 'smooth' }); };

  const update = () => {
    const dep = p.departures.find((d) => d.id === st.dep);
    const max = dep ? S.seatsLeft(dep) : 1;
    st.qty = Math.max(1, Math.min(st.qty, max || 1));
    $('#qty').textContent = st.qty;
    if (!dep) { $('#bd').innerHTML = `<div>${T('noBookableDep')}</div>`; return; }
    const q = S.quoteOpen(p, dep, st.qty, st.mode);
    // points: at most `pct`% of what is left after the promo, and no more than the balance (the server decides again)
    const up = $('#usepts');
    const pts = up?.checked ? Math.max(0, Math.min(Number(up.dataset.balance), Math.floor(((q.total - S.promoDiscount(st.promo, q.total)) * Number(up.dataset.pct)) / 100))) : 0;
    const b = openBreakdown(q, dep.date, st.promo, pts);
    $('#bd').innerHTML = b.html;
    $('#mbt').textContent = S.rupiah(b.payable);
  };
  $$('[data-q]').forEach((b) => (b.onclick = () => { st.qty += Number(b.dataset.q); update(); }));
  $$('input[name="mode"]').forEach((r) => (r.onchange = () => { st.mode = r.value; update(); }));
  $$('#deps input').forEach((r) => (r.onchange = () => { st.dep = r.value; update(); }));
  if ($('#usepts')) $('#usepts').onchange = update;
  const fav = $('#fav');
  if (fav) fav.onclick = async () => {
    const on = fav.getAttribute('aria-pressed') !== 'true';
    try {
      await orLogin('', () => S.account('favorites/' + encodeURIComponent(fav.dataset.id), undefined, on ? 'PUT' : 'DELETE'));
      fav.setAttribute('aria-pressed', String(on)); $('span', fav).textContent = T(on ? 'favAdded' : 'favAdd');
    } catch (e) { toast(e.message); }
  };

  const applyPromo = async () => {
    const code = $('#promo').value.trim().toUpperCase();
    if (!code) { st.promo = null; update(); return; }
    const btn = $('#promo-apply'); btn.disabled = true;
    try { st.promo = await S.checkPromo(code); toast(T('promoOk', st.promo.code)); } catch (e) { st.promo = null; toast(e.message); } finally { btn.disabled = false; }
    update();
  };
  $('#promo-apply').onclick = applyPromo;
  $('#promo').onkeydown = (e) => { if (e.key === 'Enter') { e.preventDefault(); applyPromo(); } };

  $('#wait') && ($('#wait').onclick = () => waitModal(p));

  if ($('#bookf')) $('#bookf').onsubmit = async (e) => {
    e.preventDefault();
    const f = Object.fromEntries(new FormData(e.target));
    if (!f.name.trim() || f.wa.replace(/\D/g, '').length < 8) return toast(T('needNameWa'));
    const dep = p.departures.find((d) => d.id === st.dep);
    if (!dep || S.seatsLeft(dep) < st.qty) return toast(T('seatsShort'));
    const usePoints = !!$('#usepts')?.checked;
    const b = await submitting(e.target, () => orLogin('#book', () => S.addBooking({ kind: 'open', packageId: p.id, departureId: dep.id, qty: st.qty, ticketMode: st.mode, promoCode: st.promo?.code || '', usePoints, name: f.name.trim(), wa: f.wa.trim(), email: (f.email || '').trim() })));
    if (!b) return;
    try { sessionStorage.setItem('ja-pay', b.id); } catch (err) { /* abaikan */ }
    location.href = S.P() + 'pesanan/' + encodeURIComponent(b.id);
  };
}

// waiting list for full dates
function waitModal(p) {
  const full = S.upcoming(p).filter((d) => S.seatsLeft(d) === 0);
  const m = modal(`<h2>${esc(T('waitTitle'))}</h2><p class="muted">${esc(T('waitLead'))}</p>
    <form id="wf" novalidate>
      <label class="field"><span>${esc(T('date'))}</span><select class="input" name="dep">${full.map((d) => `<option value="${esc(d.id)}">${S.tanggal(d.date, 'full')}</option>`).join('')}</select></label>
      <label class="field"><span>${esc(T('waitQty'))}</span><input class="input" name="qty" type="number" min="1" max="60" value="1"></label>
      <label class="field"><span>${esc(T('name'))}</span><input class="input" name="name" autocomplete="name"></label>
      <label class="field"><span>${esc(T('wa'))}</span><input class="input" name="wa" type="tel" inputmode="tel" autocomplete="tel"></label>
      <div style="display:flex;gap:10px;flex-wrap:wrap"><button class="btn btn-sun">${esc(T('waitBtn'))}</button><button type="button" class="btn btn-line" data-close>${esc(T('cancel'))}</button></div>
    </form>`);
  const f = $('#wf', m.el);
  f.onsubmit = async (e) => {
    e.preventDefault();
    const fd = Object.fromEntries(new FormData(f));
    if (!fd.name.trim() || fd.wa.replace(/\D/g, '').length < 8) return toast(T('needNameWa'));
    const ok = await submitting(f, () => S.joinWaitlist({ packageId: p.id, departureId: fd.dep, qty: Number(fd.qty) || 1, name: fd.name.trim(), wa: fd.wa.trim() }));
    if (ok) { m.close(); toast(T('waitDone')); }
  };
}

function payModal(b) {
  const m = modal(`<h2>${esc(T('payTitle'))}</h2><p>${T('paySaved', `<strong>${esc(b.id)}</strong>`)}</p>
    <div class="pay-box"><strong>Midtrans</strong><p class="muted" style="margin:6px 0 10px">${esc(T(b.snap ? 'payBox' : 'payOff'))}</p><button class="btn btn-ink btn-block" id="paygo" ${b.snap ? '' : 'disabled'}>${esc(T('payWith', S.rupiah(b.total)))}</button></div>
    <button class="btn btn-line btn-block" data-close>${esc(T('close'))}</button>`);
  const go = $('#paygo');
  if (b.snap) go.onclick = () => { m.close(); startPay(b, $('#pay')); };
}

// Midtrans snap.js is loaded only when someone pays (keeps it off every other page)
function loadSnap(src, clientKey) {
  if (window.snap) return Promise.resolve();
  return new Promise((ok, fail) => {
    const s = document.createElement('script');
    s.src = src; s.dataset.clientKey = clientKey; s.onload = ok; s.onerror = () => fail(new Error(T('payUnavailable')));
    document.head.append(s);
  });
}

async function startPay(b, btn) {
  if (btn) btn.disabled = true;
  try {
    const { token } = await orLogin('', () => S.startPay(b.id));
    await loadSnap(b.snap, b.clientKey);
    const after = () => afterPay(b);
    window.snap.pay(token, { onSuccess: after, onPending: after, onClose: after, onError: () => toast(T('payFailed')) });
  } catch (e) { toast(e.message); } finally { if (btn) btn.disabled = false; }
}

// the webhook may not have arrived yet (or cannot reach a local server): ask the server to check with Midtrans
async function afterPay(b) {
  try {
    const { status } = await S.checkPay(b.id);
    if (status !== 'menunggu_pembayaran') { toast(T('payDone')); setTimeout(() => location.reload(), 900); }
    else toast(T('payPending'));
  } catch (e) { toast(e.message); }
}

// ---------- booking ----------
function initBooking() {
  const cb = $('#cancelb');
  if (cb) cb.onclick = async () => {
    if (!(await ask(T('cancelAsk', cb.dataset.id), T('cancelYes')))) return;
    cb.disabled = true;
    try { await orLogin('', () => S.cancelBooking(cb.dataset.id)); toast(T('cancelled')); setTimeout(() => location.reload(), 600); } catch (e) { toast(e.message); cb.disabled = false; }
  };
  const pay = $('#pay');
  if (!pay) return;
  const b = { id: pay.dataset.id, total: Number(pay.dataset.total), snap: pay.dataset.snap, clientKey: pay.dataset.clientKey };
  pay.onclick = () => (b.snap ? startPay(b, pay) : payModal(b));
  // back from a Midtrans redirect (e-wallet app, 3DS): ?order_id=...&transaction_status=...
  if (b.snap && new URLSearchParams(location.search).has('transaction_status')) {
    history.replaceState(null, '', location.pathname);
    afterPay(b);
  }
  let fresh = false;
  try { fresh = sessionStorage.getItem('ja-pay') === b.id; sessionStorage.removeItem('ja-pay'); } catch (e) { /* abaikan */ }
  if (fresh) setTimeout(() => payModal(b), 120);
}

// traveller details and review on the booking page
function initBookingForms() {
  const pf = $('#parts');
  if (pf && pf.dataset.saved) {
    const saved = JSON.parse(pf.dataset.saved);
    $$('.trv-pick', pf).forEach((sel) => (sel.onchange = () => {
      const t = saved[sel.value]; if (!t) return;
      const fs = sel.closest('fieldset');
      $('[name="name"]', fs).value = t.name; $('[name="passport"]', fs).value = t.passport;
      $('[name="passportExpiry"]', fs).value = t.passportExpiry; $('[name="birthDate"]', fs).value = t.birthDate;
      sel.value = '';
    }));
  }
  if (pf) pf.onsubmit = async (e) => {
    e.preventDefault();
    const list = $$('fieldset.part', pf).map((fs) => ({ ...Object.fromEntries(['name', 'passport', 'passportExpiry', 'birthDate'].map((k) => [k, $(`[name="${k}"]`, fs).value.trim()])), save: $('[name="save"]', fs).checked }));
    const r = await submitting(pf, () => orLogin('', () => S.saveParticipants(pf.dataset.code, list)));
    if (!r) return;
    toast(r.warn.length ? T('partWarn', r.warn.join(', ')) : T('partSaved'));
    $$('fieldset.part', pf).forEach((fs, i) => { const x = r.participants[i]; const inp = $('[name="passport"]', fs); inp.value = ''; if (x) inp.placeholder = x.passport; $('[name="save"]', fs).checked = false; });
  };
  const rv = $('#rv');
  if (rv) rv.onsubmit = async (e) => {
    e.preventDefault();
    const fd = Object.fromEntries(new FormData(rv));
    const ok = await submitting(rv, () => orLogin('', () => S.sendReview(rv.dataset.code, { name: fd.name.trim(), rating: Number(fd.rating), body: fd.body.trim() })));
    if (ok) rv.outerHTML = `<div class="block"><p style="margin:0">${esc(T('reviewThanks'))}</p></div>`;
  };
}

function initCheck() {
  if (!$('#ck')) return;
  const mine = S.myBookings();
  if (mine.length && !S.load().me) $('#ck').insertAdjacentHTML('afterend', `<p class="muted">${esc(T('myBookings'))} ${mine.slice(0, 5).map((id) => `<a href="${S.P()}pesanan/${esc(id)}">${esc(id)}</a>`).join(', ')}</p>`);
  $('#ck').onsubmit = (e) => { e.preventDefault(); location.href = S.P() + 'pesanan/' + encodeURIComponent(new FormData(e.target).get('code').trim().toUpperCase()); };
}

// ---------- customer account ----------
// shows a message next to the form's submit button (validation and server errors), keeping what was typed
function formError(form, msg) { const el = $('.form-error', form); el.textContent = msg || ''; el.hidden = !msg; if (msg) el.focus?.(); }
async function sendForm(form, fn) {
  const btn = form.querySelector('button:not([type="button"])');
  formError(form, ''); btn.disabled = true;
  try { return await fn(); } catch (e) { formError(form, e.message); return null; } finally { if (btn.isConnected) btn.disabled = false; }
}

function initAuth() {
  const f = $('#authf');
  if (!f) return;
  const mode = f.dataset.mode;
  f.onsubmit = async (e) => {
    e.preventDefault();
    const d = Object.fromEntries([...new FormData(f)].map(([k, v]) => [k, k === 'password' ? v : v.trim()]));
    if (mode === 'register' && (!d.name || d.wa.replace(/\D/g, '').length < 8)) return formError(f, T('needNameWa'));
    if ('password' in d && mode !== 'login' && d.password.length < 8) return formError(f, T('authPwShort'));
    if (mode === 'reset') d.token = f.dataset.token;
    if (mode === 'register') d.next = f.dataset.rel;
    // 403 on sign-in = right password but email not verified yet: offer to send the link again
    const r = await sendForm(f, async () => { try { return await S.account(mode, d); } catch (err) { if (mode === 'login') $('#resend').hidden = err.status !== 403; throw err; } });
    if (!r) return;
    if (mode === 'forgot' || mode === 'register') { f.outerHTML = `<div class="block"><p style="margin:0">${esc(r.message)}</p></div>`; return; }
    location.href = f.dataset.next;
  };
  const rs = $('#resend');
  if (rs) rs.onclick = async () => {
    const email = f.email.value.trim();
    rs.disabled = true;
    try { const r = await S.account('verify', { email, next: f.dataset.rel }); rs.hidden = true; formError(f, ''); f.insertAdjacentHTML('beforebegin', `<div class="block"><p style="margin:0">${esc(r.message)}</p></div>`); }
    catch (err) { formError(f, err.message); } finally { rs.disabled = false; }
  };
}

function initAccount() {
  const pf = $('#profile');
  if (pf) pf.onsubmit = async (e) => {
    e.preventDefault();
    const d = Object.fromEntries([...new FormData(pf)].map(([k, v]) => [k, v.trim()]));
    if (!d.name || d.wa.replace(/\D/g, '').length < 8) return formError(pf, T('needNameWa'));
    if (await sendForm(pf, () => orLogin('', () => S.account('profile', d, 'PUT')))) {
      toast(T('profileSaved'));
      // came here to add the WhatsApp number (new Google account): go on to where they were heading
      const next = new URLSearchParams(location.search).get('next');
      if (next && /^[A-Za-z0-9_.-][A-Za-z0-9\/_.?=&%#-]*$/.test(next)) setTimeout(() => { location.href = next; }, 600);
    }
  };
  const cf = $('#chpw');
  if (cf) cf.onsubmit = async (e) => {
    e.preventDefault();
    const d = Object.fromEntries(new FormData(cf));
    if (d.password.length < 8) return formError(cf, T('authPwShort'));
    if (await sendForm(cf, () => orLogin('', () => S.account('password', { current: d.current, password: d.password }, 'PUT')))) { cf.reset(); toast(T('pwChanged')); }
  };
  // profile photo
  const photo = $('#photo-in');
  if (photo) photo.onchange = async () => {
    const file = photo.files[0];
    if (!file) return;
    const fd = new FormData(); fd.append('photo', file);
    const err = $('#photo-err'); err.hidden = true;
    try { await orLogin('', () => S.account('photo', fd)); location.reload(); } catch (e) { err.textContent = e.message; err.hidden = false; photo.value = ''; }
  };
  const photoRm = $('#photo-rm');
  if (photoRm) photoRm.onclick = async () => { try { await orLogin('', () => S.account('photo', undefined, 'DELETE')); location.reload(); } catch (e) { toast(e.message); } };
  // favourites
  $$('[data-unfav]').forEach((b) => (b.onclick = async () => {
    try { await orLogin('', () => S.account('favorites/' + encodeURIComponent(b.dataset.unfav), undefined, 'DELETE')); b.closest('.ac-fav').remove(); if (!$('.ac-fav')) location.reload(); } catch (e) { toast(e.message); }
  }));
  // saved travellers: one form for adding and editing; the list reloads after every change
  const tf = $('#tvf');
  if (tf) {
    const reset = () => { tf.reset(); tf.dataset.id = ''; $('#tvf-h').textContent = T('travelerAdd'); $('#tvf-cancel').hidden = true; $('[name="passport"]', tf).placeholder = ''; formError(tf, ''); };
    $('#tvf-cancel').onclick = reset;
    $$('[data-tedit]').forEach((b) => (b.onclick = () => {
      const t = JSON.parse(b.closest('li').dataset.t);
      tf.dataset.id = t.id; $('#tvf-h').textContent = T('travelerEdit'); $('#tvf-cancel').hidden = false;
      tf.elements.name.value = t.name; tf.elements.passport.value = ''; tf.elements.passport.placeholder = t.passport;
      tf.elements.passportExpiry.value = t.passportExpiry; tf.elements.birthDate.value = t.birthDate;
      tf.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }));
    $$('[data-tdel]').forEach((b) => (b.onclick = async () => {
      const t = JSON.parse(b.closest('li').dataset.t);
      if (!(await ask(T('travelerDeleteAsk'), T('delete')))) return;
      try { await orLogin('', () => S.account('travelers/' + t.id, undefined, 'DELETE')); location.reload(); } catch (e) { toast(e.message); }
    }));
    tf.onsubmit = async (e) => {
      e.preventDefault();
      const d = Object.fromEntries([...new FormData(tf)].map(([k, v]) => [k, v.trim()]));
      if (!d.name) return formError(tf, T('needNameWa'));
      const id = tf.dataset.id;
      if (await sendForm(tf, () => orLogin('', () => S.account(id ? 'travelers/' + id : 'travelers', d, id ? 'PUT' : 'POST')))) { toast(T('travelerSaved')); setTimeout(() => location.reload(), 500); }
    };
  }
  $('#logout').onclick = async () => {
    try { await S.account('logout'); } catch (e) { /* already signed out */ }
    location.href = S.P() || './';
  };
}

// ---------- destinations: stage whose photo follows the chosen card, swipeable rail ----------
function initDests() {
  const box = $('#dx'), rail = $('#dx-rail'), copy = $('#dx-copy');
  if (!box || !rail || !copy) return;
  const imgs = $$('.dx-img', box);
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const narrow = () => matchMedia('(max-width: 760px)').matches;
  const cards = () => $$('.dx-card', rail).filter((c) => !c.hidden);
  let cur = $('.dx-card.is-on', rail), front = 0, token = 0;
  const preload = (c) => { if (c && !c.dxPre) { c.dxPre = new Image(); c.dxPre.src = c.dataset.bg; } };
  const near = () => { const list = cards(), i = list.indexOf(cur); preload(list[i + 1]); preload(list[i - 1]); };
  // centre a card in the rail by scrolling the rail only (scrollIntoView would also move the page)
  const centre = (c, smooth) => rail.scrollTo({ left: c.offsetLeft - (rail.clientWidth - c.offsetWidth) / 2, behavior: smooth && !reduce ? 'smooth' : 'auto' });

  const select = async (c, scroll = true) => {
    if (!c || c === cur) return;
    if (cur) { cur.classList.remove('is-on'); cur.removeAttribute('aria-current'); }
    c.classList.add('is-on'); c.setAttribute('aria-current', 'true'); cur = c;
    if (scroll) centre(c, true);
    $('#dx-country').textContent = c.dataset.country;
    $('#dx-name').textContent = c.dataset.name;
    $('#dx-desc').textContent = c.dataset.desc;
    $('#dx-meta').textContent = c.dataset.meta;
    $('#dx-go').href = c.href;
    $('#dx-priv').href = S.P() + 'private?dir=' + c.dataset.dir;
    copy.classList.remove('dx-swap'); void copy.offsetWidth; copy.classList.add('dx-swap');
    // load the new photo into the hidden layer first, then cross-fade (a fast swipe keeps only the last pick)
    const mine = ++token, back = imgs[1 - front];
    back.src = c.dataset.bg;
    try { await back.decode(); } catch (e) { /* show it anyway */ }
    if (mine !== token) return;
    back.classList.add('is-on'); imgs[front].classList.remove('is-on'); front = 1 - front;
    near();
  };
  const step = (n) => { const list = cards(); if (!list.length) return; const i = Math.max(0, list.indexOf(cur)); select(list[(i + n + list.length) % list.length]); };

  // a click picks the card; clicking the picked card again opens its trips
  rail.addEventListener('click', (e) => { const c = e.target.closest('.dx-card'); if (c && c !== cur) { e.preventDefault(); select(c); } });
  $$('[data-step]', box).forEach((b) => (b.onclick = () => step(Number(b.dataset.step))));
  box.addEventListener('keydown', (e) => { if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') { e.preventDefault(); step(e.key === 'ArrowRight' ? 1 : -1); } });

  // phone: swiping the rail picks the card that stops in the middle
  let t = 0;
  const settle = () => {
    if (!narrow()) return;
    const mid = rail.getBoundingClientRect().left + rail.clientWidth / 2;
    let best = null, d = Infinity;
    for (const c of cards()) { const r = c.getBoundingClientRect(), k = Math.abs(r.left + r.width / 2 - mid); if (k < d) { d = k; best = c; } }
    select(best, false);
  };
  if ('onscrollend' in window) rail.addEventListener('scrollend', settle);
  else rail.addEventListener('scroll', () => { clearTimeout(t); t = setTimeout(settle, 140); }, { passive: true });

  // swiping the big photo also moves to the next/previous destination
  let sx = null, sy = 0;
  box.addEventListener('pointerdown', (e) => { if (e.pointerType !== 'mouse' && !e.target.closest('.dx-rail, a, button')) { sx = e.clientX; sy = e.clientY; } });
  box.addEventListener('pointerup', (e) => { if (sx === null) return; const dx = e.clientX - sx, dy = e.clientY - sy; sx = null; if (Math.abs(dx) > 60 && Math.abs(dx) > Math.abs(dy) * 1.5) step(dx < 0 ? 1 : -1); });
  box.addEventListener('pointercancel', () => { sx = null; });

  // direction: only that direction's cards, first one picked
  $$('[data-dxdir]', box).forEach((b) => (b.onclick = () => {
    const dir = b.dataset.dxdir;
    $$('[data-dxdir]', box).forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
    $$('.dx-card', rail).forEach((c) => { c.hidden = c.dataset.dir !== dir; });
    rail.scrollLeft = 0;
    try { history.replaceState(null, '', location.pathname + (dir === 'in' ? '?dir=in' : '')); } catch (e) { /* ignore */ }
    select(cards()[0], false);
  }));
  if (cur) centre(cur, false);
  near();
}

// ---------- private trip builder (first view comes from the server, redraws happen here) ----------
function initPrivate() {
  const s = S.load();
  const minPax = Math.max(1, Number(s.settings.privateMinPax) || 1);
  const perDay = Number(s.settings.privateDestPerDay) || 0; // 0 = no limit (same rule as Trips::createPrivate)
  const me = s.me;
  const st = { dir: new URLSearchParams(location.search).get('dir') === 'in' ? 'in' : 'out', ids: [], pax: Math.max(minPax, 2), days: 3, mode: 'owner', date: '', q: '', countries: [], maxPrice: null, minRating: 0, sort: 'default' };
  // destinations of the chosen direction that pass the search box and the filters (same rules as the markup in pages/private.php)
  const visible = () => {
    const q = st.q.trim().toLowerCase();
    return s.destinations.filter((d) => d.direction === st.dir
      && (!q || `${d.name} ${d.country} ${d.airport || ''}`.toLowerCase().includes(q))
      && (!st.countries.length || st.countries.includes(d.country))
      && (st.maxPrice === null || d.privatePrice <= st.maxPrice)
      && (!st.minRating || (d.rating ?? 0) >= st.minRating))
      .sort(st.sort === 'rating' ? (a, b) => (b.rating ?? 0) - (a.rating ?? 0) || b.ratingN - a.ratingN
        : st.sort === 'low' ? (a, b) => a.privatePrice - b.privatePrice : st.sort === 'high' ? (a, b) => b.privatePrice - a.privatePrice : () => 0);
  };
  const num = (n, dec) => n.toFixed(dec).replace('.', S.lang() === 'en' ? '.' : ',');
  // same markup as private_cards() in app/Helpers/trip_helper.php
  const cards = (list, full) => !list.length ? `<div class="empty"><p>${T('privNoMatch')}</p></div>` : list.map((d) => {
    const on = st.ids.includes(d.id);
    return `<article class="pd${on ? ' is-on' : ''}"><div class="pd-img">${cover(d, d.name)}</div><div class="pd-body"><span class="pd-loc">${esc(d.country)}${d.airport ? ' · ' + esc(d.airport) : ''}</span><h3>${esc(d.name)}</h3>${d.rating !== null ? `<span class="pd-rate">★ ${num(d.rating, 1)} <small>(${d.ratingN})</small></span>` : ''}${d.desc ? `<p class="muted">${esc(d.desc.length > 110 ? d.desc.slice(0, 109) + '…' : d.desc)}</p>` : ''}</div><div class="pd-side"><small>${T('privFrom')}</small>${d.privateStrike > d.privatePrice ? `<s class="pd-strike">${S.rupiah(d.privateStrike)}</s>` : ''}<strong>${S.rupiah(d.privatePrice)}</strong><small>${T('privPerPerson')}</small><button type="button" class="btn ${on ? 'btn-ink' : 'btn-line'} btn-sm pd-pick" data-id="${esc(d.id)}" aria-pressed="${on}"${full && !on ? ' disabled' : ''}>${T(on ? 'privSelected' : 'privSelect')}</button></div></article>`;
  }).join('');
  const render = () => {
    const q = S.quotePrivate(st.ids, st.pax, st.mode, st.days);
    const limit = perDay * st.days;
    const full = perDay > 0 && st.ids.length >= limit;
    const over = perDay > 0 && st.ids.length > limit; // the customer lowered the days after picking
    const inDir = s.destinations.filter((d) => d.direction === st.dir);
    const countries = [...new Set(inDir.map((d) => d.country))].sort((x, y) => x.localeCompare(y));
    const prices = inDir.map((d) => d.privatePrice);
    const minP = prices.length ? Math.min(...prices) : 0;
    const maxP = prices.length ? Math.max(...prices) : 0;
    const list = visible();
    main.innerHTML = `<div class="wrap">
    <section class="ph"><img src="${esc(s.settings.privateHero || 'img/private-hero.webp')}" alt="" fetchpriority="high"><div><h1>${T('privH1')}</h1><p>${T('privLead')}</p>
      <label class="ph-search"><span>${T('privSearchLabel')}</span><input id="pq" type="search" placeholder="${esc(T('privSearchPh'))}" autocomplete="off" value="${esc(st.q)}"></label></div></section>
    <div class="pv">
      <aside class="pf block">
        <h3>${T('fDir')}</h3><div class="seg" role="group"><button type="button" data-dir="out" aria-pressed="${st.dir === 'out'}">${DIR_LONG.out}</button><button type="button" data-dir="in" aria-pressed="${st.dir === 'in'}">${DIR_LONG.in}</button></div>${countries.length ? `
        <h3>${T('privFilterCountry')}</h3><div class="pf-list">${countries.map((c) => `<label class="check-row"><input type="checkbox" data-country="${esc(c)}"${st.countries.includes(c) ? ' checked' : ''}><span>${esc(c)}</span></label>`).join('')}</div>` : ''}${maxP > minP ? `
        <h3>${T('privFilterPrice')}</h3><input type="range" id="pmax" min="${minP}" max="${maxP}" step="50000" value="${st.maxPrice ?? maxP}" aria-label="${esc(T('privFilterPrice'))}"><output id="pmaxv">${S.rupiah(st.maxPrice ?? maxP)}</output>` : ''}
        <h3>${T('privFilterRating')}</h3><div class="pf-list">${[0, 4, 4.5].map((r) => `<label class="check-row"><input type="radio" name="prating" value="${r}"${st.minRating === r ? ' checked' : ''}><span>${r === 0 ? T('privRatingAll') : '★ ' + num(r, r === 4 ? 0 : 1) + '+'}</span></label>`).join('')}</div>
      </aside>
      <div class="pl">
        <div class="pl-head"><p class="muted pl-count" id="pcount">${T('privCount', list.length)}</p>
          <label class="pl-sort"><span>${T('privSort')}</span><select class="input" id="psort">${[['default', 'privSortDefault'], ['rating', 'privSortRating'], ['low', 'privSortLow'], ['high', 'privSortHigh']].map(([k, key]) => `<option value="${k}"${st.sort === k ? ' selected' : ''}>${T(key)}</option>`).join('')}</select></label></div>
        <div class="pd-list" id="plist">${cards(list, full)}</div>
      </div>
      <aside class="book">
        <h2>${T('summary')}</h2>
        <p class="muted" style="font-size:14px">${T('privDestHint')}${perDay ? ' ' + T('privDestMax', limit, st.days, perDay) : ''}</p>${over ? `
        <p class="form-error">${T('privDestOver', st.ids.length - limit)}</p>` : ''}
        <div class="field"><span>${T('daysLabel')}</span><div class="stepper"><button type="button" data-d="-1" aria-label="${esc(T('minus'))}">−</button><output>${T('daysN', st.days)}</output><button type="button" data-d="1" aria-label="${esc(T('plus'))}">+</button></div></div>
        <div class="field"><span>${T('paxLabel', minPax)}</span><div class="stepper"><button type="button" data-q="-1" aria-label="${esc(T('minus'))}">−</button><output>${st.pax}</output><button type="button" data-q="1" aria-label="${esc(T('plus'))}">+</button></div></div>
        <label class="field"><span>${T('startDate')}</span><input class="input" type="date" id="pdate" value="${st.date}"></label>
        <div class="field"><span>${T('ticketLabel')}</span><div class="radio-cards">
          <label class="radio-card"><input type="radio" name="pmode" value="owner" ${st.mode === 'owner' ? 'checked' : ''}><div><strong>${T('byUs')}</strong><small>${T('estTicketHint')}</small></div></label>
          <label class="radio-card"><input type="radio" name="pmode" value="self" ${st.mode === 'self' ? 'checked' : ''}><div><strong>${T('self')}</strong></div></label></div></div>
        <div class="breakdown">
          <div><span>${T('destLabel')}</span><span>${st.ids.length ? esc(st.ids.map((x) => S.getDest(x)?.name).join(', ')) : '-'}</span></div>
          <div><span>${T('lengthLabel')}</span><span>${T('daysN', q.days)}</span></div>
          <div><span>${T('landX', S.rupiah(q.landUnit), q.pax)}</span><span>${S.rupiah(q.land)}</span></div>
          <div><span>${st.mode === 'self' ? T('ticketSelf') : T('estTicketX', S.rupiah(q.ticketUnit), q.pax)}</span><span>${S.rupiah(q.tickets)}</span></div>
          <div class="total"><span>${T('estTotal')}</span><span>${S.rupiah(q.total)}</span></div>
        </div>
${me ? `
        <form id="pf" novalidate>
          <label class="field"><span>${T('name')}</span><input class="input" name="name" autocomplete="name" value="${esc(st.name ?? me.name)}"></label>
          <label class="field"><span>${T('wa')}</span><input class="input" name="wa" type="tel" inputmode="tel" autocomplete="tel" value="${esc(st.wa ?? me.wa)}"></label>
          <label class="field"><span>${T('note')}</span><textarea class="input" name="note" placeholder="${esc(T('notePh'))}">${esc(st.note ?? '')}</textarea></label>
          <button class="btn btn-sun btn-block" ${st.ids.length && !over ? '' : 'disabled'}>${T('sendRequest')}</button>
        </form>` : `
        <a class="btn btn-sun btn-block" href="${esc(S.loginUrl())}" id="pf-login">${T('loginToRequest')}</a>
        <p class="note" style="margin-top:10px">${T('noAccount')} <a href="${esc(S.loginUrl('', 'daftar'))}">${T('toRegister')}</a></p>`}
      </aside>
    </div></div>`;
    bind();
  };
  const bind = () => {
    $$('[data-dir]').forEach((b) => (b.onclick = () => { if (st.dir !== b.dataset.dir) { st.dir = b.dataset.dir; st.ids = []; st.countries = []; st.maxPrice = null; st.minRating = 0; render(); } }));
    $$('.pd-pick').forEach((c) => (c.onclick = () => { const id = c.dataset.id; st.ids = st.ids.includes(id) ? st.ids.filter((x) => x !== id) : [...st.ids, id]; keepScroll(render); }));
    // search and filters only redraw the list, so typing and dragging the slider keep their focus
    const redrawList = () => {
      const l = visible();
      $('#plist').innerHTML = cards(l, perDay > 0 && st.ids.length >= perDay * st.days);
      $('#pcount').textContent = T('privCount', l.length);
      $$('.pd-pick').forEach((c) => (c.onclick = () => { const id = c.dataset.id; st.ids = st.ids.includes(id) ? st.ids.filter((x) => x !== id) : [...st.ids, id]; keepScroll(render); }));
    };
    $('#pq').oninput = (e) => { st.q = e.target.value; redrawList(); };
    $('#psort').onchange = (e) => { st.sort = e.target.value; redrawList(); };
    $$('input[name="prating"]').forEach((r) => (r.onchange = () => { st.minRating = Number(r.value); redrawList(); }));
    $$('[data-country]').forEach((c) => (c.onchange = () => { st.countries = $$('[data-country]').filter((x) => x.checked).map((x) => x.dataset.country); redrawList(); }));
    if ($('#pmax')) $('#pmax').oninput = (e) => { const v = Number(e.target.value); st.maxPrice = v >= Number(e.target.max) ? null : v; $('#pmaxv').textContent = S.rupiah(v); redrawList(); };
    $$('[data-q]').forEach((b) => (b.onclick = () => { st.pax = Math.max(minPax, Math.min(60, st.pax + Number(b.dataset.q))); keepScroll(render); }));
    $$('[data-d]').forEach((b) => (b.onclick = () => { st.days = Math.max(1, Math.min(30, st.days + Number(b.dataset.d))); keepScroll(render); }));
    $$('input[name="pmode"]').forEach((r) => (r.onchange = () => { st.mode = r.value; keepScroll(render); }));
    $('#pdate').onchange = (e) => { st.date = e.target.value; };
    // keep what the customer typed when the builder redraws
    $$('#pf [name]').forEach((inp) => (inp.oninput = () => { st[inp.name] = inp.value; }));
    if ($('#pf')) $('#pf').onsubmit = async (e) => {
      e.preventDefault();
      const f = Object.fromEntries(new FormData(e.target));
      if (!st.ids.length) return toast(T('pickDest'));
      if (!f.name.trim() || f.wa.replace(/\D/g, '').length < 8) return toast(T('needNameWa'));
      const b = await submitting(e.target, () => orLogin('', () => S.addBooking({ kind: 'private', destIds: st.ids, direction: st.dir, pax: st.pax, days: st.days, date: st.date, ticketMode: st.mode, name: f.name.trim(), wa: f.wa.trim(), note: f.note || '' })));
      if (!b) return;
      location.href = S.P() + 'pesanan/' + encodeURIComponent(b.id);
    };
  };
  bind();
}

// ---------- start ----------
fillPosters();
// the intro only plays when the visit starts on the home page, once per visit
if (page !== 'home') { try { sessionStorage.setItem('ja-intro', '1'); } catch (e) { /* abaikan */ } }
else if ($('#intro')) { try { sessionStorage.setItem('ja-intro', '1'); } catch (e) { /* abaikan */ } }
// payment link opened with the wrong account: sign out, then sign in again on the way to the booking
function initWrongAcc() {
  const b = $('#switchacc');
  b.onclick = async () => {
    b.disabled = true;
    try { await S.account('logout'); } catch (e) { /* already signed out */ }
    location.href = S.P() + 'masuk?next=' + encodeURIComponent(b.dataset.next);
  };
}

({ home: initHome, wrongacc: initWrongAcc, dests: initDests, trips: initTrips, trip: initTrip, booking: () => { initBooking(); initBookingForms(); }, check: initCheck, private: initPrivate, auth: initAuth, account: initAccount })[page]?.();
if (page === 'owner') import('./owner.js').then((m) => m.renderOwner(main));

// top bar + gentle parallax on the island photo (transform only)
let ticking = false;
function onScroll() {
  if (ticking) return; ticking = true;
  requestAnimationFrame(() => {
    ticking = false;
    const y = scrollY;
    $('#topbar').classList.toggle('is-solid', y > 40);
    const ph = $('.hero-photo');
    if (ph && y < innerHeight * 1.2) ph.style.transform = `translate3d(0, ${(y * 0.22).toFixed(1)}px, 0)`;
  });
}
addEventListener('scroll', onScroll, { passive: true });
onScroll();
