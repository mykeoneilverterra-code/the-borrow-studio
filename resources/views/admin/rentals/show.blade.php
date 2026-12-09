@extends('layouts.admin-focus')
@section('title','Booking '.$rental->reference)
@section('section_label','RESERVATION DETAILS')
@section('content')
<link rel="stylesheet" href="{{ asset('css/the-borrow-phase6-complete.css') }}?v=1">
<div class="admin-heading detail-heading"><div><a class="admin-back" href="{{ route('admin.rentals.index') }}">← BACK TO RESERVATIONS</a><span class="mini-label">THE RESERVATION JOURNAL</span><h1>{{ $rental->reference }}</h1><p class="muted">Booking details, payment tracking, and administrative actions.</p></div><span class="status-tag status-{{ str_replace('_','-',$rental->status) }}"><span class="status-dot"></span>{{ ucwords(str_replace('_',' ',$rental->status)) }}</span></div>
@if(in_array($rental->status,['reserved','confirmed']) && ($rental->payment_status!=='paid' || !$rental->rental_paid_at))
<div class="studio-note"><strong>Payment integrity warning:</strong> This booking is marked Reserved but does not have a verified rental payment. Do not release or dispatch. Review the payment evidence before recording it.</div>
@endif
<div class="studio-note"><strong>Need to manage this booking?</strong> Use the <a href="{{ route('admin.rentals.review', $rental) }}">guided Smart Booking workflow →</a> for the next safe action. The forms below are advanced records and exceptions.</div>
<div class="studio-tabbar"><a href="{{ route('admin.studio.extensions') }}">Extension requests ↗</a><a href="{{ route('admin.studio.notifications') }}">Action center ↗</a><a href="{{ route('admin.studio.payments') }}">View all payments ↗</a><a href="{{ route('admin.studio.deliveries') }}">Delivery & return manager ↗</a><a href="{{ route('admin.studio.calendar',['month'=>$rental->start_date->format('Y-m'),'dress_id'=>$rental->dress_id]) }}">Availability calendar ↗</a></div>
<div class="detail-grid">
  <section class="detail-card"><div class="card-heading"><span class="mini-label">01 / RESERVATION DETAILS</span><svg class="card-icon"><use href="#tbs-calendar"/></svg></div><h2>Customer & dress</h2>
    <dl class="detail-list">
      <dt>Dress</dt><dd>{{ $rental->dress?->name ?? 'Missing dress' }} <span class="detail-subtle">{{ $rental->dress?->size ?? '' }} / {{ $rental->dress?->color ?? '' }}</span></dd>
      <dt>Physical unit</dt><dd>{{ $rental->dressUnit?->unit_code ?? 'Legacy booking / not assigned' }}</dd>
      <dt>Customer name</dt><dd>{{ $rental->customer_name }}</dd>
      <dt>Phone</dt><dd>{{ $rental->phone ?? '—' }}</dd>
      <dt>GCash number</dt><dd>{{ $rental->gcash_number ?? '—' }}</dd>
      <dt>Delivery address</dt><dd>{{ $rental->delivery_address ?: 'Not on file' }}</dd>
      <dt>Pick-up / delivery</dt><dd>{{ $rental->start_date?->format('M d, Y') ?? '—' }}</dd>
      <dt>Return</dt><dd>{{ $rental->return_date?->format('M d, Y') ?? '—' }}</dd>
      <dt>Previous gateway checkout</dt><dd>{{ $rental->paymongo_checkout_id ?: 'None — offline reservation' }}</dd>
    </dl>
  </section>
  <section class="detail-card"><div class="card-heading"><span class="mini-label">02 / PAYMENT OVERVIEW</span><svg class="card-icon"><use href="#tbs-wallet"/></svg></div><h2>Payment & security</h2>
    <dl class="detail-list">
      <dt>Rental fee</dt><dd class="amount-cell">₱{{ number_format((float)$rental->rental_total,2) }}</dd>
      <dt>Refundable deposit</dt><dd class="amount-cell">₱{{ number_format((float)$rental->security_deposit,2) }}</dd>
      <dt>Total across payments</dt><dd><strong class="amount-cell">₱{{ number_format((float)$rental->rental_total + (float)$rental->security_deposit,2) }}</strong></dd>
      <dt>Rental payment</dt><dd><span class="status-tag status-{{ str_replace('_','-',$rental->payment_status ?? 'unknown') }}">{{ ucwords(str_replace('_',' ',$rental->payment_status ?? 'unknown')) }}</span></dd>
      <dt>Payment verified</dt><dd>{{ $rental->rental_paid_at?->format('M d, Y g:i A') ?? 'Not verified' }}</dd>
      <dt>Deposit status</dt><dd><span class="status-tag status-{{ str_replace('_','-',$rental->deposit_status ?? 'unknown') }}">{{ ucwords(str_replace('_',' ',$rental->deposit_status ?? 'unknown')) }}</span></dd>
      <dt>Deposit received</dt><dd>{{ $rental->deposit_received_at ? \Illuminate\Support\Carbon::parse($rental->deposit_received_at)->format('M d, Y g:i A') : 'Not recorded' }}</dd>
      <dt>Deposit refunded</dt><dd>{{ $rental->deposit_refunded_at ? \Illuminate\Support\Carbon::parse($rental->deposit_refunded_at)->format('M d, Y g:i A') : 'Not recorded' }}</dd>
    </dl>
  </section>
</div>
<div class="section-bar manage-section-heading"><div><span class="mini-label">STUDIO OPERATIONS</span><h2>Manage this booking<span class="accent-dot">.</span></h2></div></div>
<div class="management-grid">
  <section class="manage-card"><span class="mini-label">03 / BOOKING STATUS</span><h2>Update reservation</h2>
    <p class="muted small">Confirm, flag late, or cancel here. Use <a href="{{ route('admin.studio.deliveries') }}">Deliveries &amp; returns</a> to record physical handover, delivery and inspection. New Pending bookings can be verified from the payment form below only after funds actually arrive.</p>
    @if(!in_array(auth()->user()->borrow_role, ['owner','manager']))
      <p class="helper-note">View-only: only an owner or manager can update reservation status.</p>
    @elseif(count($allowed))
      <form method="POST" action="{{ route('admin.rentals.status',$rental) }}">@csrf @method('PATCH')
        <label class="field">NEXT BOOKING STATUS<select name="status" required><option value="">Select next status</option>@foreach($allowed as $st)<option value="{{ $st }}">{{ ucwords(str_replace('_',' ',$st)) }}</option>@endforeach</select></label>
        <label class="field">NOTE / CANCELLATION REASON<textarea name="note" rows="3" maxlength="1000" placeholder="Required when cancelling">{{ old('note') }}</textarea></label>
        <button class="button-primary full" type="submit">SAVE BOOKING STATUS <span>↗</span></button>
      </form>
    @else<p class="helper-note">No further manual status changes are available at this stage. Pending offline reservations can be paid and reserved below after verifying funds.</p>@endif
  </section>
  @if($rental->status === 'pending' && $rental->payment_status === 'unpaid' && !$rental->rental_paid_at && !$rental->paymongo_checkout_id)
  <section class="manage-card"><span class="mini-label">OFFLINE PAYMENT VERIFICATION</span><h2>Confirm rental-fee receipt</h2>
    <p class="muted small">The website does not charge customers. Only record payment after independently confirming the <strong>full ₱{{ number_format((float) $rental->rental_total, 2) }}</strong> was received. Choose the payment method below. For Cash, the receipt ID is optional and can be generated internally. For GCash or bank transfers, enter the actual transaction reference. The verified receipt is recorded in the audit log.</p>
    @if(!in_array(auth()->user()->borrow_role, ['owner','manager']))
      <p class="helper-note">View-only: only an owner or manager can record verified offline payments.</p>
    @else
      <form method="POST" action="{{ route('admin.rentals.payment.verify', $rental) }}">@csrf
        <label class="field">PAYMENT METHOD
          <select name="payment_method" required data-reference-method="rental-payment-reference">
            <option value="cash" @selected(old('payment_method', 'cash') === 'cash')>Cash — arranged manually</option>
            <option value="gcash" @selected(old('payment_method') === 'gcash')>GCash — manual transfer</option>
            <option value="bank_transfer" @selected(old('payment_method') === 'bank_transfer')>Bank transfer — manual</option>
          </select>
        </label>
        <label class="field">PAYMENT REFERENCE / RECEIPT ID
          <input id="rental-payment-reference" name="payment_reference" value="{{ old('payment_reference') }}" minlength="3" maxlength="160" placeholder="Optional for Cash; required for manual transfers">
        </label>
        <p class="helper-note">Cash: leave reference blank for an internal receipt. Transfers: enter the actual transaction ID. This form does not collect payments.</p>
        <label class="field">AMOUNT ACTUALLY RECEIVED (PHP)<input name="payment_amount" type="number" step="0.01" min="0.01" value="{{ old('payment_amount', number_format((float) $rental->rental_total, 2, '.', '')) }}" required placeholder="{{ number_format((float) $rental->rental_total, 2, '.', '') }}"></label>
        <label class="checkline"><input type="checkbox" name="confirmed_received" value="1" required> I independently verified the full rental-fee payment actually arrived.</label>
        <button class="button-primary full" type="submit">RECORD VERIFIED RENTAL PAYMENT <span>↗</span></button>
      </form>
    @endif
  </section>
  @endif
  <section class="manage-card"><span class="mini-label">04 / SECURITY DEPOSIT</span><h2>Receipt & refund</h2>
    <p class="muted small">₱{{ number_format((float)$rental->security_deposit,2) }} is separate from the rental fee. Record only funds you actually received or refunded.</p>
    @if(!in_array(auth()->user()->borrow_role, ['owner','manager']))
      <p class="helper-note">View-only: deposit actions require an owner or manager.</p>
    @elseif($rental->deposit_status === 'not_collected' && in_array($rental->status,['reserved','confirmed']) && $rental->payment_status === 'paid' && $rental->rental_paid_at)
      <form method="POST" action="{{ route('admin.rentals.deposit.verify',$rental) }}">@csrf
        <label class="field">DEPOSIT PAYMENT METHOD
          <select name="deposit_method" required data-reference-method="deposit-payment-reference">
            <option value="cash" @selected(old('deposit_method', 'cash') === 'cash')>Cash — arranged manually</option>
            <option value="gcash" @selected(old('deposit_method') === 'gcash')>GCash — manual transfer</option>
            <option value="bank_transfer" @selected(old('deposit_method') === 'bank_transfer')>Bank transfer — manual</option>
          </select>
        </label>
        <label class="field">DEPOSIT REFERENCE / RECEIPT ID
          <input id="deposit-payment-reference" name="deposit_reference" value="{{ old('deposit_reference') }}" minlength="3" maxlength="160" placeholder="Optional for Cash; required for manual transfers">
        </label>
        <label class="checkline"><input type="checkbox" name="confirmed_received" value="1" required> I independently verified that the full deposit was received.</label>
        <button type="submit" class="button-primary full">RECORD DEPOSIT RECEIVED <span>↗</span></button>
      </form>
    @elseif($rental->status === 'returned' && $rental->deposit_status === 'held')
      <p class="helper-note">Deposit refunds, return inspections, and legacy records are handled in the guided booking flow so the correct verification steps cannot be skipped.</p>
      <a class="button-primary full" href="{{ route('admin.rentals.review', $rental) }}">REVIEW &amp; RECORD ACTUAL REFUND ↗</a>
    @else<p class="helper-note">Deposit action is unavailable at this stage. This form documents verified offline transfers; it does not charge or refund money.</p>@endif
  </section>
</div>
<div class="sync-toolbar"><div><span class="mini-label">GOOGLE SHEETS</span><h3>Keep your records in sync.</h3><p class="muted small">Re-send the current MySQL record to its monthly tab using the existing booking reference.</p></div><form method="POST" action="{{ route('admin.studio.sync',$rental) }}">@csrf<button type="submit" class="button-outline">RETRY SHEETS SYNC <span>↗</span></button></form></div>
<div class="studio-note"><strong>Extension requests:</strong> Customers can request extra rental days using <a href="{{ route('booking.track') }}">Track Booking</a>. Review and verify requests in <a href="{{ route('admin.studio.extensions') }}">Extension Requests</a>. Extra days are not reserved until approval.</div>
<div class="section-bar"><div><span class="mini-label">ACCOUNTABILITY</span><h2>Admin activity<span class="accent-dot">.</span></h2></div></div>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>DATE & TIME</th><th>ACTION</th><th>BEFORE</th><th>AFTER</th><th>TRANSACTION REFERENCE</th></tr></thead><tbody>
@forelse($audit as $entry)
<tr><td>{{ \Illuminate\Support\Carbon::parse($entry->created_at)->format('M d, Y · g:i A') }}</td><td>{{ str_replace('_',' ',$entry->action) }}</td><td>{{ $entry->before_value ?? '—' }}</td><td>{{ $entry->after_value ?? '—' }}</td><td>{{ $entry->external_reference ?? '—' }}</td></tr>
@empty<tr><td colspan="5" class="empty-state">No administrator changes recorded yet.</td></tr>@endforelse
</tbody></table></div>
<script>
// Only Cash receipts may omit external transaction IDs. Backend validation remains authoritative.
(function () {
  function refreshReferenceRequirement(methodSelect) {
    const input = document.getElementById(methodSelect.dataset.referenceMethod);
    if (input) input.required = methodSelect.value !== 'cash';
  }
  document.querySelectorAll('[data-reference-method]').forEach(function (select) {
    refreshReferenceRequirement(select);
    select.addEventListener('change', function () { refreshReferenceRequirement(select); });
  });
})();
</script>
@endsection
