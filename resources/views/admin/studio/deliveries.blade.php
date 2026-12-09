@extends('layouts.admin-focus')
@section('title','Deliveries & returns')
@section('section_label','FULFILLMENT')
@section('content')
<div class="studio-heading"><div><p class="eyebrow">ORDER FULFILLMENT</p><h1>Deliveries & returns</h1><p>Payment and refundable deposit must both be verified before a dress can be released.</p></div></div>
<p class="studio-note">These buttons record actual offline handover, shipping, delivery and inspection events. They do not book couriers, charge customers, or issue refunds.</p>
@forelse($rentals as $r)
@php $f=$fulfillments->get($r->id); $mayRelease=in_array($r->status,['reserved','confirmed']) && $r->payment_status==='paid' && $r->rental_paid_at && $r->deposit_status==='held' && $r->deposit_received_at; @endphp
<section class="studio-panel studio-fulfillment"><div class="panel-head"><div><h2>{{ $r->dress?->name ?? 'Dress' }} · {{ $r->reference }}</h2><p>{{ $r->customer_name }} · {{ $r->start_date?->format('M j') }} – {{ $r->return_date?->format('M j, Y') }}</p></div><span class="studio-pill">{{ $r->operationalStatusLabel() }}</span></div>
<div class="studio-two-column"><div><p><strong>Physical unit:</strong> {{ $r->dressUnit?->unit_code ?? 'Legacy booking (not assigned)' }}</p><p><strong>Payment:</strong> {{ ucfirst($r->payment_status ?? 'unknown') }} · <strong>Deposit:</strong> {{ $r->depositStatusLabel() }}</p><p><strong>Courier:</strong> {{ $f->courier ?? 'Not recorded' }} · <strong>Tracking:</strong> {{ $f->tracking_number ?? '—' }}</p><p><strong>Return condition:</strong> {{ $f->return_condition ?? 'Awaiting inspection' }}</p><a href="{{ route('admin.rentals.show',$r) }}">Full booking details ↗</a></div><div>
@if(in_array(auth()->user()->borrow_role,['owner','manager']))
@if($mayRelease)
<form method="POST" action="{{ route('admin.studio.fulfillment.dispatch',$r) }}" class="studio-mini-form">@csrf<input type="hidden" name="method" value="delivery"><p class="studio-muted">Courier delivery only — no studio pickup is offered.</p><label>Courier (optional)<input name="courier" maxlength="120"></label><label>Tracking number (optional)<input name="tracking_number" maxlength="120"></label><label class="studio-check"><input type="checkbox" name="confirm_release" value="1" required> I verified payment and deposit and handed the dress to the courier.</label><button class="button-primary">Record dispatch / handover</button></form>
@elseif($r->status==='picked_up')
@if($f?->dispatched_at)
<form method="POST" action="{{ route('admin.studio.fulfillment.deliver',$r) }}">@csrf<button class="button-primary">Confirm courier delivered</button></form>
@else
<p class="studio-muted">Legacy record: no courier dispatch log exists, so delivery cannot be confirmed here.</p>
@endif
<p class="studio-muted">If the dress was already returned, record its inspection below instead.</p>
@endif
@if(in_array($r->status,['picked_up','ongoing','late']))
<form method="POST" action="{{ route('admin.studio.fulfillment.return',$r) }}" class="studio-mini-form">@csrf<label>Condition after inspection<select name="return_condition" required><option value="ready">Ready / clean</option><option value="cleaning">Needs cleaning</option><option value="repair">Needs repair</option></select></label><label>Inspection notes<textarea name="return_notes" rows="2" maxlength="1000"></textarea></label><label class="studio-check"><input type="checkbox" value="1" name="inspected" required> Dress physically returned and inspected</label><button class="button-primary">Record returned dress</button></form>
@elseif(!$mayRelease && !in_array($r->status,['picked_up','ongoing','late']))
<p class="studio-muted">No fulfillment action available at this stage.</p>
@endif
@else<p class="studio-muted">View-only access for staff.</p>@endif
</div></div></section>
@empty<div class="studio-panel">No active or historical fulfillment records.</div>@endforelse
<div class="admin-pager">{{ $rentals->links() }}</div>
@endsection
