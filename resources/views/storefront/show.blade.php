@extends('layouts.site')

@section('title', $dress->name.' — The Borrow Studio')
@section('content')
<link rel="stylesheet" href="{{ asset('css/tbs-editorial-checkout.css') }}?v=2">
<div class="shell detail-page tbs-editorial-detail">
  <nav class="breadcrumbs tbs-breadcrumb" aria-label="Breadcrumb">
    <a href="{{ route('collection.index') }}">The Collection</a><span aria-hidden="true">/</span><span aria-current="page">{{ $dress->name }}</span>
  </nav>

  <section class="detail-grid tbs-product-layout" aria-labelledby="dress-title">
    <div class="detail-media tbs-product-photo">
      @if($dress->image_url)
        <img src="{{ $dress->image_url }}" alt="{{ $dress->name }} in {{ $dress->color }}, available in size {{ $dress->size }}" fetchpriority="high">
      @else
        <div class="tbs-no-photo">Photo coming soon</div>
      @endif
    </div>
    <div class="detail-content tbs-product-copy">
      <p class="mini-label">THE BORROW STUDIO / {{ strtoupper($dress->category->name) }}</p>
      <h1 id="dress-title">{{ $dress->name }}</h1>
      <p class="detail-description">{{ $dress->description ?: 'A special look for a moment that deserves to be remembered.' }}</p>
      <div class="tbs-product-options" aria-label="Dress details">
        <div class="tbs-option-row"><strong>Available size</strong><span class="tbs-option-pill">{{ $dress->size }}</span></div>
        <div class="tbs-option-row"><strong>Color</strong><span class="tbs-option-pill">{{ $dress->color }}</span></div>
      </div>
      <div class="tbs-product-rates">
        <div><span class="tbs-rate-label">3-DAY RENTAL</span><strong>₱{{ number_format((float) config('borrow_terms.rental_fee', 500), 2) }}</strong><small>+ ₱{{ number_format((float) config('borrow_terms.extra_day_fee', 200), 0) }} per extra day</small></div>
        <div><span class="tbs-rate-label">REFUNDABLE DEPOSIT</span><strong>₱{{ number_format((float) config('borrow_terms.security_deposit', 1000), 2) }}</strong><small>Collected separately before dress release</small></div>
      </div>
      <a class="tbs-checkout-cta" href="#reserve">Choose dates &amp; reserve <span aria-hidden="true">↗</span></a>
      <p class="tbs-product-fineprint">Request the dress now, arrange payment with the studio afterward. No online payment is collected here.</p>
    </div>
  </section>

  <section id="reserve" class="tbs-checkout-section" aria-labelledby="checkout-title">
    <div class="tbs-checkout-heading">
      <p class="mini-label">THE BORROW STUDIO / REQUEST A RESERVATION</p>
      <h2 id="checkout-title">Make it <em>your moment.</em></h2>
      <p>Just a few details to request your dress. You can review everything before submitting—no payment is taken today.</p>
    </div>

    @if($errors->any())
      <div class="form-errors tbs-checkout-errors" role="alert" tabindex="-1">
        <strong>Please review your details:</strong>
        <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
      </div>
    @endif

    <form method="POST" action="{{ route('booking.store') }}" class="booking-form tbs-checkout-form">
      @csrf
      <input type="hidden" name="dress_id" value="{{ $dress->id }}">
      <div class="tbs-checkout-columns">
        <div class="tbs-checkout-main">
          <section class="tbs-checkout-block" aria-labelledby="tbs-checkout-dates-title">
            <div class="tbs-checkout-step"><span>01</span><h3 id="tbs-checkout-dates-title">Rental dates</h3></div>
            <p class="tbs-checkout-help">Choose your preferred courier delivery / rental start date and rental length in one place. The return date and rental fee update automatically. We check the selected dates before you send your request.</p>
            <label class="field tbs-duration-field" for="tbs6-extra-days">RENTAL LENGTH
              <select id="tbs6-extra-days" aria-describedby="tbs6-extension-help">
                <option value="0">3 calendar days · ₱{{ number_format((float) config('borrow_terms.rental_fee', 500), 0) }}</option>
              </select>
            </label>
            <p id="tbs6-extension-help" class="tbs-field-hint">₱{{ number_format((float) config('borrow_terms.extra_day_fee', 200), 0) }} per extra calendar day. Up to {{ (int) config('borrow_terms.maximum_days', 14) }} days.</p>
            <div class="field-grid">
              <label class="field">REQUESTED DELIVERY / RENTAL START DATE
                <input type="date" id="tbs-start-date" name="start_date" min="{{ \Carbon\CarbonImmutable::now('Asia/Manila')->toDateString() }}" value="{{ old('start_date') }}" required>
              </label>
              <label class="field">AUTOMATIC RETURN DATE
                <input type="date" id="tbs-return-date" name="return_date" min="{{ \Carbon\CarbonImmutable::now('Asia/Manila')->toDateString() }}" value="{{ old('return_date') }}" required aria-describedby="tbs-return-help">
              </label>
            </div>
            <p id="tbs-return-help" class="tbs-field-hint">Day 1: delivery / rental start · Day 2: use · Day 3: return. Courier timing is confirmed by staff.</p>
            <p id="tbs-date-availability" class="tbs-availability" role="status" aria-live="polite" tabindex="-1" data-state="idle" data-availability-url="{{ route('dresses.availability', $dress->slug) }}" data-standard-days="{{ (int) config('borrow_terms.standard_days', 3) }}" data-maximum-days="{{ (int) config('borrow_terms.maximum_days', 14) }}">Choose your preferred delivery date to check dress availability.</p>
          </section>

          <section class="tbs-checkout-block" aria-labelledby="tbs-checkout-contact-title">
            <div class="tbs-checkout-step"><span>02</span><h3 id="tbs-checkout-contact-title">Your contact details</h3></div>
            <div class="field-grid">
              <label class="field">FULL NAME
                <input name="customer_name" autocomplete="name" value="{{ old('customer_name') }}" placeholder="Your full name" maxlength="150" required>
              </label>
              <label class="field">PHONE NUMBER
                <input name="phone" autocomplete="tel" inputmode="tel" value="{{ old('phone') }}" placeholder="09XX XXX XXXX" maxlength="40" required>
              </label>
            </div>
            <label class="field">GCASH CONTACT NUMBER <span>(OPTIONAL)</span>
              <input name="gcash_number" value="{{ old('gcash_number') }}" placeholder="09XXXXXXXXX" inputmode="numeric" pattern="09[0-9]{9}" minlength="11" maxlength="11">
            </label>
            <p class="tbs-field-hint">We use these details only to follow up about your reservation.</p>
          </section>

          <section class="tbs-checkout-block" aria-labelledby="tbs-checkout-delivery-title">
            <div class="tbs-checkout-step"><span>03</span><h3 id="tbs-checkout-delivery-title">Courier delivery</h3></div>
            <input type="hidden" name="fulfillment_method" value="delivery">
            <div class="tbs-courier-only" role="note">
              <strong>Delivery via courier only</strong>
              <p>We'll coordinate the courier and confirm your delivery schedule after reviewing your request. Door-to-door delivery and return shipping fees are charged separately.</p>
            </div>
            <label class="field">COMPLETE COURIER DELIVERY ADDRESS
              <textarea name="delivery_address" autocomplete="street-address" maxlength="1000" rows="3" placeholder="House/unit no., street, barangay, city, province" required>{{ old('delivery_address') }}</textarea>
            </label>
            <p class="tbs-field-hint">Please provide a complete delivery address. Courier fees for both delivery and return are not included in the rental fee.</p>
          </section>

          <section class="tbs-checkout-block" aria-labelledby="tbs-checkout-payment-title">
            <div class="tbs-checkout-step"><span>04</span><h3 id="tbs-checkout-payment-title">How you prefer to pay</h3></div>
            <p class="tbs-checkout-help">Choose a preference for the studio to discuss with you. <strong>No payment is processed on this page.</strong></p>
            <fieldset class="tbs-choice-fieldset">
              <legend>Preferred offline payment method</legend>
              <div class="tbs-choice-grid tbs-payment-choices">
                <label class="tbs-choice"><input type="radio" name="payment_preference" value="cash" @checked(old('payment_preference', 'cash') === 'cash')><span><strong>Cash</strong><small>Arrange payment with the studio</small></span></label>
                <label class="tbs-choice"><input type="radio" name="payment_preference" value="gcash" @checked(old('payment_preference') === 'gcash')><span><strong>GCash (manual)</strong><small>Instructions provided by staff</small></span></label>
                <label class="tbs-choice"><input type="radio" name="payment_preference" value="bank_transfer" @checked(old('payment_preference') === 'bank_transfer')><span><strong>Bank transfer</strong><small>Instructions provided by staff</small></span></label>
              </div>
            </fieldset>
            <label class="field">SPECIAL REQUESTS <span>(OPTIONAL)</span>
              <textarea name="notes" maxlength="1000" rows="2" placeholder="Event details, concerns or questions">{{ old('notes') }}</textarea>
            </label>
          </section>

          <section class="tbs-checkout-block tbs-final-request" aria-label="Rental terms and confirmation">
            <label class="tbs-checkout-terms">
              <input type="checkbox" name="accept_terms" value="1" required @checked(old('accept_terms'))>
              <span>I agree to the 3-day rental terms, ₱{{ number_format((float) config('borrow_terms.extra_day_fee', 200), 0) }} for each additional day, non-refundable paid rental fee upon cancellation, customer-paid delivery/return shipping, and ₱{{ number_format((float) config('borrow_terms.security_deposit', 1000), 0) }} refundable deposit due before release.</span>
            </label>
            <button type="submit" class="tbs-checkout-submit">Review reservation request <span aria-hidden="true">↗</span></button>
            <p class="tbs-checkout-help">The studio will check availability and contact you about payment. Your request is not yet a paid or confirmed rental.</p>
          </section>
        </div>

        <aside class="tbs-checkout-summary-column" aria-label="Your rental summary">
          <div class="tbs-checkout-summary-sticky">
            <div class="tbs-checkout-item">
              @if($dress->image_url)<img src="{{ $dress->image_url }}" alt="" loading="lazy" decoding="async">@endif
              <div><span>YOUR SELECTED DRESS</span><strong>{{ $dress->name }}</strong><small>{{ $dress->size }} / {{ $dress->color }} · 3-day rental from ₱{{ number_format((float) config('borrow_terms.rental_fee', 500), 0) }}</small></div>
            </div>
            @include('storefront.partials.phase6-booking-experience')
            <p class="tbs-checkout-secure-note">No online payment is charged at submission. Refundable deposit is payable separately before dress release.</p>
          </div>
        </aside>
      </div>
    </form>
  </section>
  @if($related->count())
  <div class="related-section"><div class="section-heading"><div><div class="mini-label">MORE TO LOVE</div><h2>Keep <em>looking.</em></h2></div></div><div class="dress-grid">
    @foreach($related as $item)<article class="dress-card"><a class="dress-image" href="{{ route('dresses.show', $item->slug) }}">@if($item->image_url)<img src="{{ $item->image_url }}" alt="{{ $item->name }}" loading="lazy" decoding="async">@endif<span class="dress-arrow">↗</span></a><div class="dress-info"><div><span class="dress-category">SIZE {{ $item->size }}</span><h3><a href="{{ route('dresses.show', $item->slug) }}">{{ $item->name }}</a></h3></div><div class="dress-price">₱{{ number_format((float) $item->rental_price,0) }}<small>/ RENTAL</small></div></div></article>@endforeach
  </div></div>
  @endif
</div>
<script defer src="{{ asset('js/tbs-checkout-availability.js') }}?v=2"></script>
@endsection
