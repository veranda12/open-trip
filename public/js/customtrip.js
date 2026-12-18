// Custom trip rules. Pure functions, no DOM: the builder in app.js uses them to block wrong choices as the customer
// goes, and app/Libraries/CustomTrip.php checks the very same rules again on the server (numbers from the browser
// are never trusted). Keep both files in step.
//
// country: { id, name, ticketPrice, minDays, maxDays, minPax, leadDays, maxHoursDay, maxSpotsDay, longLegHours,
//            longLegMode ('travel' | 'block'), travelDaySpots, twoRegionDays (0 = always one region),
//            regions: [{ id, name }], cities: [{ id, regionId, name, intlAirport, airport, dayPrice }],
//            spots: [{ id, cityId, name, hours, price }], legs: [{ a, b, hours, price, mode }] }
// plan:    { days: [{ cityId, spotIds: [] }], pax, date: 'YYYY-MM-DD' | '' }
// Errors are { day: index | null, key, args }: key is a text in app/Language/<lang>/Site.php.

export const MAX_PAX = 60;
const EPS = 1e-6;
const r1 = (n) => Math.round(n * 10) / 10;

export function index(c) {
  return {
    region: new Map(c.regions.map((x) => [x.id, x])),
    city: new Map(c.cities.map((x) => [x.id, x])),
    spot: new Map(c.spots.map((x) => [x.id, x])),
  };
}

// travel between two cities as the owner set it (either direction), or null
export function leg(c, a, b) {
  return c.legs.find((l) => (l.a === a && l.b === b) || (l.a === b && l.b === a)) || null;
}

// how many regions this trip may use
export function regionsAllowed(c, days) {
  return c.twoRegionDays > 0 && days >= c.twoRegionDays ? 2 : 1;
}

function addDays(iso, n) { const d = new Date(iso + 'T00:00:00Z'); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); }
const validDate = (s) => /^\d{4}-\d{2}-\d{2}$/.test(s) && !Number.isNaN(Date.parse(s + 'T00:00:00Z')) && new Date(s + 'T00:00:00Z').toISOString().slice(0, 10) === s;
export const earliestDate = (c, today) => addDays(today, Math.max(0, Number(c.leadDays) || 0));

// Checks the whole plan. Returns { errors, days } where days[i] says what day i holds and what is still allowed.
export function check(c, plan, today) {
  const I = index(c);
  const errors = [];
  const err = (day, key, ...args) => errors.push({ day, key, args });
  const n = plan.days.length;

  if (n < c.minDays || n > c.maxDays) err(null, 'ctDaysRange', c.minDays, c.maxDays);
  if (!(plan.pax >= c.minPax && plan.pax <= MAX_PAX)) err(null, 'ctPaxRange', c.minPax, MAX_PAX);
  if (!plan.date) err(null, 'ctDateNeed');
  else if (!validDate(plan.date)) err(null, 'badDate');
  else if (plan.date < earliestDate(c, today)) err(null, 'ctDateLead', c.leadDays);

  const seen = new Map(); // spot id -> day index
  const days = plan.days.map((d, i) => {
    const city = I.city.get(d.cityId) || null;
    const out = { city, region: city ? I.region.get(city.regionId) || null : null, leg: null, legHours: 0, travelDay: false, maxSpots: c.maxSpotsDay, spots: [], spotHours: 0, freeHours: c.maxHoursDay };
    if (!city) { err(i, 'ctDayNoCity', i + 1); return out; }
    if (i === 0 && !city.intlAirport) err(i, 'ctFirstAirport', city.name);
    if (i === n - 1 && n > 0 && !city.intlAirport) err(i, 'ctLastAirport', city.name);

    const prev = i > 0 ? I.city.get(plan.days[i - 1].cityId) : null;
    if (prev && prev.id !== city.id) {
      const l = leg(c, prev.id, city.id);
      if (!l) err(i, 'ctNoLeg', prev.name, city.name);
      else if (l.hours > c.longLegHours + EPS && c.longLegMode === 'block') err(i, 'ctLegBlocked', prev.name, city.name, r1(l.hours));
      else {
        out.leg = { from: prev, ...l };
        out.legHours = Number(l.hours);
        if (l.hours > c.longLegHours + EPS) { out.travelDay = true; out.maxSpots = Math.min(c.maxSpotsDay, c.travelDaySpots); }
      }
    }
    out.freeHours = Math.max(0, r1(c.maxHoursDay - out.legHours));

    for (const id of [...new Set(d.spotIds)]) {
      const s = I.spot.get(id);
      if (!s || s.cityId !== city.id) { err(i, 'ctSpotWrongCity', i + 1, city.name); continue; }
      if (seen.has(id)) { err(i, 'ctSpotTwice', s.name, seen.get(id) + 1); continue; }
      seen.set(id, i);
      out.spots.push(s);
      out.spotHours = r1(out.spotHours + Number(s.hours));
    }
    if (out.spots.length > out.maxSpots) {
      err(i, out.travelDay ? 'ctTravelDaySpots' : 'ctSpotsMax', i + 1, out.maxSpots, out.leg ? out.leg.from.name : '', r1(out.legHours));
    }
    if (out.spots.length && out.legHours + out.spotHours > c.maxHoursDay + EPS) {
      err(i, 'ctHoursMax', i + 1, r1(out.legHours + out.spotHours), c.maxHoursDay);
    }
    return out;
  });

  const used = [...new Set(days.filter((d) => d.region).map((d) => d.region.id))];
  const allowed = regionsAllowed(c, n);
  if (used.length > allowed) {
    const names = used.map((id) => I.region.get(id).name).join(', ');
    if (allowed === 2) err(null, 'ctTwoRegions', names);
    else if (c.twoRegionDays > 0) err(null, 'ctOneRegionShort', c.twoRegionDays, names);
    else err(null, 'ctOneRegion', names);
  }
  return { errors, days };
}

// Why a city cannot be picked for day i right now (the reason as { key, args }), or null when it can.
// Only rules that depend on the days before it: the next day shows its own error if this choice breaks it.
export function cityBlock(c, plan, i, cityId) {
  const I = index(c);
  const city = I.city.get(cityId);
  const n = plan.days.length;
  if (!city) return { key: 'ctDayNoCity', args: [i + 1] };
  if ((i === 0 || i === n - 1) && !city.intlAirport) return { key: 'ctNeedAirport', args: [] };
  const prev = i > 0 ? I.city.get(plan.days[i - 1].cityId) : null;
  if (prev && prev.id !== city.id) {
    const l = leg(c, prev.id, city.id);
    if (!l) return { key: 'ctNoLegShort', args: [prev.name] };
    if (l.hours > c.longLegHours + EPS && c.longLegMode === 'block') return { key: 'ctTooFar', args: [r1(l.hours)] };
  }
  const regions = new Set(plan.days.map((d, j) => (j === i ? null : I.city.get(d.cityId)?.regionId)).filter(Boolean));
  regions.add(city.regionId);
  if (regions.size > regionsAllowed(c, n)) return { key: 'ctOtherRegion', args: [] };
  return null;
}

// Why one more spot cannot be added to day i (or null). dayInfo comes from check().
export function spotBlock(c, dayInfo, spot, takenOnDay) {
  if (takenOnDay !== undefined) return { key: 'ctTakenOn', args: [takenOnDay + 1] };
  if (dayInfo.spots.length >= dayInfo.maxSpots) return { key: dayInfo.travelDay ? 'ctFullTravel' : 'ctFull', args: [dayInfo.maxSpots] };
  if (dayInfo.legHours + dayInfo.spotHours + Number(spot.hours) > c.maxHoursDay + EPS) return { key: 'ctNoTime', args: [] };
  return null;
}

// Estimate per person and for the group. Stay = the city's daily price (hotel, guide, car) for each day.
export function quote(c, plan, ticketMode) {
  const I = index(c);
  let stay = 0; let spots = 0; let legs = 0;
  plan.days.forEach((d, i) => {
    const city = I.city.get(d.cityId);
    if (!city) return;
    stay += Number(city.dayPrice) || 0;
    [...new Set(d.spotIds)].forEach((id) => { const s = I.spot.get(id); if (s && s.cityId === city.id) spots += Number(s.price) || 0; });
    const prev = i > 0 ? plan.days[i - 1].cityId : null;
    if (prev && prev !== city.id) { const l = leg(c, prev, city.id); if (l) legs += Number(l.price) || 0; }
  });
  const pax = Number(plan.pax) || 0;
  const landUnit = stay + spots + legs;
  const ticketUnit = Number(c.ticketPrice) || 0;
  const land = landUnit * pax;
  const tickets = ticketMode === 'self' ? 0 : ticketUnit * pax;
  return { pax, days: plan.days.length, stayUnit: stay, spotsUnit: spots, legsUnit: legs, landUnit, ticketUnit, land, tickets, total: land + tickets, ticketMode };
}

// A plan that already passes the rules: every day in the first airport city of the first region.
export function starter(c) {
  const city = c.cities.find((x) => x.intlAirport) || c.cities[0];
  return Array.from({ length: Math.max(1, c.minDays) }, () => ({ cityId: city ? city.id : '', spotIds: [] }));
}
