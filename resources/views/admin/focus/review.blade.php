@extends('layouts.admin-focus')
@section('title','Review '.$rental->reference)
@section('section_label','BOOKING REVIEW')
@section('content')
@php
 $pendingOffline = $rental->status === 'pending' && $rental->payment_status === 'unpaid' && !$rental->rental_paid_at && !$rental->paymongo_checkout_id;
 $verified = $rental->payment_status === 'paid' && (bool)$rental->rental_paid_at;
 $depositHeld = $rental->deposit_status === 'held' && (bool)$rental->deposit_received_at;
 $depositCollected = in_array($rental->deposit_status, ['held', 'partially_refunded', 'refunded'], true) && (bool) $rental->deposit_received_at;
 $canCollect = $canManage && $verified && in_array($rental->status,['reserved','confirmed']) && $rental->deposit_status === 'not_collected';
 $past = $rental->start_date && $rental->start_date->toDateString() < now('Asia/Manila')->toDateString();
 $out = in_array($rental->status, ['picked_up', 'ongoing', 'late'], true);
 $returned = $rental->status === 'returned';
 $refunded = $returned && $rental->deposit_status === 'refunded' && (bool) $rental->deposit_refunded_at;
 $handedOver = $out || $returned;
 $returnCondition = $fulfillment?->return_condition;
@endphp
<div class="neo-pagehead"><div><a class="neo-link" href="{{ route('admin.rentals.index') }}">← All bookings</a><p class="neo-kicker" style="margin-top:15px">BOOKING {{ $rental->reference }}</p><h1 class="neo-title">{{ $rental->dress?->name ?? 'Dress' }}</h1><p class="neo-lead">{{ $rental->customer_name }} · {{ $rental->start_date?->format('M j') }} – {{ $rental->return_date?->format('M j, Y') }}</p></div><span class="neo-pill {{ $verified ? 'good':'' }}">{{ $rental->operationalStatusLabel($fulfillment?->method) }} · {{ $verified ? 'Paid':'Unpaid' }}</span></div>
@if($hasConflict)<div class="neo-alert"><strong>Possible availability conflict.</strong> Check the <a href="{{ route('admin.studio.calendar',['month'=>$rental->start_date?->format('Y-m'),'dress_id'=>$rental->dress_id]) }}">calendar</a> before approving or receiving money.</div>@endif
@if($past && $pendingOffline)<div class="neo-alert"><strong>Requested delivery date already passed.</strong> Contact the customer to make a new booking/date. Do not approve or record payment for the old request.</div>@endif
<div class="neo-review">
<div><section class="neo-card"><div class="neo-cardhead"><div><p class="neo-kicker">BOOKING AT A GLANCE</p><h2>Customer &amp; dress</h2></div></div><dl class="neo-data">
<dt>Customer</dt><dd>{{ $rental->customer_name }}</dd>
<dt>Phone</dt><dd>@if($rental->phone)<a href="tel:{{ preg_replace('/[^0-9+]/','',$rental->phone) }}" class="neo-link">{{ $rental->phone }} ↗</a>@else—@endif</dd>
<dt>GCash</dt><dd>{{ $rental->gcash_number ?: 'Not provided' }}</dd>
<dt>Address</dt><dd>{{ $rental->delivery_address ?: 'Not provided' }}</dd>
<dt>Requested delivery</dt><dd>{{ $rental->start_date?->format('F j, Y') ?? '—' }}</dd>
<dt>Return</dt><dd>{{ $rental->return_date?->format('F j, Y') ?? '—' }}</dd>
<dt>Physical unit</dt><dd>@if($rental->dress_unit_id){{ $rental->dressUnit?->unit_code ?? 'Assigned unit not found — review inventory' }}@elseif($hasPhysicalUnits)<strong>Assignment required</strong> — registered garment units exist for this dress.@else Single garment / legacy stock — no unit records registered.@endif</dd>
<dt>Rental fee</dt><dd><strong>₱{{ number_format((float)$rental->rental_total,2) }}</strong> · {{ $verified ? 'Verified':'Not verified' }}</dd>
<dt>Refundable deposit</dt><dd><strong>₱{{ number_format((float)$rental->security_deposit,2) }}</strong> · {{ $rental->depositStatusLabel() }}</dd>
<dt>Notes</dt><dd>{{ $rental->notes ?: 'None' }}</dd></dl>
<div class="neo-actions" style="margin-top:18px"><a href="{{ route('admin.studio.calendar',['month'=>$rental->start_date?->format('Y-m'),'dress_id'=>$rental->dress_id]) }}" class="neo-btn">Calendar ↗</a><a href="{{ route('admin.rentals.show',$rental) }}" class="neo-btn">Full details ↗</a></div>
</section>
<section class="neo-card" style="margin-top:16px"><div class="neo-cardhead"><div><p class="neo-kicker">PROGRESS</p><h2>Your rental checklist</h2></div></div>
<div class="neo-step"><span class="neo-num">{{ $review || !$pendingOffline ? '✓':'1' }}</span><div><b>Review the request</b><p>{{ $review ? 'Reviewed; waiting for verified offline payment' : 'Check dates, inventory and customer details' }}</p></div></div>
<div class="neo-step"><span class="neo-num">{{ $verified ? '✓':'2' }}</span><div><b>Verify rental payment</b><p>{{ $verified ? 'Actual payment recorded' : 'Confirm payment received only after checking actual funds. Approval alone is not Paid.' }}</p></div></div>
<div class="neo-step"><span class="neo-num">{{ $depositCollected ? '✓':'3' }}</span><div><b>Collect refundable deposit</b><p>Collect deposit separately before releasing the dress.</p></div></div>
<div class="neo-step"><span class="neo-num">{{ $handedOver ? '✓':'4' }}</span><div><b>Courier dispatch</b><p>{{ $handedOver ? 'Dress release recorded' : 'Record courier dispatch after funds are verified.' }}</p></div></div>
<div class="neo-step"><span class="neo-num">{{ $returned ? '✓':'5' }}</span><div><b>Return &amp; inspect</b><p>{{ $returned ? 'Dress returned; inspection recorded' : 'Confirm the physical dress is back and choose its condition.' }}</p></div></div>
<div class="neo-step"><span class="neo-num">{{ $refunded ? '✓':'6' }}</span><div><b>Refund &amp; close</b><p>{{ $refunded ? 'Refund recorded; financial workflow closed' : 'Record the refund only after the customer has actually received the money.' }}</p></div></div></section>
</div>
<div>
<section class="neo-card neo-primary-task"><p class="neo-kicker">YOUR NEXT ACTION</p>
@if($rental->status === 'cancelled')<h2>Booking cancelled</h2><div class="neo-note">No payment or handover should be recorded. Keep this booking for history only.</div>
@elseif($returned && $refunded)
<h2>Rental completed</h2>
<div class="neo-success"><strong>Dress returned, inspected, and full deposit refund recorded.</strong> No further payment action is required.</div>
<p class="neo-muted">Refund recorded {{ $rental->deposit_refunded_at ? \Illuminate\Support\Carbon::parse($rental->deposit_refunded_at)->format('M j, Y g:i A') : '—' }}. This records an offline refund; the website does not send money.</p>
<a class="neo-btn" href="{{ route('admin.rentals.show', $rental) }}">View receipt &amp; audit log ↗</a>
@elseif($returned && $rental->deposit_status === 'held')
<h2>Return received. Process deposit refund</h2>
<p class="neo-muted">{{ $fulfillment?->returned_at ? 'Return recorded '.\Illuminate\Support\Carbon::parse($fulfillment->returned_at)->format('M j, Y g:i A') : 'Return recorded' }}. Condition: <strong>{{ ucfirst($returnCondition ?: 'not recorded') }}</strong>. Refundable deposit held: <strong>₱{{ number_format((float)$rental->security_deposit,2) }}</strong>.</p>
@if($returnCondition && $returnCondition !== 'ready')<div class="neo-alert">Inspection recorded: {{ $returnCondition }}. Review the dress condition, deductions, or any customer agreement before issuing a full refund. This form does not deduct anything.</div>@endif
@if($canManage && (!$fulfillment?->returned_at || !$returnCondition) && auth()->user()->borrow_role !== 'owner')
<div class="neo-alert">This legacy return has no inspection record. Ask the studio owner to verify the physical return before recording a full refund.</div>
@elseif($canManage)
<form method="POST" action="{{ route('admin.rentals.deposit.refund', $rental) }}" class="neo-form">@csrf
<input type="hidden" name="from_smart_booking" value="1">
<label>Refund method<select name="refund_method" required>
<option value="cash" @selected(old('refund_method', 'cash') === 'cash')>Cash — manually refunded (verified)</option>
<option value="gcash" @selected(old('refund_method') === 'gcash')>GCash — manual transfer</option>
<option value="bank_transfer" @selected(old('refund_method') === 'bank_transfer')>Bank transfer — manual</option>
</select></label>
<label>Refund reference / receipt ID <small>(optional for cash, required for transfers)</small><input name="refund_reference" minlength="3" maxlength="160" value="{{ old('refund_reference') }}" placeholder="Cash receipt (optional) or actual transfer ID"></label>
<p class="neo-muted">This records a <strong>full refund of ₱{{ number_format((float)$rental->security_deposit,2) }}</strong>. It does not transfer funds, calculate deductions, or process a partial refund.</p>
@if(!$fulfillment?->returned_at || !$returnCondition)<div class="neo-alert">Legacy record: the returned booking has no inspection details. Only the owner can reconcile this after personally confirming the garment is back and inspecting it.</div><label class="neo-check"><input type="checkbox" name="confirmed_legacy_inspection" value="1" required> I am the owner and personally verified the actual return and inspection of this legacy dress.</label>@endif
@if($returnCondition && $returnCondition !== 'ready')<label class="neo-check"><input type="checkbox" name="confirmed_condition_reviewed" value="1" required> I reviewed the cleaning/repair condition and am intentionally recording a full refund.</label>@endif
<label class="neo-check"><input type="checkbox" name="confirmed_refunded" value="1" required> I personally verified that the full refundable deposit was actually returned to the customer.</label>
<button type="submit" class="neo-btn primary" style="width:100%">Record completed refund &amp; close →</button>
</form>
@else<div class="neo-note">Only an owner or manager can record the actual deposit refund.</div>@endif
@elseif($returned)
<h2>Return recorded — settlement needs review</h2>
<div class="neo-alert">Deposit status: {{ $rental->depositStatusLabel() }}. Do not record a second refund. Review the deposit history and settle any exceptions with the customer.</div>
<a href="{{ route('admin.rentals.show',$rental) }}" class="neo-btn">Review financial details ↗</a>
@elseif($pendingOffline && !$review)
<h2>Review this booking</h2><p class="neo-muted">Approve the request to arrange offline payment. This does NOT mark it Paid or Confirmed.</p>
@if($canManage && !$hasConflict && !$past)<form method="POST" action="{{ route('admin.rentals.review.approve',$rental) }}" class="neo-form">@csrf<button type="submit" class="neo-btn primary" style="width:100%;margin-top:14px">Approve request · Await payment →</button></form>@else<div class="neo-alert">{{ !$canManage ? 'Only an owner or manager can approve requests.' : 'Resolve the date or stock conflict before approval.' }}</div>@endif
@elseif($pendingOffline && !$verified)
<h2>Confirm payment received</h2><p class="neo-muted">Choose how the studio actually received payment. For Cash, the reference is optional and an internal receipt is generated when left blank. GCash/bank transfer references remain required. No payment is charged by this website.</p>
@if($canManage && !$hasConflict && !$past)
<form method="POST" action="{{ route('admin.rentals.review.pay',$rental) }}" class="neo-form">@csrf
<label>Payment method<select name="payment_method" required><option value="cash" {{ old('payment_method','cash')==='cash'?'selected':'' }}>Cash — arranged with customer</option><option value="gcash" {{ old('payment_method')==='gcash'?'selected':'' }}>GCash — manual transfer</option><option value="bank_transfer" {{ old('payment_method')==='bank_transfer'?'selected':'' }}>Bank transfer — manual</option></select></label>
<label>Payment reference / receipt ID <small>(optional for cash, required for transfers)</small><input name="payment_reference" minlength="3" maxlength="160" value="{{ old('payment_reference') }}" placeholder="Cash receipt (optional) or transfer ID"></label>
<label>Amount actually received (₱)<input type="number" name="payment_amount" step="0.01" min="0.01" required value="{{ old('payment_amount',number_format((float)$rental->rental_total,2,'.','')) }}"></label>
<label class="neo-check"><input type="checkbox" name="confirmed_received" value="1" required> I confirmed the full amount was actually received using the selected method.</label>
<button class="neo-btn primary" type="submit" style="width:100%">Record verified payment &amp; reserve →</button></form>
@else<div class="neo-alert">Only owner/manager may verify payment and only after resolving date/stock issues.</div>@endif
@elseif($canCollect)
<h2>Collect refundable deposit</h2><p class="neo-muted">Rental is paid. Before courier dispatch, separately verify the security deposit.</p>
<form method="POST" action="{{ route('admin.rentals.deposit.verify',$rental) }}" class="neo-form">@csrf<input type="hidden" name="from_smart_booking" value="1">
<label>Deposit payment method<select name="deposit_method" required><option value="cash" {{ old('deposit_method','cash')==='cash'?'selected':'' }}>Cash — arranged with customer</option><option value="gcash" {{ old('deposit_method')==='gcash'?'selected':'' }}>GCash — manual transfer</option><option value="bank_transfer" {{ old('deposit_method')==='bank_transfer'?'selected':'' }}>Bank transfer — manual</option></select></label><label>Deposit reference / receipt ID <small>(optional for cash)</small><input name="deposit_reference" minlength="3" maxlength="160" value="{{ old('deposit_reference') }}" placeholder="Optional cash receipt or actual transfer ID"></label><label class="neo-check"><input type="checkbox" name="confirmed_received" value="1" required> I independently verified this deposit was received.</label><button class="neo-btn primary" type="submit" style="width:100%">Record deposit received →</button></form>
@elseif($verified && in_array($rental->status,['reserved','confirmed']))
<h2>Dispatch the dress</h2>
<p class="neo-muted">The rental payment is verified. Release to the courier only after the refundable deposit is received and verified.</p>
@if(!$depositHeld)
<div class="neo-alert">Deposit is not verified. The dress cannot be released yet. Open the financial details if this booking needs reconciliation.</div>
<a class="neo-btn" href="{{ route('admin.rentals.show',$rental) }}">Review deposit record ↗</a>
@elseif(!$canManage)
<div class="neo-note">Owner/manager approval is required for handover.</div>
@else
@if(!$rental->dress_unit_id && $hasPhysicalUnits)
<div class="neo-alert"><strong>Assign a physical garment before handover.</strong> This is a legacy/unassigned booking, but this dress now has registered inventory units. Choose the actual ready unit below.</div>
@if($assignableUnits->isNotEmpty())
<form method="POST" action="{{ route('admin.rentals.review.assign-unit', $rental) }}" class="neo-form">@csrf
<label>Physical dress unit<select name="unit_id" required><option value="">Select actual garment</option>@foreach($assignableUnits as $unit)<option value="{{ $unit->id }}" @selected(old('unit_id') == $unit->id)>{{ $unit->unit_code }}</option>@endforeach</select></label>
<button type="submit" class="neo-btn primary" style="width:100%">Assign physical unit →</button>
</form>
@else<div class="neo-note">No ready, active units found. Open <a href="{{ route('admin.studio.units') }}">Physical Inventory</a> and inspect the garment before proceeding.</div>@endif
@else
@if(!$rental->dress_unit_id)<div class="neo-note">Single-garment legacy inventory: no physical unit records exist yet. Confirm the actual gown before courier dispatch. For future rentals, register its physical unit in Dresses &amp; stock.</div>@endif
<form method="POST" action="{{ route('admin.studio.fulfillment.dispatch',$rental) }}" class="neo-form">@csrf
<input type="hidden" name="method" value="delivery"><p class="neo-note"><strong>Courier delivery only.</strong> No customer studio pickup is available.</p>
<label>Courier name <small>(optional)</small><input name="courier" maxlength="120" placeholder="For delivery only"></label>
<label>Tracking number <small>(optional)</small><input name="tracking_number" maxlength="120"></label>
<label class="neo-check"><input type="checkbox" name="confirm_release" value="1" required> I verified both payments and the dress was actually handed to the courier.</label>
<button type="submit" class="neo-btn primary" style="width:100%">Record handover to courier →</button>
</form>
@endif
@endif
@elseif($out)
@if($rental->status === 'picked_up')
<h2>Confirm customer received the dress</h2>
<p class="neo-muted">Release is recorded. Confirm actual courier delivery. If the dress was already returned, use the return form below instead.</p>
@if($canManage && $fulfillment?->dispatched_at)
<form method="POST" action="{{ route('admin.studio.fulfillment.deliver',$rental) }}" class="neo-form">@csrf
<button type="submit" class="neo-btn primary" style="width:100%">Confirm courier delivered →</button>
</form>
@elseif(!$canManage)<p class="neo-note">Owner/manager access is required.</p>
@else<div class="neo-alert">No dispatch log for this legacy booking. Use the fulfillment manager to resolve it.</div>@endif
@else
<h2>Record dress return &amp; inspection</h2>
<p class="neo-muted">Record only when the physical dress has been returned and inspected. Cleaning/repair conditions will keep an assigned dress unit unavailable.</p>
@endif
@if($canManage)
@if($rental->status === 'picked_up')<details class="neo-advanced"><summary>Dress has already returned? Record inspection</summary>@endif
<form method="POST" action="{{ route('admin.studio.fulfillment.return',$rental) }}" class="neo-form">@csrf
<label>Condition after inspection<select name="return_condition" required>
<option value="ready" @selected(old('return_condition') === 'ready')>Ready / clean</option>
<option value="cleaning" @selected(old('return_condition') === 'cleaning')>Needs cleaning</option>
<option value="repair" @selected(old('return_condition') === 'repair')>Needs repair</option>
</select></label>
<label>Return inspection notes <small>(optional)</small><textarea name="return_notes" maxlength="1000" rows="3" placeholder="Describe any stains, repairs or missing items">{{ old('return_notes') }}</textarea></label>
<label class="neo-check"><input type="checkbox" name="inspected" value="1" required> I confirm that the physical dress was returned and inspected.</label>
<button type="submit" class="neo-btn primary" style="width:100%">Record return &amp; inspection →</button>
</form>
@if($rental->status === 'picked_up')</details>@endif
@else<div class="neo-note">Owner/manager access is required to record a return.</div>@endif
@else<h2>Review booking status</h2><p class="neo-muted">This booking requires checking its details before further action.</p><a class="neo-btn" href="{{ route('admin.rentals.show',$rental) }}">View advanced details ↗</a>@endif
</section>
<details class="neo-card neo-advanced"><summary>Other actions &amp; advanced details</summary><div>
@if($pendingOffline && $canManage)<p class="neo-kicker">REJECT BOOKING</p><p class="neo-muted">Only cancel a request with a documented reason.</p><form method="POST" action="{{ route('admin.rentals.review.cancel',$rental) }}" class="neo-form">@csrf<label>Cancellation reason<textarea name="note" minlength="6" maxlength="1000" rows="3" required placeholder="Explain why the booking cannot proceed"></textarea></label><button class="neo-btn" type="submit">Cancel reservation</button></form>@endif
<div class="neo-actions" style="margin-top:16px"><a class="neo-btn" href="{{ route('admin.rentals.show',$rental) }}">Payment &amp; deposit history ↗</a><a class="neo-btn" href="{{ route('admin.studio.deliveries') }}">Fulfillment manager ↗</a></div>
</div></details>
<section class="neo-card" style="margin-top:16px"><p class="neo-kicker">ACTIVITY LOG</p><h2 style="margin-bottom:10px">Recent admin actions</h2>@forelse($audit as $entry)<div class="neo-step"><div><b>{{ ucwords(str_replace('_',' ',$entry->action)) }}</b><p>{{ \Illuminate\Support\Carbon::parse($entry->created_at)->format('M j, Y g:i A') }}</p></div></div>@empty<p class="neo-muted">No admin activity recorded for this booking.</p>@endforelse</section>
</div></div>
<div class="neo-note" style="margin-top:18px">Security: approving a request never records a payment. All payment, deposit, cancellation, inventory and handover checks still run through the existing protected Laravel controllers.</div>
@endsection
