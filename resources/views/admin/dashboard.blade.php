@extends('layouts.admin')
@section('title', 'Overview')
@section('section_label', 'OVERVIEW')
@section('content')
<div class="tbs-overview">
    <header class="tbs-overview-intro">
        <div>
            <p class="tbs-overview-eyebrow">STUDIO OVERVIEW</p>
            <h1>Good {{ now('Asia/Manila')->hour < 12 ? 'morning' : (now('Asia/Manila')->hour < 17 ? 'afternoon' : 'evening') }}, {{ explode(' ', trim(auth()->user()->name))[0] }}.</h1>
            <p>Your important dress rentals and deliveries, all in one place.</p>
        </div>
        <a href="{{ route('admin.rentals.index') }}" class="tbs-overview-primary">Manage bookings ↗</a>
    </header>

    <section class="tbs-overview-kpis" aria-label="Booking numbers">
        <a class="tbs-overview-kpi" href="{{ route('admin.rentals.index') }}"><span>Total bookings</span><strong>{{ number_format($stats['bookings']) }}</strong><small>All reservations ↗</small></a>
        <a class="tbs-overview-kpi" href="{{ route('admin.rentals.index') }}"><span>Reserved</span><strong>{{ number_format($stats['reserved']) }}</strong><small>Status only; check payment ↗</small></a>
        <a class="tbs-overview-kpi {{ $stats['due_today'] ? 'tbs-overview-kpi-warning' : '' }}" href="#todays-schedule"><span>Due today</span><strong>{{ number_format($stats['due_today']) }}</strong><small>Return / shipping dates ↗</small></a>
        <a class="tbs-overview-kpi {{ $stats['payment_review'] ? 'tbs-overview-kpi-warning' : '' }}" href="#attention"><span>Payments to review</span><strong>{{ number_format($stats['payment_review']) }}</strong><small>Unverified booking payments ↗</small></a>
    </section>

    <div class="tbs-overview-columns">
        <section class="tbs-overview-panel" id="attention" aria-labelledby="tbs-attention-title">
            <div class="tbs-overview-panel-top"><h2 id="tbs-attention-title">Needs your attention</h2><span class="tbs-overview-count">{{ $alerts->count() }} alerts</span></div>
            @forelse($alerts->take(3) as $alert)
                <a href="{{ $alert['url'] }}" class="tbs-overview-row tbs-alert-{{ $alert['type'] }}">
                    <span><strong>{{ $alert['title'] }}</strong><small>{{ $alert['detail'] }}</small></span><span aria-hidden="true">↗</span>
                </a>
            @empty
                <p class="tbs-overview-empty">No urgent actions at the moment.</p>
            @endforelse
            @if($alerts->count() > 3)
                <a class="tbs-overview-more tbs-all-alerts" href="{{ route('admin.studio.notifications') }}">View all {{ $alerts->count() }} alerts ↗</a>
            @endif
        </section>
        <section class="tbs-overview-panel" id="todays-schedule" aria-labelledby="tbs-schedule-title">
            <div class="tbs-overview-panel-top">
                <div><h2 id="tbs-schedule-title">Pickup, shipping & returns</h2><p>Today and the next 6 days</p></div>
                <a href="{{ route('admin.studio.calendar') }}" class="tbs-overview-more">Calendar ↗</a>
            </div>
            @forelse($schedule as $event)
                <a href="{{ route('admin.rentals.show', $event['rental']) }}" class="tbs-overview-row tbs-overview-schedule-row">
                    <span class="tbs-overview-day"><strong>{{ $event['date']->format('M j') }}</strong><small>{{ $event['date']->format('Y-m-d') === now('Asia/Manila')->toDateString() ? 'Today' : $event['date']->format('D') }}</small></span>
                    <span class="tbs-overview-event"><strong>{{ $event['rental']->dress?->name ?? 'Dress' }}</strong><small>{{ $event['kind'] }} · {{ $event['rental']->reference }}</small></span>
                    <span aria-hidden="true">↗</span>
                </a>
            @empty
                <p class="tbs-overview-empty">No paid shipping dates or returns due in the next 7 days.</p>
            @endforelse
        </section>
    </div>

    <section class="tbs-overview-panel tbs-overview-recent" aria-labelledby="tbs-recent-title">
        <div class="tbs-overview-panel-top"><h2 id="tbs-recent-title">Recent reservations</h2><a href="{{ route('admin.rentals.index') }}" class="tbs-overview-more">View all ↗</a></div>
        @forelse($recent as $rental)
            <a href="{{ route('admin.rentals.show', $rental) }}" class="tbs-overview-row tbs-overview-recent-row">
                <span class="tbs-overview-recent-dress"><strong>{{ $rental->dress?->name ?? 'Removed dress' }}</strong><small>{{ $rental->reference }} · {{ $rental->start_date?->format('M j') ?? '—' }}–{{ $rental->return_date?->format('M j, Y') ?? '—' }}</small></span>
                <span class="tbs-overview-recent-status">{{ ucwords(str_replace('_', ' ', $rental->status)) }}</span><span aria-hidden="true">↗</span>
            </a>
        @empty
            <p class="tbs-overview-empty">No bookings yet.</p>
        @endforelse
    </section>
</div>
@endsection
