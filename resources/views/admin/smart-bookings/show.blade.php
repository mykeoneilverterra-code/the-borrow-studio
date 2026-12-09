@extends('layouts.admin-focus')
@section('title','Review Booking '.$rental->reference)
@section('section_label','SMART BOOKING REVIEW')
@section('content')
<link rel="stylesheet" href="{{ asset('css/tbs-smart-bookings.css') }}?v=1">
@php
  $pendingOffline = $rental->status === 'pending' && $rental->payment_status === 'unpaid' && !$rental->rental_paid_at && !$rental->paymongo_checkout_id;
  $verified = $rental->payment_status === 'paid' && (bool) $rental->rental_paid_at;
  $depositHeld = $rental->deposit_status === 'held' && (bool) $rental->deposit_received_at;
  $canCollectDeposit = $canManage && $verified && in_array($rental->status,['reserved','confirmed']) && $rental->deposit_status === 'not_collected';
  $hasPastPickup = $rental->start_date && $rental->start_date->toDateString() < now('Asia/Manila')->toDateString();
  $periodEnded = $rental->return_date && $rental->return_date->toDateString() < now('Asia/Manila')->toDateString();
@endphp
<div class="sb">
  <div class="sb-backrow"><a href="{{ route('admin.rentals.index') }}">← Back to Smart Booking Desk</a><a href="{{ route('admin.rentals.show',$rental) }}">Advanced details &amp; full audit ↗</a></div>
  <header class="sb-header sb-header-review">
    <div><p class="sb-eyebrow">BOOKING {{ $rental->reference }}</p><h1>{{ $rental->dress?->name ?? 'Dress' }}<span class="sb-accent">.</span></h1><p class="sb-lead">{{ $rental->customer_name }} · {{ $rental->start_date?->format('M j') ?? '—' }} – {{ $rental->return_date?->format('M j, Y') ?? '—' }}</p></div>
    <span class="sb-pill {{ $verified ? 'sb-pill-good':'sb-pill-warn' }}">{{ ucwords(str_replace('_',' ',$rental->status)) }} · {{ $verified ? 'Paid' : 'Unpaid' }}</span>
  </header>
  <section class="sb-review-top">
    <div><span>RENTAL FEE</span><strong>₱{{ number_format((float)$rental->rental_total,2) }}</strong><small>{{ $verified ? 'Verified received' : 'Not verified' }}</small></div>
    <div><span>REFUNDABLE DEPOSIT</span><strong>₱{{ number_format((float)$rental->security_deposit,2) }}</strong><small>{{ $depositHeld ? 'Held / received' : ucwords(str_replace('_',' ',$rental->deposit_status)) }}</small></div>
    <div><span>ASSIGNED DRESS UNIT</span><strong>{{ $rental->dressUnit?->unit_code ?? 'Legacy / unassigned' }}</strong><small>{{ $rental->dress?->size ?? '—' }} / {{ $rental->dress?->color ?? '—' }}</small></div>
  </section>
  @if($hasConflict)
    <div class="sb-warning"><strong>Possible inventory conflict.</strong> Another booking may overlap this physical dress unit or unassigned variant. Review the <a href="{{ route('admin.studio.calendar',['month'=>$rental->start_date?->format('Y-m'),'dress_id'=>$rental->dress_id]) }}">availability calendar</a> before approving.</div>
  @endif
  @if($hasPastPickup && $pendingOffline)
    <div class="sb-warning"><strong>{{ $periodEnded ? 'Rental period already ended.' : 'Requested delivery date already started.' }}</strong> {{ $periodEnded ? 'Arrange a new future-dated booking with the customer; do not approve this expired request.' : 'Check the arrangements directly with the customer before approval. The website cannot confirm that a physical handover already happened.' }}</div>
  @endif

  <div class="sb-review-grid">
    <section class="sb-panel sb-review-panel">
      <div class="sb-panel-top"><div><p class="sb-eyebrow">CUSTOMER &amp; SCHEDULE</p><h2>Everything in one view</h2></div></div>
      <dl class="sb-dl">
        <dt>Customer</dt><dd>{{ $rental->customer_name }}</dd>
        <dt>Phone</dt><dd>{{ $rental->phone ?: '—' }} @if($rental->phone)<a class="sb-text-link" href="tel:{{ preg_replace('/[^+0-9]/','',$rental->phone) }}">Call ↗</a>@endif</dd>
        <dt>GCash</dt><dd>{{ $rental->gcash_number ?: 'Not provided' }}</dd>
        <dt>Delivery address</dt><dd>{{ $rental->delivery_address ?: 'Not provided' }}</dd>
        <dt>Requested courier delivery</dt><dd>{{ $rental->start_date?->format('F j, Y') ?: '—' }}</dd>
        <dt>Return date</dt><dd>{{ $rental->return_date?->format('F j, Y') ?: '—' }}</dd>
        <dt>Notes</dt><dd>{{ $rental->notes ?: 'None' }}</dd>
      </dl>
      <div class="sb-related"><a class="sb-btn sb-btn-light" href="{{ route('admin.studio.calendar',['month'=>$rental->start_date?->format('Y-m'),'dress_id'=>$rental->dress_id]) }}">View dress availability ↗</a><a class="sb-btn sb-btn-light" href="{{ route('admin.studio.deliveries') }}">Handover &amp; returns ↗</a></div>
    </section>

    <div class="sb-guided">
      <section class="sb-panel sb-step-panel {{ $pendingOffline ? 'sb-current':'' }}">
        <div class="sb-step-head"><span class="sb-stepno">01</span><div><p class="sb-eyebrow">BOOKING REVIEW</p><h2>Review the request</h2></div></div>
        @if($review)
          <div class="sb-done"><strong>✓ Reviewed for offline payment</strong><p>This is not a payment confirmation. Customer contact must be made separately.</p></div>
        @elseif($pendingOffline)
          <p class="sb-muted">Check the dates, availability and customer details. Approving only records an internal review; the booking stays Pending and Unpaid.</p>
          @if($canManage && !$hasConflict && !$periodEnded)
            <form method="POST" action="{{ route('admin.rentals.review.approve',$rental) }}" class="sb-form">@csrf
              @if($hasPastPickup)<label class="sb-checkbox"><input type="checkbox" name="confirm_started" value="1" required> I contacted the customer and checked the arrangements for this already-started rental.</label>@endif
              <button class="sb-btn sb-btn-dark sb-full" type="submit">Approve request · Await payment →</button></form>
          @elseif(!$canManage)<p class="sb-muted">Only an owner or manager can approve requests.</p>
          @else<p class="sb-muted">Resolve the date or unit warning above before approval.</p>@endif
        @else
          <p class="sb-muted">This booking is no longer awaiting an initial review.</p>
        @endif
      </section>

      <section class="sb-panel sb-step-panel {{ $pendingOffline ? 'sb-current':'' }}">
        <div class="sb-step-head"><span class="sb-stepno">02</span><div><p class="sb-eyebrow">RENTAL PAYMENT</p><h2>Confirm payment received</h2></div></div>
        @if($verified)
          <div class="sb-done"><strong>✓ Rental payment verified</strong><p>Recorded {{ $rental->rental_paid_at?->format('M j, Y · g:i A') }}. This stage is complete.</p></div>
        @elseif($pendingOffline && $canManage && $review && !$hasConflict && !$periodEnded)
          <p class="sb-muted">Only complete this form AFTER independently confirming the full fee has actually arrived. This form does not charge the customer.</p>
          <form method="POST" action="{{ route('admin.rentals.review.pay',$rental) }}" class="sb-form">@csrf
            <label>GCash transaction ID / cash receipt #<input type="text" name="payment_reference" value="{{ old('payment_reference') }}" placeholder="Enter real payment reference" minlength="3" maxlength="160" required></label>
            <label>Amount actually received (₱)<input type="number" name="payment_amount" step="0.01" min="0.01" value="{{ old('payment_amount',number_format((float)$rental->rental_total,2,'.','')) }}" required></label>
            <label class="sb-checkbox"><input type="checkbox" name="confirmed_received" value="1" required> I personally verified that the complete rental fee was received.</label>
            <button class="sb-btn sb-btn-dark sb-full" type="submit">Record verified payment &amp; reserve →</button>
          </form>
        @else
          <p class="sb-muted">{{ !$canManage ? 'Only an owner or manager may verify payments.' : ($pendingOffline && !$review ? 'First approve the booking request above. Do not record payment until funds have actually arrived.' : 'Payment action is unavailable until any date or inventory issue is resolved.') }}</p>
        @endif
      </section>

      <section class="sb-panel sb-step-panel">
        <div class="sb-step-head"><span class="sb-stepno">03</span><div><p class="sb-eyebrow">SECURITY DEPOSIT</p><h2>Prepare for handover</h2></div></div>
        @if($depositHeld)
          <div class="sb-done"><strong>✓ Deposit received</strong><p>Dress can only be released when all existing safety checks pass.</p></div>
        @elseif($canCollectDeposit)
          <p class="sb-muted">Deposit is separate from the rental fee. Only record money that has actually been received.</p>
          <form method="POST" action="{{ route('admin.rentals.deposit.verify',$rental) }}" class="sb-form">@csrf
            <label>Deposit receipt reference<input type="text" name="deposit_reference" placeholder="Real transfer ID or cash receipt" minlength="3" maxlength="160" required></label>
            <label class="sb-checkbox"><input type="checkbox" name="confirmed_received" value="1" required> I independently verified receipt of ₱{{ number_format((float)$rental->security_deposit,2) }}.</label>
            <button class="sb-btn sb-btn-dark sb-full" type="submit">Record deposit received →</button>
          </form>
        @else<p class="sb-muted">{{ $verified ? 'Manage deposit and handover using the current fulfillment controls.' : 'First verify the rental payment. No handover is allowed while unpaid.' }}</p>@endif
        <div class="sb-related"><a href="{{ route('admin.studio.deliveries') }}" class="sb-text-link">Open deliveries &amp; returns manager ↗</a></div>
      </section>

      <section class="sb-panel sb-step-panel">
        <div class="sb-step-head"><span class="sb-stepno">04</span><div><p class="sb-eyebrow">RETURN &amp; CLOSE</p><h2>Receive, inspect, refund</h2></div></div>
        <p class="sb-muted">Use the existing fulfillment manager to record physical return and inspection. Record a refundable-deposit payout only after it actually happens.</p>
        <div class="sb-related"><a href="{{ route('admin.studio.deliveries') }}" class="sb-btn sb-btn-light">Manage return &amp; inspection ↗</a><a href="{{ route('admin.rentals.show',$rental) }}" class="sb-text-link">Refund &amp; audit details ↗</a></div>
      </section>
    </div>
  </div>

  @if($pendingOffline && $canManage)
    <details class="sb-danger-zone"><summary>Need to reject this booking?</summary><p>Cancellation frees the booked dates under the existing inventory rules. Provide a clear reason. This cannot be undone here.</p>
      <form method="POST" action="{{ route('admin.rentals.review.cancel',$rental) }}" class="sb-form">@csrf
        <label>Reason for cancellation<textarea name="note" rows="2" minlength="6" maxlength="1000" required placeholder="At least 6 characters"></textarea></label>
        <button type="submit" class="sb-btn sb-btn-light">Cancel this reservation</button>
      </form>
    </details>
  @endif
  <section class="sb-panel sb-audit"><div class="sb-panel-top"><div><p class="sb-eyebrow">ACTIVITY</p><h2>Recent admin actions</h2></div><a href="{{ route('admin.rentals.show',$rental) }}" class="sb-text-link">Full history ↗</a></div>
    @forelse($audit as $entry)
      <div class="sb-audit-row"><strong>{{ ucwords(str_replace('_',' ',$entry->action)) }}</strong><span>{{ \Illuminate\Support\Carbon::parse($entry->created_at)->format('M j, Y · g:i A') }}</span></div>
    @empty<p class="sb-muted">No admin actions recorded yet.</p>@endforelse
  </section>
</div>
@endsection
