const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

for (const file of ['Code.gs', 'Code.v5-DateFix.gs']) {
    let reads = 0;
    const sandbox = {
        PropertiesService: { getScriptProperties: () => ({ getProperty: () => 'dummy-test-secret' }) },
        SpreadsheetApp: { getActiveSpreadsheet: () => {
            reads++;
            return { getSheets: () => ['JANUARY', 'DECEMBER', 'JANUARY 2027', 'Instructions'].map(name => ({ getName: () => name })) };
        } },
        ContentService: { MimeType: { JSON: 'application/json' }, createTextOutput: text => ({ setMimeType: () => text }) },
        console: { error() {}, log() {} },
    };
    vm.createContext(sandbox);
    vm.runInContext(fs.readFileSync(path.join(__dirname, '../google-apps-script', file), 'utf8'), sandbox);
    const invoke = data => JSON.parse(sandbox.doPost({ postData: { contents: JSON.stringify(data) } }));
    assert.deepEqual(invoke({ action: 'health', secret: 'wrong' }), { success: false, error: 'Unauthorized' });
    assert.equal(reads, 0);
    assert.deepEqual(invoke({ action: 'health', secret: 'dummy-test-secret' }), { success: true, action: 'health', monthly_tabs: 3, base_year: 2026 });
    assert.equal(reads, 1);
    // No write or LockService stubs: health must not enter the booking write path.
    assert.equal(invoke({ secret: 'dummy-test-secret' }).success, false);
    assert.equal(reads, 1);
    console.log(`${file}: health response, unauthorized access, no booking writes — passed (mocked Apps Script)`);
}
