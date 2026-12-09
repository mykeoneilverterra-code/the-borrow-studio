/* The Borrow Studio Phase 6.1 progressive enhancement. Server remains authoritative. */
(function (root) {
  'use strict';

  function ymdUtc(value) {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value || '');
    if (!match) return null;
    const year = Number(match[1]), month = Number(match[2]), day = Number(match[3]);
    const timestamp = Date.UTC(year, month - 1, day);
    const d = new Date(timestamp);
    if (d.getUTCFullYear() !== year || d.getUTCMonth() !== month - 1 || d.getUTCDate() !== day) return null;
    return timestamp;
  }

  function inclusiveDays(startValue, endValue) {
    const a = ymdUtc(startValue), b = ymdUtc(endValue);
    if (a === null || b === null || b < a) return null;
    return Math.round((b - a) / 86400000) + 1;
  }

  // Compute the inclusive return date in UTC to avoid local timezone / DST shifts.
  // Standard term: requested delivery/rental start + 2 days = 3 days total.
  function automaticReturnDate(startValue, extraDays, maximumDays) {
    const startTs = ymdUtc(startValue);
    if (startTs === null || !Number.isInteger(extraDays) || extraDays < 0 ||
        !Number.isInteger(maximumDays) || maximumDays < 3 || extraDays + 3 > maximumDays) return null;
    return new Date(startTs + (2 + extraDays) * 86400000).toISOString().slice(0, 10);
  }

  function quoteForDays(days, baseFee, extraDayFee, maximumDays) {
    if (!Number.isInteger(days) || days < 1 || days > maximumDays) return null;
    const extraDays = Math.max(0, days - 3);
    return { days, extraDays, baseFee, extraAmount: extraDays * extraDayFee, total: baseFee + extraDays * extraDayFee };
  }

  if (typeof module !== 'undefined' && module.exports) {
    module.exports = { inclusiveDays, quoteForDays, automaticReturnDate };
  }
  if (typeof document === 'undefined') return;

  function initialize() {
    const summary = document.getElementById('tbs6-summary');
    const review = document.getElementById('tbs6-review');
    const start = document.getElementById('tbs-start-date');
    const end = document.getElementById('tbs-return-date');
    const form = start ? start.closest('form') : null;
    const submit = form ? form.querySelector('button[type="submit"],input[type="submit"]') : null;
    if (!summary || !review || !start || !end || !form || !submit) return;
    if (form.dataset.tbs6Active === 'yes') return;
    form.dataset.tbs6Active = 'yes';

    const baseFee = Number(summary.dataset.baseFee);
    const extraDayFee = Number(summary.dataset.extraDayFee);
    const deposit = Number(summary.dataset.securityDeposit);
    const maximumDays = Number(summary.dataset.maximumDays);
    const dressName = summary.dataset.dressName || 'Selected dress';
    const money = value => '₱' + value.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const byId = id => document.getElementById(id);
    const error = byId('tbs6-error');
    const extension = byId('tbs6-extra-days');
    let checkoutApproved = false;

    // Only the rental start date and optional extension can change the return date.
    // Keep the existing named date input so Laravel and Phase 4 availability
    // checks receive exactly the same return_date field as before.
    const validMaximumDays = Number.isInteger(maximumDays) && maximumDays >= 3 ? maximumDays : 3;
    const previousDays = inclusiveDays(start.value, end.value);
    if (extension) {
      for (let extra = 1; extra <= validMaximumDays - 3; extra += 1) {
        const option = document.createElement('option');
        option.value = String(extra);
        option.textContent = (extra + 3) + ' calendar days · ' + money(baseFee + extra * extraDayFee);
        extension.appendChild(option);
      }
      const initialOption = extension.options[0];
      if (initialOption) initialOption.textContent = '3 calendar days · ' + money(baseFee);
      if (previousDays !== null && previousDays >= 3 && previousDays <= validMaximumDays) {
        extension.value = String(previousDays - 3); // Preserve old form input after validation.
      }
    }
    end.readOnly = true;
    end.setAttribute('aria-readonly', 'true');
    end.setAttribute('title', 'Automatically calculated from rental start date and rental duration');
    end.style.pointerEvents = 'none';
    end.addEventListener('keydown', function (event) {
      if (event.key !== 'Tab') event.preventDefault();
    });
    const returnLabel = end.closest('label');
    if (returnLabel && returnLabel.firstChild && returnLabel.firstChild.nodeType === 3) {
      returnLabel.firstChild.textContent = 'AUTO RETURN DATE';
    }

    // Put summary next to the existing date fields without replacing any form logic.
    const datesRow = start.closest('.field-grid') || start.parentElement;
    if (datesRow && datesRow.parentElement === form) datesRow.insertAdjacentElement('afterend', summary);

    function recalc() {
      checkoutApproved = false;
      review.hidden = true;
      error.hidden = true;
      const days = inclusiveDays(start.value, end.value);
      const quote = quoteForDays(days, baseFee, extraDayFee, maximumDays);
      byId('tbs6-days').textContent = days === null ? 'Choose your dates' : days + ' calendar day' + (days === 1 ? '' : 's');
      byId('tbs6-base').textContent = money(baseFee);
      byId('tbs6-extra').textContent = quote ? quote.extraDays + ' day(s) · ' + money(quote.extraAmount) : '—';
      byId('tbs6-total').textContent = quote ? money(quote.total) : '—';
      byId('tbs6-deposit').textContent = money(deposit) + ' — due before handover';
      if (days !== null && !quote) {
        error.hidden = false;
        error.textContent = 'Select a rental period of 1–' + maximumDays + ' calendar days.';
      }
      return quote;
    }

    function getValue(name) {
      const field = form.elements.namedItem(name);
      return field && 'value' in field ? field.value.trim() : '';
    }

    form.addEventListener('input', () => { checkoutApproved = false; review.hidden = true; });
    form.addEventListener('change', () => { checkoutApproved = false; review.hidden = true; });
    function syncAutomaticReturn() {
      const extraDays = extension ? Number(extension.value) : 0;
      const newReturnDate = automaticReturnDate(start.value, extraDays, validMaximumDays) || '';
      if (end.value !== newReturnDate) {
        end.value = newReturnDate;
        // Notify the existing Phase 4 inventory availability checker and
        // the Phase 6.1 price preview. Never bypass server-side validation.
        end.dispatchEvent(new Event('change', { bubbles: true }));
      } else {
        recalc();
      }
    }
    start.addEventListener('change', syncAutomaticReturn);
    if (extension) extension.addEventListener('change', syncAutomaticReturn);
    end.addEventListener('change', recalc);
    form.addEventListener('submit', function (event) {
      if (checkoutApproved) return; // Pass through to the existing Laravel POST route.
      event.preventDefault();
      const quote = recalc();
      if (!quote) {
        error.hidden = false;
        error.textContent = 'Please select valid delivery start and return dates within the allowed rental period.';
        summary.scrollIntoView({block: 'center'});
        return;
      }
      if (!form.reportValidity()) return;
      byId('tbs6-review-dress').textContent = dressName;
      byId('tbs6-review-dates').textContent = start.value + ' to ' + end.value + ' · ' + quote.days + ' day(s)';
      byId('tbs6-review-name').textContent = getValue('customer_name') || '—';
      byId('tbs6-review-address').textContent = getValue('delivery_address') || '—';
      byId('tbs6-review-total').textContent = money(quote.total);
      review.hidden = false;
      review.scrollIntoView({behavior: 'smooth', block: 'center'});
      review.focus({preventScroll: true});
    });

    byId('tbs6-confirm').addEventListener('click', function () {
      if (!form.reportValidity()) return;
      const quote = recalc(); // Recalculate after review, never trust stale dates.
      if (!quote) return;
      checkoutApproved = true;
      try {
        form.requestSubmit(submit);
      } catch (error) {
        checkoutApproved = false;
        throw error;
      }
    });
    byId('tbs6-edit').addEventListener('click', function () {
      checkoutApproved = false;
      review.hidden = true;
      start.focus();
    });
    // Initialize new dates while respecting valid old() values on reload.
    if (start.value && end.value === automaticReturnDate(start.value,
      extension ? Number(extension.value) : 0, validMaximumDays)) {
      recalc();
    } else {
      syncAutomaticReturn();
    }
    // The independent availability checker runs on DOMContentLoaded after
    // this duration/return-date initialization, including restored form values.
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initialize);
  } else {
    initialize();
  }
})(typeof globalThis !== 'undefined' ? globalThis : this);
