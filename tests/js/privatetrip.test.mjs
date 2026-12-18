// Rules of the private trip form (public/js/privatetrip.js). Same cases as tests/unit/PrivateTripTest.php,
// so the browser and the server agree. Run: node --test tests/js/privatetrip.test.mjs
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { check, quote, fromPrice } from '../../public/js/privatetrip.js';

const fx = JSON.parse(readFileSync(new URL('../../tests/_support/fixtures/private-trip-cases.json', import.meta.url)));
const pkg = (c) => ({ ...fx.pkg, ...(c.pkgOverride || {}), private: { ...fx.pkg.private, ...(c.override || {}) } });

for (const c of fx.cases) {
  test(c.name, () => {
    const keys = check(pkg(c), c.plan, fx.today, fx.busy).errors.map((e) => e.key).sort();
    assert.deepEqual(keys, c.errors);
  });
}
for (const q of fx.quotes) {
  test(q.name, () => {
    const got = quote(pkg(q), q.plan);
    for (const [k, v] of Object.entries(q.expect)) assert.equal(got[k], v, k);
  });
}
test('card price is the private land price plus the ticket', () => {
  assert.equal(fromPrice(fx.pkg), 16500000);
});
test('lead time error names the earliest date', () => {
  const e = check(fx.pkg, { date: '2027-01-12', pax: 2, ticketMode: 'owner' }, fx.today, []).errors[0];
  assert.deepEqual(e, { key: 'pvDateLead', args: ['2027-01-24'] });
});
