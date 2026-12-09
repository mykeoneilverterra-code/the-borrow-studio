@extends('layouts.admin-focus')
@section('title','Notifications')
@section('section_label','NOTIFICATIONS')
@section('content')
<link rel="stylesheet" href="{{ asset('css/the-borrow-phase6-complete.css') }}?v=1">
<div class="studio-heading"><div><p class="eyebrow">STUDIO ACTION CENTER</p><h1>Booking reminders</h1>
    <p>Operational alerts from Laravel. No automatic messages are sent to customers.</p></div></div>
<section class="studio-panel studio-margin"><div class="panel-head"><h2>Extension requests to review</h2><span class="studio-count">{{ $pendingExtensions }}</span></div><p>Requests do not reserve additional dates; check conflicts and actual payment before approval.</p><a class="studio-compact-link" href="{{ route('admin.studio.extensions') }}">Review rental extensions ↗</a></section>
@foreach([
    ['New offline reservation requests', $offlinePending, 'Contact customer to arrange payment; mark Paid only after independently verifying receipt.'],
    ['For return TODAY', $returnToday, 'Confirm dress arrived and inspect its condition.'],
    ['Ready to ship / release', $readyToShip, 'Paid rental plus collected deposit; confirm physical handover.'],
    ['Late returns', $late, 'Contact renters about overdue dresses.'],
    ['Upcoming pickup / delivery', $upcoming, 'Review upcoming confirmed paid rentals; deposits may still be due.'],
    ['Deposits outstanding', $depositDue, 'Do not dispatch until deposit receipt is verified.'],
    ['Reserved without verified rental payment', $unverifiedReserved, 'Legacy status is not proof of payment. Do not release the dress.'],
    ['Payment review holds', $paymentReview, 'Provider outcome is uncertain: keep inventory blocked for reconciliation.'],
    ['Expired checkout timer awaiting provider confirmation', $expiredCheckoutReview, 'Run the provider-aware expiry command. Never release by timer alone.'],
    ['Legacy pending bookings', $legacyPending, 'Investigate old pending records before cancelling their holds.'],
] as [$label,$items,$note])
    <section class="studio-panel studio-margin">
        <div class="panel-head"><h2>{{ $label }}</h2><span class="studio-count">{{ $items->count() }}</span></div>
        <p>{{ $note }}</p>
        @forelse($items as $r)
            <a class="studio-compact-link" href="{{ route('admin.rentals.show', $r) }}">
                <span>{{ $r->reference }} · {{ $r->dress?->name ?? 'Dress' }} · {{ $r->start_date?->format('M j') }} – {{ $r->return_date?->format('M j, Y') }}</span>
                <strong>Manage ↗</strong>
            </a>
        @empty<p class="studio-ok">Nothing to review in this category.</p>@endforelse
    </section>
@endforeach
<section class="studio-panel studio-margin"><div class="panel-head"><h2>Google Sheets sync failures</h2><span class="studio-count">{{ $syncErrors->count() }}</span></div>
    <p>Latest unsuccessful attempt for each booking initiated through this admin module; older sync logs remain in Laravel.</p>
    @forelse($syncErrors as $s)
        <a class="studio-compact-link" href="{{ route('admin.rentals.show', $s->rental_id) }}">
            Booking #{{ $s->rental_id }} · {{ \Illuminate\Support\Carbon::parse($s->created_at)->format('M j, g:i A') }} <strong>Retry ↗</strong>
        </a>
    @empty<p class="studio-ok">No recorded sync failures.</p>@endforelse
</section>
@endsection
