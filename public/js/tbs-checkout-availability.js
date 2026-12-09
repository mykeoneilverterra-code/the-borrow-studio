/* The Borrow Studio: live, advisory availability for one rental length selector.
 * Final inventory availability and prices are always rechecked by Laravel at POST /booking.
 */
(function (root) {
  'use strict';

  function parseDate(value) {
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value || '');
    if (!m) return null;
    const stamp = Date.UTC(+m[1], +m[2] - 1, +m[3]);
    const d = new Date(stamp);
    return d.getUTCFullYear() === +m[1] && d.getUTCMonth() + 1 === +m[2] && d.getUTCDate() === +m[3]
      ? stamp : null;
  }

  function validateDates(start, end, earliest, minimumDays, maximumDays) {
    if (!start) return { state: 'idle', message: 'Choose a requested delivery date to check availability.' };
    const a = parseDate(start), b = parseDate(end);
    if (a === null || (earliest && start < earliest)) {
      return { state: 'invalid', message: 'Choose a valid requested delivery date that is not in the past.' };
    }
    if (b === null || b < a) {
      return { state: 'invalid', message: 'Please choose a rental length to calculate your return date.' };
    }
    const days = (b - a) / 86400000 + 1;
    if (days < minimumDays || days > maximumDays) {
      return { state: 'invalid', message: 'Rental length must be ' + minimumDays + '–' + maximumDays + ' calendar days.' };
    }
    return { state: 'valid', days };
  }

  if (typeof module !== 'undefined' && module.exports) module.exports = { validateDates, parseDate };
  if (typeof document === 'undefined') return;

  function initialize() {
    const label = document.getElementById('tbs-date-availability');
    const start = document.getElementById('tbs-start-date');
    const end = document.getElementById('tbs-return-date');
    const duration = document.getElementById('tbs6-extra-days');
    const form = start && start.closest('form');
    const submit = form && form.querySelector('button[type="submit"]');
    if (!label || !start || !end || !form || !submit || !label.dataset.availabilityUrl) return;

    const minimumDays = Number(label.dataset.standardDays || 3);
    const maximumDays = Number(label.dataset.maximumDays || 14);
    let requestNumber = 0;
    let controller = null;
    let debounceTimer = null;
    let state = 'idle';

    function render(nextState, message) {
      state = nextState;
      label.dataset.state = nextState;
      label.textContent = message;
      label.setAttribute('aria-busy', String(nextState === 'checking'));
      // A server-side check still runs at submission even when the preview is unreachable.
      submit.disabled = ['invalid', 'unavailable', 'checking'].includes(nextState);
    }

    function check() {
      const ticket = ++requestNumber;
      if (debounceTimer !== null) clearTimeout(debounceTimer);
      if (controller !== null) controller.abort();
      controller = null;
      const picked = start.value;
      const returned = end.value;
      const validation = validateDates(picked, returned, start.min, minimumDays, maximumDays);
      if (validation.state !== 'valid') {
        render(validation.state, validation.message);
        return;
      }
      render('checking', 'Checking availability for ' + validation.days + ' calendar days…');
      debounceTimer = setTimeout(async function () {
        controller = new AbortController();
        const signal = controller.signal;
        const url = label.dataset.availabilityUrl + '?' + new URLSearchParams({
          start_date: picked, return_date: returned,
        }).toString();
        try {
          const response = await fetch(url, { headers: { Accept: 'application/json' }, signal, cache: 'no-store' });
          if (ticket !== requestNumber) return;
          let result = {};
          try { result = await response.json(); } catch (_) { /* Invalid response handled below. */ }
          if (response.status === 422) {
            render('invalid', result.message || 'Please check your selected rental dates.');
          } else if (response.ok && result.available === true) {
            render('available', result.message || 'Available for these dates. Final availability is checked when you submit.');
          } else if (response.ok && result.available === false) {
            render('unavailable', result.message || 'Unavailable for these dates. Please choose another date.');
          } else {
            throw new Error('Availability service could not respond');
          }
        } catch (error) {
          if (ticket !== requestNumber || error.name === 'AbortError') return;
          // Never misrepresent a network issue as unavailable or as confirmed stock.
          render('error', 'Could not check live availability. You may submit a request; the studio will verify stock before saving it.');
        }
      }, 150);
    }

    // Capture-phase guard also protects the final "Confirm details" requestSubmit() action.
    form.addEventListener('submit', function (event) {
      if (['checking', 'invalid', 'unavailable'].includes(state)) {
        event.preventDefault();
        event.stopImmediatePropagation();
        label.focus();
      }
    }, true);

    // Phase 6 updates return_date when start/duration changes; check only the final pair.
    start.addEventListener('change', check);
    end.addEventListener('change', check);
    if (duration) duration.addEventListener('change', check);
    window.addEventListener('pageshow', check); // Covers restored/autofilled browser form state.
    check(); // Handles initial dates after the Phase 6 automatic-return initializer.
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize);
  else initialize();
})(typeof globalThis !== 'undefined' ? globalThis : this);
