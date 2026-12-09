{{-- Phase 6.1 enhancement: no online payment required; Laravel validates dates and prices. --}}
<link rel="stylesheet" href="{{ asset('css/borrow-phase6-booking.css') }}">
<section class="tbs6-summary" id="tbs6-summary"
  data-base-fee="{{ (float) config('borrow_terms.rental_fee', 500) }}"
  data-extra-day-fee="{{ (float) config('borrow_terms.extra_day_fee', 200) }}"
  data-security-deposit="{{ (float) config('borrow_terms.security_deposit', 1000) }}"
  data-maximum-days="{{ (int) config('borrow_terms.maximum_days', 14) }}"
  data-dress-name="{{ $dress->name }}">
  <div class="tbs6-kicker">THE BORROW STUDIO · RENTAL DETAILS</div>
  <h3>Your rental at a glance</h3>
  <p class="tbs6-intro">Select your rental length and requested courier delivery date in the Rental dates section. The total and return date update together.</p>
  <dl class="tbs6-breakdown">
    <div><dt>Dress</dt><dd id="tbs6-dress">{{ $dress->name }}</dd></div>
    <div><dt>Rental period</dt><dd id="tbs6-days">Choose your dates</dd></div>
    <div><dt>First 3 calendar days</dt><dd id="tbs6-base">—</dd></div>
    <div><dt>Additional rental days</dt><dd id="tbs6-extra">—</dd></div>
    <div class="tbs6-total"><dt>Rental fee — payable after studio contact</dt><dd id="tbs6-total">—</dd></div>
    <div><dt>Refundable security deposit</dt><dd id="tbs6-deposit">—</dd></div>
  </dl>
  <p class="tbs6-note">No payment is collected by this form. The studio will arrange the rental fee with you. The deposit must also be received and verified before dress handover. Delivery and return shipping are paid separately by the customer. Final prices and availability are verified by the server.</p>
  <p class="tbs6-error" id="tbs6-error" role="status" aria-live="polite" hidden></p>
</section>
<section class="tbs6-review" id="tbs6-review" role="region" aria-labelledby="tbs6-review-title" tabindex="-1" hidden>
  <div class="tbs6-kicker">ONE LAST CHECK</div>
  <h3 id="tbs6-review-title">Review your reservation</h3>
  <dl class="tbs6-breakdown">
    <div><dt>Dress</dt><dd id="tbs6-review-dress"></dd></div>
    <div><dt>Dates</dt><dd id="tbs6-review-dates"></dd></div>
    <div><dt>Full name</dt><dd id="tbs6-review-name"></dd></div>
    <div><dt>Delivery address</dt><dd id="tbs6-review-address"></dd></div>
    <div class="tbs6-total"><dt>Rental fee to arrange</dt><dd id="tbs6-review-total"></dd></div>
  </dl>
  <p class="tbs6-note">Submitting saves a Pending reservation request; it does not take payment. The studio will contact you for payment arrangements. The reservation is confirmed only after payment is actually received and verified by authorized staff.</p>
  <div class="tbs6-actions">
    <button id="tbs6-confirm" type="button" class="tbs6-primary">Confirm details &amp; submit request</button>
    <button id="tbs6-edit" type="button" class="tbs6-secondary">Edit reservation</button>
  </div>
</section>
<script defer src="{{ asset('js/borrow-phase6-booking.js') }}?v=2"></script>
