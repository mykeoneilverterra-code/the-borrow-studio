@extends('layouts.admin-focus')
@section('title','Smart Booking Desk')
@section('section_label','SMART BOOKINGS')
@section('content')
<link rel="stylesheet" href="{{ asset('css/tbs-smart-bookings.css') }}?v=1">
<div class="sb">
  <header class="sb-header">
    <div>
      <p class="sb-eyebrow">THE BORROW STUDIO / ADMIN WORKSPACE</p>
      <h1>Smart Booking Desk<span class="sb-accent">.</span></h1>
      <p class="sb-lead">One place to review bookings, record verified payments, prepare dresses, and manage returns.</p>
    </div>
    <div class="sb-head-actions">
      <a class="sb-btn sb-btn-light" href="{{ route('admin.studio.calendar') }}">Availability calendar ↗</a>
      <a class="sb-btn sb-btn-dark" href="{{ route('admin.studio.deliveries') }}">Deliveries &amp; returns ↗</a>
    </div>
  </header>

  <section class="sb-summary" aria-label="Booking queues">
    <a href="{{ route('admin.rentals.index',['queue'=>'new']) }}" class="sb-summary-card {{ $queue==='new' ? 'selected':'' }}"><span>Needs review</span><strong>{{ $counts['new'] }}</strong><small>New offline requests</small></a>
    <a href="{{ route('admin.rentals.index',['queue'=>'awaiting_payment']) }}" class="sb-summary-card {{ $queue==='awaiting_payment' ? 'selected':'' }}"><span>Awaiting payment</span><strong>{{ $counts['awaiting_payment'] }}</strong><small>Reviewed, not yet paid</small></a>
    <a href="{{ route('admin.rentals.index',['queue'=>'ready']) }}" class="sb-summary-card {{ $queue==='ready' ? 'selected':'' }}"><span>Paid / reserved</span><strong>{{ $counts['ready'] }}</strong><small>Prepare for release</small></a>
    <a href="{{ route('admin.rentals.index',['queue'=>'out']) }}" class="sb-summary-card {{ $queue==='out' ? 'selected':'' }}"><span>Dresses out</span><strong>{{ $counts['out'] }}</strong><small>Track returns</small></a>
  </section>

  <div class="sb-workflow" aria-label="Daily admin workflow">
    <span><b>01</b> Review request</span><i aria-hidden="true">→</i>
    <span><b>02</b> Verify actual payment</span><i aria-hidden="true">→</i>
    <span><b>03</b> Collect deposit &amp; hand over</span><i aria-hidden="true">→</i>
    <span><b>04</b> Receive &amp; inspect return</span>
  </div>

  <section class="sb-panel">
    <div class="sb-panel-top">
      <div><p class="sb-eyebrow">BOOKING INBOX</p><h2>Reservations requiring action</h2></div>
      <a href="{{ route('admin.rentals.index',['queue'=>'all']) }}" class="sb-text-link">View all history ↗</a>
    </div>
    <nav class="sb-filters" aria-label="Booking filters">
      @foreach(['open'=>'All open','new'=>'Needs review','awaiting_payment'=>'Awaiting payment','ready'=>'Paid / reserved','out'=>'Out / late','completed'=>'Closed','all'=>'All history'] as $key=>$label)
        <a href="{{ route('admin.rentals.index',['queue'=>$key,'q'=>$search ?: null]) }}" class="{{ $queue===$key ? 'active':'' }}" @if($queue===$key) aria-current="page" @endif>{{ $label }} <span>{{ $counts[$key] }}</span></a>
      @endforeach
    </nav>
    <form method="GET" action="{{ route('admin.rentals.index') }}" class="sb-search">
      <input type="hidden" name="queue" value="{{ $queue }}">
      <label for="sb-search-text">Find by booking reference, customer, or phone</label>
      <div><input id="sb-search-text" name="q" value="{{ $search }}" placeholder="Search bookings" type="search" maxlength="120"><button class="sb-btn sb-btn-dark" type="submit">Search</button><a class="sb-btn sb-btn-light" href="{{ route('admin.rentals.index',['queue'=>$queue]) }}">Clear</a></div>
    </form>

    <div class="sb-cards">
      @forelse($rentals as $rental)
        @php
          $isUnpaid = $rental->status==='pending' && $rental->payment_status==='unpaid' && !$rental->rental_paid_at;
          $isPaid = $rental->payment_status==='paid' && $rental->rental_paid_at;
          $next = $isUnpaid ? 'Review & check payment' : ($isPaid && in_array($rental->status,['reserved','confirmed']) ? 'Prepare rental' : (in_array($rental->status,['picked_up','ongoing','late']) ? 'Manage return' : 'View booking'));
        @endphp
        <a class="sb-booking" href="{{ route('admin.rentals.review',$rental) }}">
          <div class="sb-booking-primary">
            <p class="sb-ref">{{ $rental->reference }}</p>
            <strong>{{ $rental->dress?->name ?? 'Dress unavailable' }}</strong>
            <span>{{ $rental->customer_name }}</span>
          </div>
          <div class="sb-booking-dates"><span>RENTAL DATES</span><strong>{{ $rental->start_date?->format('M d') ?? '—' }} – {{ $rental->return_date?->format('M d, Y') ?? '—' }}</strong><small>{{ $rental->phone ?: 'No phone on file' }}</small></div>
          <div class="sb-booking-payment"><span>RENTAL FEE</span><strong>₱{{ number_format((float)$rental->rental_total,2) }}</strong><small>{{ $isPaid ? 'Payment verified' : 'Payment not verified' }}</small></div>
          <div class="sb-booking-side"><span class="sb-pill {{ $isPaid ? 'sb-pill-good' : ($rental->status==='cancelled' ? 'sb-pill-muted' : 'sb-pill-warn') }}">{{ ucwords(str_replace('_',' ',$rental->status)) }}</span><strong>{{ $next }} ↗</strong></div>
        </a>
      @empty
        <div class="sb-empty"><strong>No bookings in this queue.</strong><p>Choose another filter or clear your search to see other reservations.</p></div>
      @endforelse
    </div>
    <div class="sb-pagination">{{ $rentals->links() }}</div>
  </section>
  <p class="sb-legal">Approving a request does not confirm a rental or record payment. Only independently verified funds can change payment status. Pending offline bookings continue to hold available dates until completed or cancelled.</p>
</div>
@endsection
