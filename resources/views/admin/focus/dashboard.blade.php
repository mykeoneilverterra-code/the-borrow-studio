@extends('layouts.admin-focus')
@section('title','Today')
@section('section_label','TODAY')
@section('content')
@if(app()->environment('local'))
<div class="neo-note" role="note" style="margin-bottom:16px"><strong>Local development:</strong> Manual booking, payment and refund actions are saved to the configured database. Use clearly marked test bookings; never record a payment or refund that did not actually occur.</div>
@endif
<div class="neo-pagehead"><div><p class="neo-kicker">Your booking workflow</p><h1 class="neo-title">Good {{ now('Asia/Manila')->hour < 12 ? 'morning' : (now('Asia/Manila')->hour < 18 ? 'afternoon' : 'evening') }}, {{ explode(' ',auth()->user()->name)[0] }}.</h1><p class="neo-lead">Start with new reservation requests. Every booking has one clear next step.</p></div><a href="{{ route('admin.rentals.index',['queue'=>'new']) }}" class="neo-btn primary">Review new requests ↗</a></div>
<div class="neo-grid" aria-label="Today's priorities">
<a class="neo-metric is-urgent" href="{{ route('admin.rentals.index',['queue'=>'new']) }}"><span>New reservation requests</span><strong>{{ $requestCount }}</strong><small>Needs review · Start here</small></a>
<a class="neo-metric" href="{{ route('admin.rentals.index',['queue'=>'awaiting_payment']) }}"><span>Awaiting offline payment</span><strong>{{ $awaitingPaymentCount }}</strong><small>Reviewed, not yet paid</small></a>
<a class="neo-metric" href="{{ route('admin.studio.deliveries') }}"><span>Paid rentals starting today</span><strong>{{ $pickupCount }}</strong><small>Confirm deposit before courier dispatch</small></a>
<a class="neo-metric" href="{{ route('admin.studio.deliveries') }}"><span>Returns to follow up</span><strong>{{ $returnsDueCount }}</strong><small>Due within 7 days / overdue</small></a>
</div>
<div class="neo-columns">
<section class="neo-card"><div class="neo-cardhead"><div><p class="neo-kicker">01 / START HERE</p><h2>New reservation requests</h2></div><a class="neo-link" href="{{ route('admin.rentals.index',['queue'=>'new']) }}">View inbox ↗</a></div>
<p class="neo-muted">These dates are held for review, but payment has not been confirmed.</p>
@forelse($requests as $rental)
<a class="neo-rowlink" href="{{ route('admin.rentals.review',$rental) }}"><span><strong>{{ $rental->customer_name }} · {{ $rental->dress?->name ?? 'Dress' }}</strong><small>{{ $rental->start_date?->format('M j') }} – {{ $rental->return_date?->format('M j, Y') }} · {{ $rental->reference }} · ₱{{ number_format((float)$rental->rental_total,2) }}</small></span><span class="neo-pill">Review →</span></a>
@empty<div class="neo-empty" style="margin-top:13px">No new offline requests. You're caught up here.</div>@endforelse
</section>
<section class="neo-card"><div class="neo-cardhead"><div><p class="neo-kicker">SIMPLE PROCESS</p><h2>What happens next?</h2></div></div>
<div class="neo-step"><span class="neo-num">1</span><div><b>Review booking</b><p>Check dress, dates, conflict, and customer details.</p></div></div>
<div class="neo-step"><span class="neo-num">2</span><div><b>Verify rental payment</b><p>Record only real GCash/cash payments. Approval alone is not Paid.</p></div></div>
<div class="neo-step"><span class="neo-num">3</span><div><b>Collect deposit &amp; hand over</b><p>Check the refundable deposit, then release the dress.</p></div></div>
<div class="neo-step"><span class="neo-num">4</span><div><b>Return and close</b><p>Inspect the dress and settle the deposit after the actual refund.</p></div></div>
</section></div>
<section class="neo-card" style="margin-top:16px"><div class="neo-cardhead"><div><p class="neo-kicker">IMPORTANT FOLLOW-UPS</p><h2>Needs your attention <span class="neo-pill">{{ $actionCount }}</span></h2></div></div>
<div class="neo-actions"><a class="neo-btn" href="{{ route('admin.rentals.index',['queue'=>'awaiting_payment']) }}">{{ $awaitingPaymentCount }} awaiting payment</a><a class="neo-btn" href="{{ route('admin.studio.payments') }}">{{ $paymentIssueCount }} payment issues</a><a class="neo-btn" href="{{ route('admin.studio.payments') }}">{{ $depositDueCount }} pending deposits</a><a class="neo-btn" href="{{ route('admin.studio.deliveries') }}">{{ $returnsDueCount }} return follow-ups</a><a class="neo-btn" href="{{ route('admin.rentals.index',['queue'=>'needs_refund']) }}">{{ $refundsDueCount }} deposit refunds due</a>@if(Route::has('admin.studio.extensions'))<a class="neo-btn" href="{{ route('admin.studio.extensions') }}">{{ $pendingExtensions }} extension requests</a>@endif</div>
@if($actionCount === 0)<p class="neo-muted" style="margin-top:14px">Nothing urgent right now. No action needed.</p>@endif
@foreach($paymentIssues as $rental)<a class="neo-rowlink" href="{{ route('admin.rentals.review',$rental) }}"><span><strong>Payment mismatch · {{ $rental->reference }}</strong><small>Marked reserved without verified payment. Investigate before releasing the dress.</small></span><span>↗</span></a>@endforeach
@foreach($returns as $rental)<a class="neo-rowlink" href="{{ route('admin.rentals.review',$rental) }}"><span><strong>Return follow-up · {{ $rental->reference }}</strong><small>{{ $rental->dress?->name }} · Due {{ $rental->return_date?->format('M j, Y') }}</small></span><span>↗</span></a>@endforeach
</section>
@endsection
