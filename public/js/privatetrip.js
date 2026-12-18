// Private trip from an existing package: the same itinerary, only for one group, on a date the customer picks.
// Pure functions, no DOM. app/Libraries/PrivateTrip.php checks the very same rules again on the server, with the same
// error keys, and both are tested against tests/_support/fixtures/private-trip-cases.json. Keep both files in step.
//
// pkg:  { days, landPrice, ticketPrice, allowSelfTicket, private: { enabled, minPax, maxPax, price, strike, surcharge,
//         leadDays, groups, blackout: [{ from, to }] } }
// plan: { date: 'YYYY-MM-DD' | '', pax, ticketMode: 'owner' | 'self' }
// busy: date ranges already taken by approved private groups of this package: [{ from, to }]
// Errors are { key, args }: key is a text in app/Language/<lang>/Site.php.

export const MAX_PAX = 50;

export function addDays(iso, n) { const d = new Date(iso + 'T00:00:00Z'); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); }
export const validDate = (s) => typeof s === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(s) && !Number.isNaN(Date.parse(s + 'T00:00:00Z')) && new Date(s + 'T00:00:00Z').toISOString().slice(0, 10) === s;
export const earliestDate = (pkg, today) => addDays(today, Math.max(0, Number(pkg.private.leadDays) || 0));
export const endDate = (pkg, date) => addDays(date, Math.max(1, Number(pkg.days) || 1) - 1);
export const landUnit = (pkg) => (pkg.private.price > 0 ? Number(pkg.private.price) : Number(pkg.landPrice));
export const fromPrice = (pkg) => landUnit(pkg) + Number(pkg.ticketPrice);

// approved groups whose trip overlaps the days of a trip starting on date
export function taken(pkg, date, busy) {
  const end = endDate(pkg, date);
  return busy.filter((b) => b.from <= end && b.to >= date).length;
}

export function check(pkg, plan, today, busy = []) {
  const c = pkg.private;
  const errors = [];
  const err = (key, args = []) => errors.push({ key, args });
  if (!c.enabled) { err('pvOff'); return { errors, end: null }; }
  const pax = plan.pax;
  if (!(Number.isInteger(pax) || (typeof pax === 'string' && /^\d+$/.test(pax))) || Number(pax) < c.minPax || Number(pax) > c.maxPax) err('pvPaxRange', [c.minPax, c.maxPax]);
  if ((plan.ticketMode || 'owner') === 'self' && !pkg.allowSelfTicket) err('noSelfTicket');
  const date = String(plan.date || '');
  let end = null;
  if (date === '') err('pvDateNeed');
  else if (!validDate(date)) err('badDate');
  else if (date < earliestDate(pkg, today)) err('pvDateLead', [earliestDate(pkg, today)]);
  else {
    end = endDate(pkg, date);
    const b = c.blackout.find((x) => x.from <= end && x.to >= date);
    if (b) err('pvBlackout', [b.from, b.to]);
    if (c.groups > 0 && taken(pkg, date, busy) >= c.groups) err('pvFull');
  }
  return { errors, end };
}

// estimate for the group; the owner sends the final price when approving
export function quote(pkg, plan) {
  const pax = Math.max(0, Number(plan.pax) || 0);
  const mode = plan.ticketMode === 'self' ? 'self' : 'owner';
  const unit = landUnit(pkg);
  const ticket = Number(pkg.ticketPrice);
  const land = unit * pax;
  const tickets = mode === 'self' ? 0 : ticket * pax;
  const surcharge = Number(pkg.private.surcharge) || 0;
  return { private: true, pax, days: Number(pkg.days), landUnit: unit, land, ticket, tickets, surcharge, ticketMode: mode, total: land + tickets + surcharge };
}
