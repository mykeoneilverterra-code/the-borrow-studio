@extends('layouts.admin-focus')
@section('title','Availability calendar')
@section('section_label','AVAILABILITY')
@section('content')
<div class="studio-heading">
    <div><p class="eyebrow">RENTAL PLANNING</p><h1>Availability calendar</h1>
        <p>MySQL booking dates. Each booking covers several days, but counts as one reservation.</p></div>
</div>
<form class="studio-filter" method="GET">
    <label>Month<input type="month" name="month" value="{{ $month }}" required></label>
    <label>Dress variant<select name="dress_id"><option value="">All dress variants</option>
        @foreach($dresses as $d)<option value="{{ $d->id }}" @selected((string)$selectedDress === (string)$d->id)>{{ $d->name }} · {{ $d->size }} / {{ $d->color }}</option>@endforeach
    </select></label>
    <button class="button-primary">Apply</button>
</form>
<section class="tbs-calendar-summary" aria-label="Calendar summary">
    <div><strong>{{ $bookingCount }}</strong><span>Unique bookings / holds in this calendar</span></div>
    <div><strong>{{ $holdCount }}</strong><span>Checkout / legacy holds requiring attention</span></div>
    <div><strong>{{ $last->format('F Y') }}</strong><span>Calendar month</span></div>
</section>
@if($matchingCount > $bookingCount)
    <p class="studio-note" role="alert">Showing the first {{ $bookingCount }} of {{ $matchingCount }} matching records. Filter by dress to view the rest. The limit does not release any holds.</p>
@endif
<p class="studio-note">This calendar reads <strong>Laravel MySQL</strong>. Google Sheets is a synchronized mirror and may have fewer rows until historical bookings are re-synced. A booking is shown on every date it occupies, but it is NOT a new reservation each day. Expired-looking checkouts remain blocked until PayMongo confirms expiry through the existing cleanup command.</p>
<div class="tbs-calendar-key" aria-label="Calendar status legend">
    <span><i class="tbs-calendar-dot tbs-calendar-reserved"></i> Paid reservation</span>
    <span><i class="tbs-calendar-dot tbs-calendar-checkout"></i> Temporary checkout</span>
    <span><i class="tbs-calendar-dot tbs-calendar-review"></i> Requires review</span>
    <span><i class="tbs-calendar-dot tbs-calendar-out"></i> Out on rental</span>
</div>
<div class="studio-calendar tbs-calendar-days">
    @foreach($days as $day)
        <div class="studio-day">
            <h3>{{ \Illuminate\Support\Carbon::parse($day['date'])->format('D, M j') }}
                <span>{{ $day['events']->count() }} occupied {{ \Illuminate\Support\Str::plural('variant', $day['events']->count()) }}</span>
            </h3>
            @forelse($day['events']->take(8) as $r)
                @php($flag = $labelFor($r))
                <a class="tbs-calendar-booking tbs-calendar-{{ $flag['class'] }}" href="{{ route('admin.rentals.show', $r) }}">
                    <strong>{{ $r->dress?->name ?? 'Dress' }}</strong>
                    <small>{{ $r->dress?->size }} / {{ $r->dress?->color }} · {{ $flag['label'] }}</small>
                    <small>{{ $r->start_date->format('M j') }} – {{ $r->return_date->format('M j') }} · {{ $r->reference }}</small>
                </a>
            @empty
                <span class="studio-free">No blocking booking</span>
            @endforelse
            @if($day['events']->count() > 8)<small>+{{ $day['events']->count() - 8 }} more (filter by dress)</small>@endif
        </div>
    @endforeach
</div>
@endsection
