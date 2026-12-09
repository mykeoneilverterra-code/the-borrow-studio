import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

// The storefront asset is a browser script, not a Node ES module export.
// Load its public functions in an isolated module context for this test.
const code = readFileSync(new URL('../public/js/borrow-phase6-booking.js', import.meta.url), 'utf8');
const cjs = { exports: {} };
runInNewContext(code, { module: cjs });
const { inclusiveDays, quoteForDays } = cjs.exports;

assert.equal(inclusiveDays('2026-12-01', '2026-12-03'), 3);
assert.equal(inclusiveDays('2026-12-01', '2026-12-01'), 1);
assert.equal(inclusiveDays('2026-12-31', '2027-01-01'), 2);
assert.equal(inclusiveDays('2026-02-30', '2026-03-01'), null);
assert.equal(inclusiveDays('2026-12-03', '2026-12-01'), null);
assert.equal(quoteForDays(3, 500, 200, 14).total, 500);
assert.equal(quoteForDays(4, 500, 200, 14).total, 700);
assert.equal(quoteForDays(5, 500, 200, 14).total, 900);
assert.equal(quoteForDays(15, 500, 200, 14), null);
console.log('PASS: Phase 6.1 inclusive day and UI pricing calculations');
