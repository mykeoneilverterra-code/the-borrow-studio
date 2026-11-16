@extends('layouts.site')

@section('title', $dress->name.' — The Borrow Studio')
@section('content')
<div class="shell detail-page">
  <div class="breadcrumbs"><a href="{{ route('home') }}">THE COLLECTION</a><span>/</span><span>{{ strtoupper($dress->name) }}</span></div>
  <div class="detail-grid">
    <div class="detail-media">
      @if($dress->image_url)<img src="{{ $dress->image_url }}" alt="{{ $dress->name }}">@endif
      <div class="detail-media-tag">A DRESS FOR YOUR MOMENT</div>
    </div>
    <div class="detail-content">
      <div class="mini-label">THE BORROW STUDIO / {{ strtoupper($dress->category->name) }}</div>
      <h1>{{ $dress->name }}<span>.</span></h1>
      <p class="detail-description">{{ $dress->description ?: 'A special look for a moment that deserves to be remembered.' }}</p>
      <div class="detail-badges"><span>SIZE {{ $dress->size }}</span><span>{{ strtoupper($dress->color) }}</span><span>RENTAL</span></div>
      <div class="detail-price">
        <div><span>RENTAL RATE</span>
          <strong>₱{{ number_format((float) config('borrow_terms.rental_fee', 500), 0) }}</strong><small>FIRST 3 DAYS</small>
        </div>
        <div class="detail-deposit">Refundable security deposit<br>
          <strong>₱{{ number_format((float) config('borrow_terms.security_deposit', 1000), 0) }}</strong>
        </div>
      </div>
      <p class="booking-disclaimer">The ₱1,000 security deposit is payable after reservation but MUST be received before shipping or dress handover. It is refundable after return, inspection, and clearance. The customer pays delivery and return shipping costs.</p>
      <div class="booking-panel">
        <div class="booking-panel-heading"><h2>Reserve <em>your moment.</em></h2><p>Rent for 3 calendar days (Day 1 pickup, Day 2 use, Day 3 return). Additional days cost ₱200 each. Your booking is Reserved only after PayMongo verifies the full rental-fee payment. The ₱1,000 refundable deposit is due later, but before shipping or handover.</p></div>
        @if($errors->any())
          <div class="form-errors" role="alert"><strong>Please review your booking:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        <p class="booking-disclaimer"><strong>Pay online today (TEST MODE): <span id="tbs-rental-due">₱{{ number_format((float) config('borrow_terms.rental_fee', 500), 2) }}</span></strong> for 3 days, plus ₱{{ number_format((float) config('borrow_terms.extra_day_fee', 200), 0) }} per additional day. <strong>Refundable deposit due BEFORE release: ₱{{ number_format((float) config('borrow_terms.security_deposit', 1000), 2) }}</strong>. No real payment is taken in test mode.</p>
        <form method="POST" action="{{ route('booking.store') }}" class="booking-form">
          @csrf
          <input type="hidden" name="dress_id" value="{{ $dress->id }}">
          <div class="field-grid"><label class="field">PREFERRED DELIVERY / PICKUP DATE<input type="date" id="tbs-start-date" name="start_date" min="{{ \Carbon\CarbonImmutable::now('Asia/Manila')->toDateString() }}" value="{{ old('start_date') }}" required></label><label class="field">RETURN DATE<input type="date" id="tbs-return-date" name="return_date" min="{{ \Carbon\CarbonImmutable::now('Asia/Manila')->toDateString() }}" value="{{ old('return_date') }}" required></label></div>
          <div class="field-grid"><label class="field">FULL NAME<input name="customer_name" value="{{ old('customer_name') }}" placeholder="Your full name" maxlength="150" required></label><label class="field">PHONE NUMBER<input name="phone" value="{{ old('phone') }}" placeholder="09XX XXX XXXX" maxlength="40" required></label></div>
          <label class="field">GCASH NUMBER<input name="gcash_number" value="{{ old('gcash_number') }}" placeholder="09XXXXXXXXX" inputmode="numeric" pattern="09[0-9]{9}" minlength="11" maxlength="11" required></label>
          <label class="field">HOME / DELIVERY ADDRESS<textarea name="delivery_address" maxlength="1000" rows="3" placeholder="House/unit no., street, barangay, city, province and landmark" required>{{ old('delivery_address') }}</textarea></label>
          <label class="field">ANYTHING WE SHOULD KNOW? <span>(OPTIONAL)</span><textarea name="notes" maxlength="1000" rows="2" placeholder="Event, questions, or special requests">{{ old('notes') }}</textarea></label>
          <label class="booking-disclaimer" style="display:flex;align-items:start;gap:9px;text-align:left"><input type="checkbox" name="accept_terms" value="1" required @checked(old('accept_terms')) style="margin-top:4px"> <span>I agree to the 3-day rental term, ₱200 per additional day, non-refundable rental fee upon cancellation, delivery/return shipping costs shouldered by the customer, and ₱1,000 refundable security deposit due before dress release.</span></label>
          <button type="submit" class="button-primary button-full">PAY RENTAL FEE VIA PAYMONGO (TEST) <span>↗</span></button>
          <p class="booking-disclaimer">We check overlapping dates before confirming your reservation. The rental fee for your selected period is paid in full through PayMongo test checkout. The ₱1,000 refundable deposit is collected separately BEFORE shipping, pickup, or delivery. Paid rental fees are non-refundable upon cancellation under the studio's policy. Unpaid holds expire only after PayMongo confirms that checkout has been closed.</p>
        </form>
      </div>
    </div>
  </div>
  @if($related->count())
  <div class="related-section"><div class="section-heading"><div><div class="mini-label">MORE TO LOVE</div><h2>Keep <em>looking.</em></h2></div></div><div class="dress-grid">
    @foreach($related as $item)<article class="dress-card"><a class="dress-image" href="{{ route('dresses.show', $item->slug) }}">@if($item->image_url)<img src="{{ $item->image_url }}" alt="{{ $item->name }}">@endif<span class="dress-arrow">↗</span></a><div class="dress-info"><div><span class="dress-category">SIZE {{ $item->size }}</span><h3><a href="{{ route('dresses.show', $item->slug) }}">{{ $item->name }}</a></h3></div><div class="dress-price">₱{{ number_format((float) $item->rental_price,0) }}<small>/ RENTAL</small></div></div></article>@endforeach
  </div></div>
  @endif
</div>
<script>
(() => {
  const start = document.getElementById('tbs-start-date');
  const end = document.getElementById('tbs-return-date');
  const target = document.getElementById('tbs-rental-due');
  if (!start || !end || !target) return;
  const parseDay = value => {
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value || '');
    if (!m) return null;
    const stamp = Date.UTC(Number(m[1]), Number(m[2]) - 1, Number(m[3]));
    const d = new Date(stamp);
    return d.toISOString().slice(0, 10) === value ? stamp : null;
  };
  const refresh = () => {
    const a = parseDay(start.value), b = parseDay(end.value);
    const count = a !== null && b !== null && b >= a ? (b - a) / 86400000 + 1 : 3;
    const total = {{ (float) config('borrow_terms.rental_fee', 500) }} + Math.max(0, count - 3) * {{ (float) config('borrow_terms.extra_day_fee', 200) }};
    target.textContent = '₱' + total.toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
  };
  start.addEventListener('change', refresh);
  end.addEventListener('change', refresh);
  refresh();
})();
</script>
@endsection
