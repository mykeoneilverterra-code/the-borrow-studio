@extends('layouts.site')
@section('title', 'Track a Booking — The Borrow Studio')
@section('content')
<link rel="stylesheet" href="{{ asset('css/the-borrow-phase6-complete.css') }}?v=1">
<section class="tbs-track shell">
  <span class="mini-label">THE BORROW STUDIO / MY RENTAL</span>
  <h1>Find your <em>reservation.</em></h1>
  <p>Use your booking reference and the phone number entered when you reserved. No customer account or online payment is required.</p>
  @if(session('success'))<div class="tbs-track-success" role="status">{{ session('success') }}</div>@endif
  @if($errors->any())<div class="form-errors" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
  <form method="POST" action="{{ route('booking.track.lookup') }}" class="tbs-track-form">
    @csrf
    <label>BOOKING REFERENCE<input name="reference" value="{{ old('reference', request('reference', $rental?->reference)) }}" maxlength="40" required autocomplete="off" placeholder="TBR-XXXXXXXXXXXX"></label>
    <label>BOOKING PHONE NUMBER<input name="phone" value="{{ old('phone') }}" type="tel" maxlength="40" required autocomplete="tel" placeholder="09XXXXXXXXX"></label>
    <button class="button-primary" type="submit">VIEW MY BOOKING ↗</button>
  </form>
  @if($rental)
  <div class="tbs-track-result">
    <span class="mini-label">YOUR BOOKING / {{ $rental->reference }}</span>
    <h2>{{ $rental->dress?->name ?? 'Your dress' }}</h2>
    <dl>
      <dt>Status</dt><dd>{{ $rental->operationalStatusLabel($fulfillment?->method) }}</dd>
      <dt>Rental fee</dt><dd>₱{{ number_format((float) $rental->rental_total, 2) }}</dd>
      <dt>Payment</dt><dd>{{ $rental->payment_status === 'paid' && $rental->rental_paid_at ? 'Verified' : 'Not verified' }}</dd>
      <dt>Requested delivery / rental start</dt><dd>{{ $rental->start_date->format('M j, Y') }}</dd>
      <dt>Return date</dt><dd>{{ $rental->return_date->format('M j, Y') }}</dd>
      <dt>Refundable deposit</dt><dd>₱{{ number_format((float) $rental->security_deposit, 2) }} · {{ $rental->depositStatusLabel() }}</dd>
    </dl>
    <p class="tbs-track-help">The studio verifies offline payments. A Pending request is not yet confirmed. No funds are collected by this website.</p>
    @if($extension)
      <div class="tbs-extension-status"><strong>Latest extension: {{ ucfirst($extension->status) }}</strong>
        <p>Requested return: {{ \Illuminate\Support\Carbon::parse($extension->requested_return_date)->format('M j, Y') }} · Additional fee: ₱{{ number_format((float)$extension->extra_fee, 2) }}.</p>
        @if($extension->status === 'pending')<p>Requested dates are not guaranteed until the studio verifies availability and any additional payment.</p>@endif
      </div>
    @endif
    @if(in_array($rental->status, ['reserved','confirmed','picked_up','ongoing','late'], true) && $rental->payment_status === 'paid' && $rental->rental_paid_at && (!$extension || $extension->status !== 'pending'))
      <form class="tbs-extension-form" method="POST" action="{{ route('booking.extension.request') }}">
        @csrf
        <h3>Need an extra rental day?</h3>
        <p>Each additional day costs ₱{{ number_format((float) config('borrow_terms.extra_day_fee', 200), 2) }}. Request an extension; the studio will check availability before approval. No payment is collected here.</p>
        <input type="hidden" name="reference" value="{{ $rental->reference }}">
        <label>PHONE NUMBER (VERIFY AGAIN)<input name="phone" type="tel" maxlength="40" required placeholder="09XXXXXXXXX"></label>
        <label>NEW RETURN DATE<input name="requested_return_date" type="date" min="{{ $rental->return_date->copy()->addDay()->toDateString() }}" required></label>
        <button type="submit" class="button-primary">REQUEST EXTENSION ↗</button>
      </form>
    @endif
  </div>
  @endif
</section>
@endsection
