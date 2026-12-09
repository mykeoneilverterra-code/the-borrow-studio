@extends('layouts.site')
@section('title', 'Booking Status — The Borrow Studio')
@section('content')
<link rel="stylesheet" href="{{ asset('css/the-borrow-phase6-complete.css') }}?v=1">
<section class="received shell" style="min-height:70vh;padding-top:90px;padding-bottom:90px;text-align:center">
    <span class="mini-label">THE BORROW STUDIO / RESERVATION STATUS</span>
    <div class="received-symbol">✳</div>
    @if($rental->status === 'pending' && $rental->payment_status !== 'paid')
        <h1>Reservation request<br><em>received.</em></h1>
        <p>We have saved your request and held the selected dress dates for studio review. No online payment has been collected. The studio will contact you about how to pay the rental fee. Your booking is not yet confirmed.</p>
        <p>Keep your booking reference below. Do not submit another request for the same dress and dates.</p>
    @elseif(in_array($rental->status, ['reserved', 'confirmed'], true) && $rental->rental_paid_at)
        <h1>Your dress<br><em>is reserved.</em></h1>
        @if($rental->deposit_status === 'held')
          <p>Rental payment verified and refundable security deposit recorded as received. The studio will coordinate courier delivery. Delivery and return shipping are shouldered by the customer.</p>
        @else
          <p>Rental-fee payment verified. Your refundable ₱1,000 security deposit is still due before courier dispatch. Please coordinate settlement with the studio. Delivery and return shipping are shouldered by the customer.</p>
        @endif
    @elseif($rental->status === 'returned')
        <h1>Your rental<br><em>has been returned.</em></h1>
        @if($rental->deposit_status === 'refunded' && $rental->deposit_refunded_at)
          <p>The dress has been returned and inspected, and the studio has recorded the refundable deposit as fully refunded. This page does not transfer money.</p>
        @else
          <p>The dress return was recorded. The refundable deposit will be settled separately after inspection and clearance.</p>
        @endif
    @elseif($rental->status === 'cancelled')
        <h1>Your booking<br><em>was cancelled.</em></h1>
        <p>Contact the studio with your reference if you have questions about your cancellation or deposit.</p>
    @elseif($rental->status === 'payment_expired')
        <h1>Your checkout<br><em>has expired.</em></h1>
        <p>The temporary hold has been released. Please choose dates again from the collection.</p>
    @elseif($rental->status === 'payment_review')
        <h1>Payment needs<br><em>a review.</em></h1>
        <p>Checkout could not be fully verified. Contact the studio with your reference; do not submit the same booking twice.</p>
    @else
        <h1>Awaiting payment<br><em>confirmation.</em></h1>
        <p>This older checkout has not been verified. Contact the studio with your booking reference to check its status. The site is currently accepting new reservations without online checkout.</p>
    @endif
    <div class="received-ref" style="margin:24px auto;max-width:460px;line-height:1.9;text-align:left">
        <strong>REFERENCE:</strong> {{ $rental->reference }}<br>
        <strong>Dress:</strong> {{ $rental->dress->name }} — {{ $rental->dress->size }} / {{ $rental->dress->color }}<br>
        <strong>Dates:</strong> {{ $rental->start_date->format('M j, Y') }} – {{ $rental->return_date->format('M j, Y') }}<br>
        <strong>Rental fee (due until verified):</strong> ₱{{ number_format((float)$rental->rental_total, 2) }}<br>
        <strong>Refundable deposit, due before release:</strong> ₱{{ number_format((float)$rental->security_deposit, 2) }}<br>
        <strong>Booking status:</strong> {{ $rental->operationalStatusLabel() }}<br>
        <strong>Deposit status:</strong> {{ $rental->depositStatusLabel() }}<br>
        <strong>Shipping charges:</strong> Customer's account (delivery and return).<br>
        <strong>Cancellation:</strong> Paid rental fees are non-refundable under studio policy.
    </div>
    <p><a href="{{ request()->fullUrl() }}">Refresh booking status ↻</a> · <a href="{{ route('booking.track') }}">Track by reference and phone ↗</a></p>
    <a class="button-primary" href="{{ route('home') }}#collection">BACK TO COLLECTION ↗</a>
</section>
@endsection
