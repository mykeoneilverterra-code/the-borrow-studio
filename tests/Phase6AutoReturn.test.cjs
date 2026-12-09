// CommonJS .cjs test runs in projects with package.json "type": "module".
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { runInNewContext } = require('node:vm');
const code = readFileSync(require('node:path').join(__dirname, '../public/js/borrow-phase6-booking.js'), 'utf8');
const moduleContext = { exports: {} };
runInNewContext(code, { module: moduleContext });
const { automaticReturnDate, inclusiveDays, quoteForDays } = moduleContext.exports;

assert.equal(automaticReturnDate('2026-11-18', 0, 14), '2026-11-20');
assert.equal(automaticReturnDate('2026-11-18', 1, 14), '2026-11-21');
assert.equal(automaticReturnDate('2026-11-18', 2, 14), '2026-11-22');
assert.equal(automaticReturnDate('2026-12-31', 0, 14), '2027-01-02');
assert.equal(automaticReturnDate('2028-02-28', 0, 14), '2028-03-01');
assert.equal(automaticReturnDate('2026-02-30', 0, 14), null);
assert.equal(automaticReturnDate('', 0, 14), null);
assert.equal(automaticReturnDate('2026-11-18', 12, 14), null);
assert.equal(automaticReturnDate('2026-11-18', -1, 14), null);
assert.equal(automaticReturnDate('2026-11-18', 0, 2), null);
for (let extra = 0; extra <= 11; extra++) {
  const returned = automaticReturnDate('2026-11-18', extra, 14);
  assert.equal(inclusiveDays('2026-11-18', returned), extra + 3);
  assert.equal(quoteForDays(extra + 3, 500, 200, 14).total, 500 + extra * 200);
}
console.log('PASS: Phase 6.1 automatic return dates, extensions, price, and maximum days');
