@extends('layouts.admin-focus')
@section('title', 'Studio Overview')
@section('section_label', 'OVERVIEW')
@section('content')
<style>
.tbsw{--ink:#362b25;--mute:#76685d;--line:#e1d5c9;--tint:#f5ede6;--paper:#fffdfb;color:var(--ink);max-width:1240px;margin:0 auto;padding-bottom:34px}
.tbsw *{box-sizing:border-box}.tbsw a{text-decoration:none}.tbsw h1,.tbsw h2,.tbsw h3,.tbsw p{margin:0}.tbsw-header{display:flex;align-items:end;justify-content:space-between;gap:18px;margin-bottom:24px}.tbsw-eyebrow{font-size:11px;letter-spacing:.13em;text-transform:uppercase;color:#93745c;font-weight:700;margin-bottom:8px!important}.tbsw h1{font-size:clamp(28px,3vw,40px);line-height:1.13;letter-spacing:-.035em;font-weight:700}.tbsw-intro{color:var(--mute);margin-top:9px!important;line-height:1.55;font-size:14px}.tbsw-primary,.tbsw-secondary{display:inline-flex;justify-content:center;align-items:center;border-radius:7px;padding:12px 16px;font-weight:650;font-size:13px;white-space:nowrap}.tbsw-primary{background:#403127;color:white!important}.tbsw-secondary{color:#48382e!important;border:1px solid #bfae9e;background:#fff}.tbsw-primary:hover,.tbsw-secondary:hover{filter:brightness(.95)}
.tbsw-metrics{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:13px;margin-bottom:20px}.tbsw-metric{display:block;background:var(--paper);border:1px solid var(--line);border-radius:11px;padding:18px}.tbsw-metric span{display:block;color:var(--mute);font-size:12px;font-weight:600}.tbsw-metric strong{display:block;font-size:32px;line-height:1.2;margin:7px 0}.tbsw-metric small{font-size:11px;color:var(--mute);line-height:1.4;display:block}.tbsw-metric.urgent{background:#f8ebe3;border-color:#e4b9a3}
.tbsw-grid{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(290px,1fr);gap:16px;margin-bottom:20px}.tbsw-panel{border:1px solid var(--line);border-radius:12px;background:var(--paper);padding:20px;min-width:0}.tbsw-panel h2{font-size:19px;letter-spacing:-.02em}.tbsw-panel-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:16px}.tbsw-muted{font-size:13px;color:var(--mute);line-height:1.55}.tbsw-row{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:13px 0;border-top:1px solid #eae1d9;color:inherit!important}.tbsw-row strong{display:block;font-size:14px}.tbsw-row small{display:block;color:var(--mute);font-size:12px;line-height:1.5;margin-top:3px}.tbsw-chevron{font-size:19px;color:#97745b;flex-shrink:0}.tbsw-chip{display:inline-block;background:#efe3d7;border-radius:99px;padding:4px 9px;font-size:11px;color:#654635;font-weight:650}.tbsw-chip.closed{background:#eee9e4;color:#777}.tbsw-help{border-left:3px solid #ba9476;background:#f9f3ed;padding:12px 14px;border-radius:0 8px 8px 0;color:#69574b;font-size:12px;line-height:1.6;margin-top:13px}.tbsw-steps{display:grid;gap:13px}.tbsw-step{display:grid;grid-template-columns:30px 1fr;gap:10px;align-items:start}.tbsw-stepnum{width:29px;height:29px;border-radius:50%;background:#f0e5d9;display:grid;place-items:center;font-weight:700;color:#6a4f3d;font-size:12px}.tbsw-step b{display:block;font-size:13px;margin-bottom:3px}.tbsw-step p{font-size:12px;color:var(--mute);line-height:1.5}.tbsw-quick{display:flex;flex-wrap:wrap;gap:9px;margin-top:17px}.tbsw-quick a{border:1px solid var(--line);background:#fff;padding:9px 12px;color:#4f3e32;font-weight:650;border-radius:7px;font-size:12px}.tbsw-section{margin-top:18px}.tbsw-section .tbsw-panel-head{margin:0 0 8px}.tbsw-mini{display:inline-block;font-weight:700;color:#74533e;font-size:12px}.tbsw-empty{background:#f7f4f1;border-radius:8px;color:#6d7a66;padding:14px 16px;font-size:13px}.tbsw-bookings{overflow-x:auto}.tbsw-table{width:100%;border-collapse:collapse;min-width:610px;font-size:13px}.tbsw-table th{text-align:left;font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:#79695e;padding:12px 10px;border-bottom:1px solid var(--line)}.tbsw-table td{padding:13px 10px;border-bottom:1px solid #ebe2d9;vertical-align:top}.tbsw-table td small{display:block;color:var(--mute);margin-top:4px}.tbsw-table a{color:#6b4937;font-weight:700}.tbsw-fineprint{font-size:12px;color:var(--mute);line-height:1.55;margin-top:13px!important}
@media(max-width:960px){.tbsw-metrics{grid-template-columns:repeat(2,minmax(0,1fr))}.tbsw-grid{grid-template-columns:minmax(0,1fr)}}@media(max-width:560px){.tbsw-header{align-items:stretch;flex-direction:column}.tbsw-metrics{gap:8px}.tbsw-metric{padding:13px}.tbsw-metric strong{font-size:27px}.tbsw-panel{padding:15px}.tbsw-quick a{flex:1 1 42%;text-align:center}}
</style>
<main class="tbsw" aria-labelledby="tbsw-title">
  <header class="tbsw-header">
    <div>
      <p class="tbsw-eyebrow">The Borrow Studio / Daily operations</p>
      <h1 id="tbsw-title">Your booking workflow</h1>
      <p class="tbsw-intro">Start with new requests, then verify payment, prepare handover, and close the return. No PayMongo account is needed.</p>
    </div>
    <a class="tbsw-primary" href="{{ route('admin.rentals.index') }}">All reservations &rarr;</a>
  </header>

  <section class="tbsw-metrics" aria-label="Operations summary">
    <a class="tbsw-metric urgent" href="#new-requests"><span>New requests to review</span><strong>{{ $requestCount }}</strong><small>Pending offline bookings</small></a>
    <a class="tbsw-metric" href="#attention"><span>Need follow-up</span><strong>{{ $actionCount }}</strong><small>Includes unpaid requests, issues, deposits, extensions and due returns</small></a>
    <a class="tbsw-metric" href="{{ route('admin.studio.deliveries') }}"><span>Paid pickups today</span><strong>{{ $pickupCount }}</strong><small>Check deposit and physical handover</small></a>
    <a class="tbsw-metric" href="{{ route('admin.rentals.index') }}"><span>Total bookings</span><strong>{{ $totalBookings }}</strong><small>{{ $cancelledCount }} cancelled in history</small></a>
  </section>

  <div class="tbsw-grid">
    <section class="tbsw-panel" id="new-requests" aria-labelledby="new-requests-title">
      <div class="tbsw-panel-head"><div><p class="tbsw-eyebrow">Step 1 / Start here</p><h2 id="new-requests-title">New reservation requests <span class="tbsw-chip">{{ $requestCount }}</span></h2></div><a class="tbsw-mini" href="{{ route('admin.rentals.index') }}">View all &rarr;</a></div>
      <p class="tbsw-muted">These bookings are saved and pending your review. They can hold dress dates, but they are <strong>not yet paid or confirmed</strong>.</p>
      @forelse($requests as $rental)
        <a class="tbsw-row" href="{{ route('admin.rentals.show', $rental) }}">
          <span><strong>{{ $rental->dress?->name ?? 'Dress' }} &middot; {{ $rental->customer_name }}</strong><small>{{ $rental->reference }} &middot; {{ $rental->start_date?->format('M j') }}–{{ $rental->return_date?->format('M j, Y') }} &middot; ₱{{ number_format((float)$rental->rental_total, 2) }}</small><small>Next: Contact customer and arrange rental-fee payment</small></span><span class="tbsw-chevron" aria-hidden="true">&rarr;</span>
        </a>
      @empty
        <p class="tbsw-empty" style="margin-top:14px">No new offline requests at the moment.</p>
      @endforelse
      <p class="tbsw-help"><strong>Payment rule:</strong> Open a booking to record an offline rental payment <em>only after you confirm money was actually received</em>. An unpaid Pending request is never automatically Paid.</p>
    </section>
    <section class="tbsw-panel" aria-labelledby="process-title">
      <div class="tbsw-panel-head"><div><p class="tbsw-eyebrow">Simple guide</p><h2 id="process-title">What to do next</h2></div></div>
      <div class="tbsw-steps">
        <div class="tbsw-step"><span class="tbsw-stepnum">1</span><div><b>Review request</b><p>Check dress, dates, customer details and stock. Contact the renter.</p></div></div>
        <div class="tbsw-step"><span class="tbsw-stepnum">2</span><div><b>Verify rental payment</b><p>Owner/manager records the actual offline payment using a receipt or transfer reference. Only then can it be confirmed.</p></div></div>
        <div class="tbsw-step"><span class="tbsw-stepnum">3</span><div><b>Collect deposit &amp; hand over</b><p>Record the ₱1,000 refundable deposit separately before courier dispatch.</p></div></div>
        <div class="tbsw-step"><span class="tbsw-stepnum">4</span><div><b>Receive return &amp; settle deposit</b><p>Inspect the dress, complete the return record and process any justified refund.</p></div></div>
      </div>
      <div class="tbsw-quick">
        <a href="{{ route('admin.studio.payments') }}">Payments &amp; deposits</a>
        <a href="{{ route('admin.studio.deliveries') }}">Pickups &amp; returns</a>
        @if(Route::has('admin.studio.extensions'))<a href="{{ route('admin.studio.extensions') }}">Extension requests</a>@endif
        <a href="{{ route('admin.studio.calendar') }}">Availability calendar</a>
      </div>
    </section>
  </div>

  <section class="tbsw-panel tbsw-section" id="attention" aria-labelledby="attention-title">
    <div class="tbsw-panel-head"><div><p class="tbsw-eyebrow">Priorities</p><h2 id="attention-title">Needs your attention</h2></div></div>
    <div class="tbsw-quick" style="margin-top:0">
      <a href="#new-requests">{{ $requestCount }} new requests</a>
      <a href="{{ route('admin.studio.payments') }}">{{ $paymentIssueCount }} payment mismatches</a>
      <a href="{{ route('admin.studio.payments', ['view' => 'deposit_due']) }}">{{ $depositDueCount }} deposits to collect</a>
      <a href="{{ route('admin.studio.deliveries') }}">{{ $returnsDueCount }} returns due / overdue</a>
      @if(Route::has('admin.studio.extensions'))<a href="{{ route('admin.studio.extensions') }}">{{ $pendingExtensions }} extension requests</a>@endif
    </div>
    @if($actionCount === 0)
      <p class="tbsw-empty" style="margin-top:14px">Nothing requires immediate attention right now.</p>
    @endif
    @foreach($paymentIssues as $rental)
      <a class="tbsw-row" href="{{ route('admin.rentals.show', $rental) }}"><span><strong>Payment mismatch &middot; {{ $rental->reference }}</strong><small>Marked {{ ucfirst($rental->status) }}, but payment is not independently verified. Investigate; do not release the dress.</small></span><span class="tbsw-chevron" aria-hidden="true">&rarr;</span></a>
    @endforeach
    @foreach($returns as $rental)
      <a class="tbsw-row" href="{{ route('admin.rentals.show', $rental) }}"><span><strong>Return follow-up &middot; {{ $rental->reference }}</strong><small>{{ $rental->dress?->name ?? 'Dress' }} &middot; Due {{ $rental->return_date?->format('M j, Y') }} &middot; {{ ucfirst(str_replace('_',' ', $rental->status)) }}</small></span><span class="tbsw-chevron" aria-hidden="true">&rarr;</span></a>
    @endforeach
  </section>

  <section class="tbsw-panel tbsw-section" aria-labelledby="recent-title">
    <div class="tbsw-panel-head"><div><p class="tbsw-eyebrow">For reference</p><h2 id="recent-title">Recent bookings</h2></div><a class="tbsw-mini" href="{{ route('admin.rentals.index') }}">View all &rarr;</a></div>
    <div class="tbsw-bookings"><table class="tbsw-table"><thead><tr><th>Reference</th><th>Dress / customer</th><th>Rental dates</th><th>Status</th><th>Next action</th></tr></thead><tbody>
    @forelse($recent as $rental)
      @php
        $closed = in_array($rental->status, ['cancelled', 'returned'], true);
        $next = match (true) {
          $rental->status === 'cancelled' => 'Closed — no action',
          $rental->status === 'returned' => 'Return completed / check refund',
          $rental->status === 'pending' => 'Arrange & verify rental payment',
          in_array($rental->status, ['reserved','confirmed'], true) && ($rental->payment_status !== 'paid' || !$rental->rental_paid_at) => 'Review missing payment verification',
          in_array($rental->status, ['reserved','confirmed'], true) && $rental->deposit_status === 'not_collected' => 'Collect refundable deposit before release',
          in_array($rental->status, ['reserved','confirmed'], true) => 'Prepare courier dispatch',
          in_array($rental->status, ['picked_up','ongoing','late'], true) => 'Track return & inspection',
          default => 'Review booking details',
        };
      @endphp
      <tr><td><a href="{{ route('admin.rentals.show', $rental) }}">{{ $rental->reference }} &rarr;</a></td><td>{{ $rental->dress?->name ?? 'Dress' }}<small>{{ $rental->customer_name }}</small></td><td>{{ $rental->start_date?->format('M j') }}–{{ $rental->return_date?->format('M j, Y') }}</td><td><span class="tbsw-chip {{ $closed ? 'closed' : '' }}">{{ ucwords(str_replace('_', ' ', $rental->status)) }}</span></td><td>{{ $next }}</td></tr>
    @empty<tr><td colspan="5">No reservations yet.</td></tr>@endforelse
    </tbody></table></div>
    <p class="tbsw-fineprint">Cancelled bookings appear here for history only; they are not active requests. This dashboard never collects money or changes a booking status automatically.</p>
  </section>
</main>
@endsection
