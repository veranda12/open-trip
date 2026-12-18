// Data layer. The server (CodeIgniter + MySQL) owns the data; this file keeps a copy in memory so the
// views can read it synchronously. Public data comes embedded in the page (#trip-data); the owner panel
// loads the full data after login. Prices are recomputed on the server when a booking is made.

const MINE = 'jelajah-awan.pesanan';
const uid = (p) => p + '-' + Math.random().toString(36).slice(2, 8);

let state = null;
// texts and month names of the page language (#i18n, from app/Language/<lang>/Site.php)
let i18n = null;
export function T(key, ...args) {
  if (!i18n) { const el = document.getElementById('i18n'); i18n = el ? JSON.parse(el.textContent) : {}; }
  const v = i18n[key] ?? key;
  return typeof v === 'string' ? v.replace(/\{(\d)\}/g, (m, i) => String(args[i] ?? '')) : v;
}
export const lang = () => (document.documentElement.lang === 'en' ? 'en' : 'id');
// link prefix of the page language: 'en/' on English pages
export const P = () => (lang() === 'en' ? 'en/' : '');
export function load() {
  if (!state) state = JSON.parse(document.getElementById('trip-data').textContent);
  return state;
}

async function api(method, url, body) {
  const opt = { method, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch', Accept: 'application/json', 'X-Lang': lang() } };
  if (body instanceof FormData) opt.body = body;
  else if (body !== undefined) { opt.headers['Content-Type'] = 'application/json'; opt.body = JSON.stringify(body); }
  let res;
  try { res = await fetch(url, opt); } catch (e) { throw new Error(T('connErr')); }
  const data = await res.json().catch(() => ({}));
  if (!res.ok) { const err = new Error(data.message || T('serverError')); err.status = res.status; err.need2fa = !!data.need2fa; throw err; }
  return data;
}
// Owner calls answer with the full fresh data, which replaces the copy in memory.
const ownerCall = async (method, url, body) => (state = await api(method, url, body));

export const ownerData = () => ownerCall('GET', 'api/owner/data');
export const login = (email, password, code = '') => api('POST', 'api/owner/login', { email, password, code });
export const logout = () => api('POST', 'api/owner/logout').then(() => { state = null; });
export function savePackage(p) {
  // send the seat count the form started from, so the server only applies the owner's change to it
  const was = new Map((getPkg(p.id)?.departures || []).map((d) => [d.id, d.booked]));
  return ownerCall('PUT', 'api/owner/packages/' + encodeURIComponent(p.id), { ...p, departures: p.departures.map((d) => ({ ...d, bookedWas: was.get(d.id) ?? null })) });
}
export const deletePackage = (id) => ownerCall('DELETE', 'api/owner/packages/' + encodeURIComponent(id));
export const saveDest = (d) => ownerCall('PUT', 'api/owner/destinations/' + encodeURIComponent(d.id), d);
export const deleteDest = (id) => ownerCall('DELETE', 'api/owner/destinations/' + encodeURIComponent(id));
export const setBookingStatus = (id, status) => ownerCall('PUT', 'api/owner/bookings/' + encodeURIComponent(id) + '/status', { status });
export const setPrivatePrice = (id, total) => ownerCall('PUT', 'api/owner/bookings/' + encodeURIComponent(id) + '/price', { total });
export const rejectBooking = (id, reason) => ownerCall('PUT', 'api/owner/bookings/' + encodeURIComponent(id) + '/reject', { reason });
export const saveCustom = (c) => ownerCall('PUT', 'api/owner/custom/' + encodeURIComponent(c.id), c);
export const deleteCustom = (id) => ownerCall('DELETE', 'api/owner/custom/' + encodeURIComponent(id));
export const customDemo = () => ownerCall('POST', 'api/owner/custom-demo');
// free world list (GeoNames + OurAirports) for the custom trip masters; read only, does not replace the panel data
export const geoCountries = (q = '') => api('GET', 'api/owner/geo' + (q ? '?q=' + encodeURIComponent(q) : ''));
export const geoRegions = (iso) => api('GET', 'api/owner/geo/' + encodeURIComponent(iso) + '/regions');
export const geoCities = (iso, { q = '', region = '', limit = 50, offset = 0 } = {}) =>
  api('GET', 'api/owner/geo/' + encodeURIComponent(iso) + '/cities?' + new URLSearchParams({ q, region, limit, offset }));
export const saveSettings = (st) => ownerCall('PUT', 'api/owner/settings', st);
export const reset = () => ownerCall('POST', 'api/owner/reset');
export async function uploadImage(blob) {
  const fd = new FormData(); fd.append('image', blob, 'foto.jpg');
  return (await api('POST', 'api/owner/upload', fd)).path;
}
export const notifyTest = () => api('POST', 'api/owner/notify-test');
export const saveFaq = (f) => ownerCall('PUT', 'api/owner/faqs/' + (f.id || 0), f);
export const deleteFaq = (id) => ownerCall('DELETE', 'api/owner/faqs/' + id);
export const moveFaq = (id, dir) => ownerCall('PUT', 'api/owner/faqs/' + id + '/move', { dir });
export const savePromo = (p) => ownerCall('PUT', 'api/owner/promos/' + encodeURIComponent(p.code), p);
export const deletePromo = (code) => ownerCall('DELETE', 'api/owner/promos/' + encodeURIComponent(code));
export const setWaitStatus = (id, status) => ownerCall('PUT', 'api/owner/waitlist/' + id, { status });
export const deleteWait = (id) => ownerCall('DELETE', 'api/owner/waitlist/' + id);
export const setReviewApproved = (id, approved) => ownerCall('PUT', 'api/owner/reviews/' + id, { approved });
export const deleteReview = (id) => ownerCall('DELETE', 'api/owner/reviews/' + id);
export const newId = uid;

// customer calls
export const checkPromo = (code) => api('GET', 'api/promo/' + encodeURIComponent(code));
export const privateAvail = (pkgId) => api('GET', 'api/private/' + encodeURIComponent(pkgId));
export const saveParticipants = (code, participants) => api('POST', 'api/bookings/' + encodeURIComponent(code) + '/participants', { participants });
export const startPay = (code) => api('POST', 'api/bookings/' + encodeURIComponent(code) + '/pay', {});
export const checkPay = (code) => api('POST', 'api/bookings/' + encodeURIComponent(code) + '/pay/check', {});
export const cancelBooking = (code) => api('POST', 'api/bookings/' + encodeURIComponent(code) + '/cancel', {});
export const sendReview = (code, r) => api('POST', 'api/bookings/' + encodeURIComponent(code) + '/review', r);
export const joinWaitlist = (w) => api('POST', 'api/waitlist', w);
// customer account: register, login, forgot, reset (POST); profile, password (PUT); logout (POST)
export const account = (path, body, method = 'POST') => api(method, 'api/account/' + path, body);
// path of the current page below the site root, as the server's uri_string() gives it
export const here = () => location.pathname.slice(new URL(document.baseURI).pathname.length);
export const loginUrl = (hash = '', page = 'masuk') => P() + page + '?next=' + encodeURIComponent(here() + hash);

export const getDest = (id) => load().destinations.find((x) => x.id === id);
export const getPkg = (id) => load().packages.find((x) => x.id === id);

export function depTicket(pkg, dep) { return dep && dep.ticketPrice != null && dep.ticketPrice !== '' ? Number(dep.ticketPrice) : Number(pkg.ticketPrice); }
export function seatsLeft(dep) { return Math.max(0, Number(dep.seats) - Number(dep.booked || 0)); }
export function today() { const n = new Date(); return new Date(n.getTime() - n.getTimezoneOffset() * 60000).toISOString().slice(0, 10); }
export function upcoming(pkg) {
  const t = today();
  return pkg.departures.filter((x) => x.date >= t).sort((a, b) => a.date.localeCompare(b.date));
}
export function fromPrice(pkg) {
  const deps = upcoming(pkg);
  const t = deps.length ? Math.min(...deps.map((x) => depTicket(pkg, x))) : Number(pkg.ticketPrice);
  return Number(pkg.landPrice) + t;
}

// open trip: the customer only changes the number of flight tickets (one per traveller)
// and whether we buy the tickets (default) or they buy their own.
export function quoteOpen(pkg, dep, qty, ticketMode) {
  const ticket = depTicket(pkg, dep);
  const land = Number(pkg.landPrice) * qty;
  const tickets = ticketMode === 'self' ? 0 : ticket * qty;
  return { qty, ticket, landUnit: Number(pkg.landPrice), land, tickets, total: land + tickets, ticketMode };
}

// private trip: people count + destinations picked from the owner's list
// same rule as Trips::promoDiscount on the server
export function promoDiscount(promo, subtotal) {
  if (!promo) return 0;
  const d = promo.kind === 'percent' ? Math.round(subtotal * Math.min(100, promo.value) / 100) : Number(promo.value);
  return Math.max(0, Math.min(subtotal, d));
}

export async function addBooking(b) {
  const booking = await api('POST', 'api/bookings', b);
  if (booking.kind === 'open') {
    const dep = getPkg(booking.packageId)?.departures.find((x) => x.id === booking.departureId);
    if (dep) dep.booked = booking.booked;
  }
  try { localStorage.setItem(MINE, JSON.stringify([booking.id, ...myBookings().filter((x) => x !== booking.id)].slice(0, 20))); } catch (e) { /* abaikan */ }
  return booking;
}
// codes of bookings made in this browser, newest first
export function myBookings() { try { return JSON.parse(localStorage.getItem(MINE)) || []; } catch (e) { return []; } }

export const rupiah = (n) => 'Rp ' + Math.round(Number(n) || 0).toLocaleString('id-ID');
// same output as tanggal() in app/Helpers/trip_helper.php; fmt: short | full | month
export function tanggal(iso, fmt = 'short') {
  const n = T('dates');
  const d = new Date(String(iso).slice(0, 10) + 'T00:00:00');
  if (!n || typeof n !== 'object') return d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
  if (fmt === 'month') return n.long[d.getMonth()] + ' ' + d.getFullYear();
  if (fmt === 'full') return n.wd[d.getDay()] + ', ' + d.getDate() + ' ' + n.long[d.getMonth()] + ' ' + d.getFullYear();
  return d.getDate() + ' ' + n.short[d.getMonth()] + ' ' + d.getFullYear();
}
export function addDays(iso, n) { const d = new Date(iso + 'T00:00:00Z'); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); }
// owner panel labels (owner panel is Indonesian only)
export const STATUS = { menunggu_pembayaran: 'Menunggu pembayaran', lunas: 'Lunas', dibatalkan: 'Dibatalkan', kedaluwarsa: 'Kedaluwarsa', permintaan: 'Menunggu persetujuan' };
