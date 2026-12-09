@extends('layouts.admin')
@section('title', 'Rental Extensions')
@section('section_label', 'EXTENSION REQUESTS')
@section('content')
<link rel="stylesheet" href="{{ asset('css/the-borrow-phase6-complete.css') }}?v=1">
<div class="studio-heading"><div><p class="eyebrow">PHASE 6 / RENTAL EXTENSIONS</p><h1>Extension requests</h1>
<p>Requests do not reserve extra dates. Before collecting payment, check availability. Only verify payments actually received; approval updates the rental and Google Sheets.</p></div></div>
@forelse($requests as $ext)
<section class="studio-panel studio-margin tbs-admin-extension">
  <div class="panel-head"><h2><a href="{{ route('admin.rentals.show', $ext->rental_id) }}">{{ $ext->reference }} · {{ $ext->dress_name }}</a></h2><strong>{{ ucfirst($ext->status) }}</strong></div>
  <p>{{ $ext->customer_name }} · {{ ucfirst(str_replace('_',' ',$ext->rental_status)) }} · <a href="{{ route('admin.studio.calendar', ['month' => substr($ext->requested_return_date, 0, 7), 'dress_id' => $ext->dress_id]) }}">Check calendar ↗</a></p>
  <dl><dt>Original return</dt><dd>{{ $ext->original_return_date }}</dd><dt>Requested return</dt><dd>{{ $ext->requested_return_date }}</dd>
  <dt>Additional days</dt><dd>{{ $ext->extra_days }}</dd><dt>Additional fee</dt><dd>₱{{ number_format((float) $ext->extra_fee, 2) }}</dd></dl>
  @if($ext->status === 'pending')
    @if(in_array(auth()->user()->borrow_role, ['owner','manager']))
      <div class="tbs-admin-extension-actions">
        <form method="POST" action="{{ route('admin.studio.extensions.approve', $ext->id) }}">
          @csrf
          <h3>Approve after verifying payment</h3>
          <p>System rechecks overlapping dates at approval. Do not record an unreceived payment.</p>
          <label class="field">PAYMENT METHOD
            <select name="payment_method" required>
              <option value="cash" @selected(old('payment_method', 'cash') === 'cash')>Cash — arranged manually</option>
              <option value="gcash" @selected(old('payment_method') === 'gcash')>GCash — manual transfer</option>
              <option value="bank_transfer" @selected(old('payment_method') === 'bank_transfer')>Bank transfer — manual</option>
            </select>
          </label>
          <label class="field">PAYMENT REFERENCE / RECEIPT ID
            <input name="payment_reference" maxlength="160" minlength="3" value="{{ old('payment_reference') }}" placeholder="Optional for cash; required for transfers">
          </label>
          <p>For cash payments, a receipt number is generated if this field is empty. For manual transfers, enter the real transaction reference.</p>
          <label class="field">AMOUNT RECEIVED (PHP)<input name="payment_amount" type="number" step="0.01" min="0.01" required placeholder="{{ number_format((float)$ext->extra_fee, 2, '.', '') }}"></label>
          <label class="checkline"><input type="checkbox" name="confirmed_received" value="1" required> I verified that this extension fee was actually received.</label>
          <button class="button-primary" type="submit">VERIFY &amp; APPROVE ↗</button>
        </form>
        <form method="POST" action="{{ route('admin.studio.extensions.reject', $ext->id) }}">
          @csrf
          <h3>Decline request</h3>
          <label class="field">REASON (REQUIRED)<textarea name="note" rows="3" minlength="6" maxlength="1000" required placeholder="Date conflict or other reason"></textarea></label>
          <button class="button-outline" type="submit">REJECT EXTENSION</button>
        </form>
      </div>
    @else<p>Only an owner or manager can approve or reject this request.</p>@endif
  @elseif($ext->status === 'approved')
    <p>Recorded payment: {{ $ext->payment_reference }} · Approved {{ $ext->reviewed_at }}</p>
  @else<p>Decision: {{ $ext->review_note ?? 'Declined' }}</p>@endif
</section>
@empty
<section class="studio-panel studio-margin"><p class="studio-ok">No extension requests yet.</p></section>
@endforelse
<div class="studio-margin">{{ $requests->links() }}</div>
@endsection
