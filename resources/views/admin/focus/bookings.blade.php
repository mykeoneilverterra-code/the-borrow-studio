@extends('layouts.admin-focus')
@section('title','Bookings')
@section('section_label','BOOKINGS')
@section('content')
<div class="neo-pagehead"><div><p class="neo-kicker">Smart Booking Desk / Single inbox</p><h1 class="neo-title">Bookings, made simple.</h1><p class="neo-lead">Review, verify payment, prepare, and finish rentals—one booking at a time.</p></div><a class="neo-btn" href="{{ route('admin.studio.calendar') }}">Check availability ↗</a></div>
<div class="neo-grid">
<a class="neo-metric" href="{{ route('admin.rentals.index',['queue'=>'new']) }}"><span>Needs review</span><strong>{{ $counts['new'] }}</strong><small>New offline requests</small></a>
<a class="neo-metric" href="{{ route('admin.rentals.index',['queue'=>'awaiting_payment']) }}"><span>Awaiting payment</span><strong>{{ $counts['awaiting_payment'] }}</strong><small>Approved request, unpaid</small></a>
<a class="neo-metric" href="{{ route('admin.rentals.index',['queue'=>'ready']) }}"><span>Ready to prepare</span><strong>{{ $counts['ready'] }}</strong><small>Confirmed or reserved</small></a>
<a class="neo-metric" href="{{ route('admin.rentals.index',['queue'=>'out']) }}"><span>Dresses out</span><strong>{{ $counts['out'] }}</strong><small>Dispatched / ongoing / late</small></a>
</div>
@if($counts['needs_refund'] > 0)
<div class="neo-alert" style="margin-top:16px"><strong>{{ $counts['needs_refund'] }} returned rental(s) still need deposit refunds.</strong> Keep these bookings open until the actual refund is recorded. <a class="neo-link" href="{{ route('admin.rentals.index',['queue'=>'needs_refund']) }}">Review refunds →</a></div>
@endif
<section class="neo-card" style="margin-top:18px"><div class="neo-cardhead"><div><p class="neo-kicker">BOOKING INBOX</p><h2>Find a reservation</h2></div><a class="neo-link" href="{{ route('admin.rentals.index', ['queue' => 'all']) }}">Full history ↗</a></div>
<nav class="neo-filters" aria-label="Booking status filters">@foreach(['open'=>'Active','new'=>'New requests','awaiting_payment'=>'Awaiting payment','ready'=>'Paid / reserved','out'=>'Out / late','needs_refund'=>'Refunds due','completed'=>'Closed','all'=>'All'] as $key=>$label)<a class="neo-filter {{ $queue===$key ? 'is-active':'' }}" href="{{ route('admin.rentals.index',['queue'=>$key,'q'=>$search ?: null]) }}" @if($queue===$key) aria-current="page" @endif>{{ $label }} <span>{{ $counts[$key] }}</span></a>@endforeach</nav>
<form method="GET" action="{{ route('admin.rentals.index') }}" class="neo-search"><input type="hidden" name="queue" value="{{ $queue }}"><input name="q" type="search" maxlength="120" value="{{ $search }}" aria-label="Search by customer, phone, or booking reference" placeholder="Customer, phone, or booking #"><button type="submit" class="neo-btn primary">Search</button>@if($search !== '')<a class="neo-btn" href="{{ route('admin.rentals.index',['queue'=>$queue]) }}">Clear</a>@endif</form>
<div class="neo-bookings">@forelse($rentals as $rental)
@php
$paid = $rental->payment_status === 'paid' && $rental->rental_paid_at;
$closed = $rental->status === 'cancelled' || ($rental->status === 'returned' && $rental->deposit_status === 'refunded' && $rental->deposit_refunded_at);
$next = match (true) {
    $rental->status === 'returned' && $rental->deposit_status === 'held' => 'Refund deposit',
    $rental->status === 'returned' && !$closed => 'Review settlement',
    $closed => 'View history',
    $rental->status === 'pending' => 'Review booking',
    !$paid => 'Check payment',
    in_array($rental->status, ['reserved','confirmed'], true) => 'Prepare courier dispatch',
    in_array($rental->status, ['picked_up','ongoing','late'], true) => 'Track return',
    default => 'Open booking',
};
@endphp
<a class="neo-booking" href="{{ route('admin.rentals.review',$rental) }}"><div><span>{{ $rental->reference }}</span><strong>{{ $rental->dress?->name ?? 'Dress' }}</strong><small>{{ $rental->customer_name }} · {{ $rental->phone }}</small></div><div><span>Rental dates</span><strong>{{ $rental->start_date?->format('M j') }} – {{ $rental->return_date?->format('M j, Y') }}</strong><small>₱{{ number_format((float)$rental->rental_total,2) }} · {{ $paid ? 'Paid' : 'Unpaid' }}</small></div><div><span>Status</span><strong><span class="neo-pill {{ $closed ? 'closed' : ($paid ? 'good':'') }}">{{ $rental->operationalStatusLabel() }}</span></strong></div><div class="neo-callout">{{ $next }} ↗</div></a>
@empty<div class="neo-empty">No bookings in this category. Try another filter or clear your search.</div>@endforelse</div><div style="margin-top:16px">{{ $rentals->links() }}</div>
</section>
<p class="neo-muted" style="margin-top:15px">Approving a request is not a payment confirmation. We only mark a rental paid after the studio independently verifies the full amount.</p>
@endsection
