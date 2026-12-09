/**
 * THE BORROW STUDIO — PHASE 1 / FINAL GOOGLE SHEETS INTEGRATION
 * Bound to "The Borrow Studio Bookings 2026" spreadsheet.
 *
 * Existing columns preserved:
 * A # | B Dress Name | C Employee ID | D Booked? | E Pick-up date
 * F Return date | G Pick-up Location | H Client Name | I Gcash Number
 * J Status | K Rental Fee | L Security Deposit | M Amount | N REMARKS
 * O Booking Reference (technical ID to prevent duplicate bookings).
 * P Rental Payment Status | Q Security Deposit Status.
 *
 * IMPORTANT:
 * - Set Script Property WEBHOOK_SECRET (never paste the key into this file).
 * - Deploy an updated Web App version after saving changes.
 * - Run setupMonthlySheets once from the editor (NEVER run doPost manually).
 * - MySQL remains the source of truth for rental availability and booking state.
 * - V5 writes date SERIALS to Sheets: independent of Script/Sheet timezone differences.
 */
const TBS_YEAR = 2026;
const TBS_MONTHS = [
  'JANUARY', 'FEBRUARY', 'MARCH', 'APRIL', 'MAY', 'JUNE',
  'JULY', 'AUGUST', 'SEPTEMBER', 'OCTOBER', 'NOVEMBER', 'DECEMBER'
];
const TBS_STATUSES = [
  'Pending', 'Pending Payment', 'Payment Review', 'Payment Expired', 'Reserved', 'Confirmed', 'Picked Up',
  'Ongoing', 'Returned', 'Late', 'Cancelled'
];
const TBS_CURRENCY_FORMAT = '"₱"#,##0.00';
const TBS_PAYMENT_STATUSES = ['Unpaid', 'Partial', 'Paid'];
const TBS_DEPOSIT_STATUSES = [
  'Not Collected', 'Held', 'Partially Refunded', 'Refunded'
];

// RUN MANUALLY ONCE: prepares every 2026 monthly tab without deleting bookings.
function setupMonthlySheets() {
  const ss = tbsSpreadsheet();
  const lock = LockService.getScriptLock();
  lock.waitLock(30000);
  try {
    const created = [];
    for (const month of TBS_MONTHS) {
      let sheet = ss.getSheetByName(month);
      if (!sheet) {
        sheet = tbsCreateEmptyMonth(ss, month);
        created.push(month);
      }
      tbsFormatMonth(sheet);
    }
    SpreadsheetApp.flush();
    console.log('Monthly sheets prepared: 12');
    console.log('New tabs: ' + (created.join(', ') || 'None'));
    console.log('Existing booking details were not deleted.');
  } finally {
    lock.releaseLock();
  }
}

// Google Apps Script calls this ONLY when Laravel sends a real HTTP POST.
// MySQL (not the Sheet) is the source of truth for availability and status.
function doPost(e) {
  try {
    if (!e || !e.postData || !e.postData.contents) {
      throw new Error('No POST payload. Run from Laravel, not the Apps Script editor.');
    }
    const data = JSON.parse(e.postData.contents);
    const secret = PropertiesService.getScriptProperties().getProperty('WEBHOOK_SECRET');
    if (!secret || typeof data.secret !== 'string' || data.secret !== secret) {
      return tbsJson({success: false, error: 'Unauthorized'});
    }

    // WEBDEV3 Phase 4: authenticated, read-only integration health check.
    if (data.action === 'health') {
      const ss = tbsSpreadsheet();
      return tbsJson({
        success: true,
        action: 'health',
        monthly_tabs: ss.getSheets().filter(sheet => tbsIsMonthlySheet(sheet.getName())).length,
        base_year: TBS_YEAR
      });
    }

    const required = [
      'booking_id', 'dress_name', 'pickup_date', 'return_date',
      'pickup_location', 'client_name', 'gcash_number',
      'status', 'booked'
    ];
    for (const key of required) {
      if (!String(data[key] ?? '').trim()) {
        throw new Error('Missing field: ' + key);
      }
    }

    const ref = String(data.booking_id).trim();
    if (!/^[A-Za-z0-9_-]{1,64}$/.test(ref)) {
      throw new Error('Invalid booking reference');
    }
    const pickup = tbsParseDate(data.pickup_date);
    const returned = tbsParseDate(data.return_date);
    if (returned.serial < pickup.serial) {
      throw new Error('Return date cannot be before pick-up date');
    }
    const fee = Number(data.rental_fee);
    const deposit = Number(data.security_deposit);
    if (!Number.isFinite(fee) || fee <= 0 || !Number.isFinite(deposit) || deposit < 0) {
      throw new Error('Invalid rental fee or deposit');
    }
    const status = String(data.status).trim();
    const booked = String(data.booked).trim();
    const payment = String(data.payment_status).trim();
    const depositStatus = String(data.deposit_status).trim();

    if (!TBS_STATUSES.includes(status) || !['Yes', 'No'].includes(booked) ||
        (payment !== '' && !TBS_PAYMENT_STATUSES.includes(payment)) ||
        (depositStatus !== '' && !TBS_DEPOSIT_STATUSES.includes(depositStatus))) {
      throw new Error('Invalid booking or payment status');
    }

    const lock = LockService.getScriptLock();
    lock.waitLock(30000);
    try {
      const ss = tbsSpreadsheet();
      const month = tbsTabName(pickup);
      let sheet = ss.getSheetByName(month);
      if (!sheet) sheet = tbsCreateEmptyMonth(ss, month);

      const matches = tbsFindReference(ss, ref);
      if (matches.length > 1) {
        throw new Error('Duplicate reference found in several rows; review manually');
      }
      const found = matches.length ? matches[0] : null;
      if (found && found.sheet.getSheetId() !== sheet.getSheetId()) {
        throw new Error('Existing booking reference is in a different month tab');
      }

      const targetRow = found ? found.row : tbsFindEmptyVisibleRow(sheet);
      const bookingRange = sheet.getRange(targetRow, 2, 1, 13); // B:N
      const existing = bookingRange.getValues()[0];
      const desired = [
        tbsSafeText(data.dress_name),      // B Dress Name
        '',                                // C Employee ID: staff-managed
        booked,                            // D Booked?
        pickup.serial,                     // E: date serial avoids timezone shift
        returned.serial,                   // F: date serial avoids timezone shift
        tbsSafeText(data.pickup_location), // G Pick-up/Delivery location
        tbsSafeText(data.client_name),     // H Client Name
        tbsSafeText(data.gcash_number),    // I GCash Number
        status,                            // J Booking Status
        fee,                               // K Rental Fee
        deposit,                           // L Refundable Deposit
        fee + deposit,                     // M Total to collect (not amount paid)
        tbsSafeText(data.remarks || '')    // N Remarks
      ];

      // Keep staff-entered Employee ID. Preserve an existing remark where present.
      // Other booking/payment fields come from the MySQL record, even on re-sync.
      desired[1] = tbsFilled(existing[1]) ? existing[1] : '';
      if (found && tbsFilled(existing[12])) desired[12] = existing[12];

      tbsFormatRow(sheet, targetRow);
      bookingRange.setValues([desired]);
      // Old bookings may have unknown payment information: don't invent or clear it.
      const oldStatuses = sheet.getRange(targetRow, 16, 1, 2).getValues()[0];
      const finalPayment = payment || oldStatuses[0] || '';
      const finalDepositStatus = depositStatus || oldStatuses[1] || '';
      sheet.getRange(targetRow, 16, 1, 2).setValues([[finalPayment, finalDepositStatus]]);
      tbsSetSerialIfNeeded(sheet, targetRow, ref);
      // Sync reference is written last, after booking data.
      sheet.getRange(targetRow, 15).setValue(ref);
      SpreadsheetApp.flush();

      // Verify that the spreadsheet interprets the date EXACTLY as the
      // Laravel YYYY-MM-DD date. No JS local-time conversion is involved.
      const sheetZone = ss.getSpreadsheetTimeZone();
      const writtenDates = sheet.getRange(targetRow, 5, 1, 2).getValues()[0]
        .map(date => date instanceof Date
          ? Utilities.formatDate(date, sheetZone, 'yyyy-MM-dd') : 'INVALID');
      if (writtenDates[0] !== pickup.iso || writtenDates[1] !== returned.iso) {
        throw new Error('Sheet date verification failed. Review spreadsheet timezone and cell formatting.');
      }
      const check = sheet.getRange(targetRow, 1, 1, 17).getDisplayValues()[0];
      if (check[14] !== ref || !check[1] || !check[7] || !check[8] ||
          check[9] !== status || check[15] !== finalPayment ||
          check[16] !== finalDepositStatus) {
        throw new Error('Could not verify the synchronized booking row');
      }

      console.log('Booking synchronized: ' + month + ' row ' + targetRow);
      return tbsJson({
        success: true,
        booking_id: ref,
        sheet: month,
        row: targetRow,
        already_exists: !!found,
        updated: !!found
      });
    } finally {
      lock.releaseLock();
    }
  } catch (error) {
    // Do not log the customer payload or webhook secret.
    console.error('Booking sync error: ' + String(error.message));
    return tbsJson({success: false, error: String(error.message)});
  }
}

// RUN MANUALLY: fills missing Amount cells ONLY for rows synced via Column O.
// Does not overwrite amounts entered by staff.
function fillMissingBookingAmounts() {
  const ss = tbsSpreadsheet();
  let count = 0;
  for (const sheet of ss.getSheets()) {
    if (!tbsIsMonthlySheet(sheet.getName())) continue;
    const last = sheet.getLastRow();
    if (last < 2) continue;
    const rows = sheet.getRange(2, 11, last - 1, 5).getValues(); // K:O
    rows.forEach((row, i) => {
      const [fee, deposit, amount, , ref] = row;
      if (!String(ref).trim() || tbsFilled(amount) ||
          !tbsFilled(fee) || !tbsFilled(deposit)) return;
      const a = Number(fee), b = Number(deposit);
      if (Number.isFinite(a) && Number.isFinite(b) && a >= 0 && b >= 0) {
        sheet.getRange(i + 2, 13).setValue(a + b);
        count++;
      }
    });
  }
  SpreadsheetApp.flush();
  console.log('Filled missing Amount cells: ' + count);
}

// RUN MANUALLY: connection and configuration check, no customer data logged.
function testConnection() {
  const ss = tbsSpreadsheet();
  const hasSecret = !!PropertiesService.getScriptProperties()
    .getProperty('WEBHOOK_SECRET');
  console.log('Connected to: ' + ss.getName());
  console.log('Monthly tabs: ' + ss.getSheets()
    .filter(s => tbsIsMonthlySheet(s.getName())).map(s => s.getName()).join(', '));
  console.log('WEBHOOK_SECRET configured: ' + (hasSecret ? 'YES' : 'NO'));
}

// RUN MANUALLY: verifies records without printing names, numbers or addresses.
function auditMonthlySheets() {
  const ss = tbsSpreadsheet();
  for (const sheet of ss.getSheets()) {
    if (!tbsIsMonthlySheet(sheet.getName())) continue;
    const last = sheet.getLastRow();
    if (last < 2) {
      console.log(sheet.getName() + ': 0 synced bookings');
      continue;
    }
    const rows = sheet.getRange(2, 2, last - 1, 14).getValues(); // B:O
    let synced = 0, incomplete = 0, missingAmount = 0;
    rows.forEach(row => {
      const ref = row[13];
      if (!tbsFilled(ref)) return;
      synced++;
      if (!tbsFilled(row[11])) missingAmount++;
      if (![0, 3, 4, 5, 6, 7, 8, 9, 10, 11]
        .every(i => tbsFilled(row[i]))) incomplete++;
    });
    console.log(sheet.getName() + ': synced=' + synced +
      ', incomplete=' + incomplete + ', missing_amount=' + missingAmount);
  }
}

function tbsSpreadsheet() {
  const ss = SpreadsheetApp.getActiveSpreadsheet();
  if (!ss) throw new Error('Open this script from the booking Google Sheet');
  return ss;
}

function tbsTabName(pickup) {
  const month = TBS_MONTHS[pickup.month - 1];
  return pickup.year === TBS_YEAR
    ? month : month + ' ' + pickup.year;
}

function tbsIsMonthlySheet(name) {
  return TBS_MONTHS.includes(name) ||
    TBS_MONTHS.some(month => new RegExp('^' + month + ' \\d{4}$').test(name));
}

// Creates only missing tabs. Copies the existing sheet's appearance,
// then clears booking values ONLY in the newly created copy.
function tbsCreateEmptyMonth(ss, name) {
  const template = ss.getSheetByName('NOVEMBER') ||
    ss.getSheets().find(s => TBS_MONTHS.includes(s.getName()));
  if (!template) throw new Error('No existing monthly tab to use as template');
  const sheet = template.copyTo(ss);
  sheet.setName(name);
  sheet.showSheet();
  if (sheet.getFilter()) sheet.getFilter().remove();
  const rows = sheet.getMaxRows();
  if (rows > 1) {
    sheet.getRange(2, 1, rows - 1, 17).clearContent();
    sheet.showRows(2, rows - 1);
  }
  tbsFormatMonth(sheet);
  return sheet;
}

function tbsFormatMonth(sheet) {
  const rows = Math.max(1, sheet.getMaxRows() - 1);
  const statusRule = SpreadsheetApp.newDataValidation()
    .requireValueInList(TBS_STATUSES, true)
    .setAllowInvalid(false)
    .build();
  const yesNoRule = SpreadsheetApp.newDataValidation()
    .requireValueInList(['Yes', 'No'], true)
    .setAllowInvalid(false)
    .build();
  // Remove invalid dress list and payment-status rules only;
  // DO NOT clear contents or touch other columns' validations.
  sheet.getRange(2, 2, rows, 1).clearDataValidations();  // B: dress
  sheet.getRange(2, 4, rows, 1).setDataValidation(yesNoRule); // D
  sheet.getRange(2, 10, rows, 1).setDataValidation(statusRule); // J
  sheet.getRange(2, 11, rows, 3).clearDataValidations(); // K:M
  sheet.getRange(2, 11, rows, 3).setNumberFormat(TBS_CURRENCY_FORMAT);
  sheet.getRange(2, 5, rows, 2).setNumberFormat('mmm d, yyyy'); // E:F
  sheet.getRange(2, 9, rows, 1).setNumberFormat('@'); // I: GCash
  sheet.getRange(2, 15, rows, 1).setNumberFormat('@'); // O: Reference
  if (!sheet.getRange('O1').getValue()) sheet.getRange('O1').setValue('Booking Reference');
  sheet.getRange('P1').setValue('Rental Payment Status');
  sheet.getRange('Q1').setValue('Security Deposit Status');
  const pRule = SpreadsheetApp.newDataValidation()
    .requireValueInList(TBS_PAYMENT_STATUSES, true).setAllowInvalid(false).build();
  const qRule = SpreadsheetApp.newDataValidation()
    .requireValueInList(TBS_DEPOSIT_STATUSES, true).setAllowInvalid(false).build();
  sheet.getRange(2, 16, rows, 1).setDataValidation(pRule);
  sheet.getRange(2, 17, rows, 1).setDataValidation(qRule);
}

function tbsFormatRow(sheet, row) {
  sheet.getRange(row, 2).clearDataValidations();
  sheet.getRange(row, 4).setDataValidation(
    SpreadsheetApp.newDataValidation()
      .requireValueInList(['Yes', 'No'], true).setAllowInvalid(false).build()
  );
  sheet.getRange(row, 10).setDataValidation(
    SpreadsheetApp.newDataValidation()
      .requireValueInList(TBS_STATUSES, true).setAllowInvalid(false).build()
  );
  sheet.getRange(row, 11, 1, 3)
    .clearDataValidations().setNumberFormat(TBS_CURRENCY_FORMAT);
  sheet.getRange(row, 5, 1, 2).setNumberFormat('mmm d, yyyy');
  sheet.getRange(row, 9).setNumberFormat('@');
  sheet.getRange(row, 15).setNumberFormat('@');
  sheet.getRange(row, 16).setDataValidation(
    SpreadsheetApp.newDataValidation()
      .requireValueInList(TBS_PAYMENT_STATUSES, true).setAllowInvalid(false).build()
  );
  sheet.getRange(row, 17).setDataValidation(
    SpreadsheetApp.newDataValidation()
      .requireValueInList(TBS_DEPOSIT_STATUSES, true).setAllowInvalid(false).build()
  );
}

function tbsFindReference(ss, ref) {
  const matches = [];
  for (const sheet of ss.getSheets()) {
    if (!tbsIsMonthlySheet(sheet.getName())) continue;
    const last = sheet.getLastRow();
    if (last < 2) continue;
    const a = sheet.getRange(2, 1, last - 1, 1).getDisplayValues();
    const o = sheet.getRange(2, 15, last - 1, 1).getDisplayValues();
    for (let i = 0; i < last - 1; i++) {
      if (a[i][0] === ref || o[i][0] === ref) {
        matches.push({ sheet, row: i + 2 });
      }
    }
  }
  return matches;
}

function tbsFindEmptyVisibleRow(sheet) {
  const last = Math.max(2, sheet.getLastRow());
  const rows = sheet.getRange(2, 1, last - 1, 17).getValues();
  const formulas = sheet.getRange(2, 2, last - 1, 16).getFormulas();
  for (let i = 0; i < rows.length; i++) {
    const row = i + 2;
    if (sheet.isRowHiddenByUser(row) || sheet.isRowHiddenByFilter(row)) continue;
    const dataEmpty = rows[i].slice(1, 17).every(v => !tbsFilled(v)); // B:Q
    const noFormulas = formulas[i].every(f => !f);
    const a = rows[i][0];
    const serialOK = !tbsFilled(a) || /^\d+$/.test(String(a));
    if (dataEmpty && noFormulas && serialOK) return row;
  }
  // Next visible unused row after the current data area.
  for (let row = last + 1; row <= sheet.getMaxRows(); row++) {
    if (!sheet.isRowHiddenByUser(row) && !sheet.isRowHiddenByFilter(row)) {
      return row;
    }
  }
  sheet.insertRowsAfter(sheet.getMaxRows(), 20);
  return sheet.getMaxRows() - 19;
}

function tbsSetSerialIfNeeded(sheet, row, bookingId) {
  const cell = sheet.getRange(row, 1);
  const current = cell.getValue();
  if (tbsFilled(current) && String(current) !== bookingId) return;
  const last = Math.max(2, sheet.getLastRow());
  const nums = sheet.getRange(2, 1, last - 1, 1).getValues().flat();
  const highest = nums.reduce((max, value) => {
    const number = Number(value);
    return Number.isInteger(number) && number > max ? number : max;
  }, 0);
  cell.setValue(highest + 1);
}

function tbsParseDate(value) {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(value));
  if (!match) throw new Error('Date must be YYYY-MM-DD');
  const y = Number(match[1]), m = Number(match[2]), d = Number(match[3]);
  const utc = Date.UTC(y, m - 1, d);
  const date = new Date(utc);
  if (date.getUTCFullYear() !== y || date.getUTCMonth() !== m - 1 ||
      date.getUTCDate() !== d) throw new Error('Invalid calendar date');
  // Sheets day 0 = 1899-12-30. Writing this NUMBER into a date-formatted
  // cell avoids interpreting a JS Date in the wrong time zone.
  const serial = Math.round((utc - Date.UTC(1899, 11, 30)) / 86400000);
  return {iso: String(value), year: y, month: m, day: d, serial};
}

function tbsSafeText(value) {
  const text = String(value ?? '').trim().slice(0, 1000);
  return /^\s*[=+\-@]/.test(text) ? "'" + text : text;
}
function tbsFilled(value) {
  return value !== '' && value !== null && value !== undefined;
}
function tbsJson(payload) {
  return ContentService.createTextOutput(JSON.stringify(payload))
    .setMimeType(ContentService.MimeType.JSON);
}

// RUN MANUALLY: print time zone configuration without exposing customer data.
function checkDateTimezoneSettings() {
  const ss = tbsSpreadsheet();
  console.log('Script timezone: ' + Session.getScriptTimeZone());
  console.log('Spreadsheet timezone: ' + ss.getSpreadsheetTimeZone());
  console.log('New bookings use timezone-independent serial dates.');
}
