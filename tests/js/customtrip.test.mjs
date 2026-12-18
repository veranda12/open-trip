// Rules of the custom trip builder (public/js/customtrip.js). Same cases as tests/unit/CustomTripTest.php,
// so the browser and the server agree. Run: node --test tests/js/customtrip.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { check, quote, cityBlock, starter } from '../../public/js/customtrip.js';

const root = new URL('../../', import.meta.url);
const data = JSON.parse(readFileSync(new URL('app/Database/Seeds/custom-trip-data.json', root)));
const fx = JSON.parse(readFileSync(new URL('tests/_support/fixtures/custom-trip-cases.json', root)));
const country = (id, ov = {}) => ({ ...data.countries.find((c) => c.id === id), ...ov });

for (const c of fx.cases) {
  test(c.name, () => {
    const keys = check(country(c.country, c.override), c.plan, fx.today).errors.map((e) => e.key).sort();
    assert.deepEqual(keys, c.errors);
  });
}
for (const q of fx.quotes) {
  test(q.name, () => {
    const got = quote(country(q.country), q.plan, q.ticketMode);
    for (const [k, v] of Object.entries(q.expect)) assert.equal(got[k], v, k);
  });
}
test('starter plan passes the day and region rules', () => {
  for (const c of data.countries) {
    const keys = check(c, { days: starter(c), pax: c.minPax, date: '2099-01-01' }, fx.today).errors.map((e) => e.key);
    assert.deepEqual(keys, []);
  }
});
test('city picker blocks cities with no route and other regions', () => {
  const c = country('cn');
  const plan = { days: [{ cityId: 'cn-beijing', spotIds: [] }, { cityId: 'cn-beijing', spotIds: [] }, { cityId: 'cn-beijing', spotIds: [] }, { cityId: 'cn-beijing', spotIds: [] }], pax: 2, date: '' };
  assert.equal(cityBlock(c, plan, 1, 'cn-guilin').key, 'ctNoLegShort');
  assert.equal(cityBlock(c, plan, 1, 'cn-tianjin'), null);
  assert.equal(cityBlock(c, plan, 0, 'cn-tianjin').key, 'ctNeedAirport');
  assert.equal(cityBlock(c, plan, 2, 'cn-shanghai').key, 'ctOtherRegion'); // 4 days: one region only
});
