@extends('layouts.site')
@section('title', 'Payment Status — The Borrow Studio')
@section('content')
<section class="received shell" style="min-height:70vh;padding-top:90px;padding-bottom:90px;text-align:center">
    <span class="mini-label">THE BORROW STUDIO / PAYMONGO TEST CHECKOUT</span>
    <div class="received-symbol">✳</div>
    @if($rental->status === 'reserved' && $rental->rental_paid_at)
        <h1>Your dress<br><em>is reserved.</em></h1>
        @if($rental->deposit_status === 'held')
          <p>Test rental payment verified and refundable security deposit recorded as received. The studio will coordinate dispatch or pickup. Delivery and return shipping are shouldered by the customer.</p>
        @else
          <p>Test rental-fee payment verified. Your refundable ₱1,000 security deposit is still due before shipping, delivery, or pickup. Please coordinate settlement with the studio. Delivery and return shipping are shouldered by the customer.</p>
        @endif
    @elseif($rental->status === 'payment_expired')
        <h1>Your checkout<br><em>has expired.</em></h1>
        <p>The temporary hold has been released. Please choose dates again from the collection.</p>
    @elseif($rental->status === 'payment_review')
        <h1>Payment needs<br><em>a review.</em></h1>
        <p>Checkout could not be fully verified. Contact the studio with your reference; do not submit the same booking twice.</p>
    @else
        <h1>Awaiting payment<br><em>confirmation.</em></h1>
        <p>Your dress is temporarily held. Returning to this page is NOT confirmation of payment. PayMongo will notify the studio when payment is verified.</p>
        @if($rental->payment_expires_at && $rental->payment_expires_at->isFuture() && $rental->paymongo_checkout_url)
            <p>Payment window closes: {{ $rental->payment_expires_at->timezone('Asia/Manila')->format('M j, Y g:i A') }} PHT</p>
            <a class="button-primary" href="{{ $rental->paymongo_checkout_url }}">RETURN TO TEST CHECKOUT ↗</a>
        @endif
    @endif
    <div class="received-ref" style="margin:24px auto;max-width:460px;line-height:1.9;text-align:left">
        <strong>REFERENCE:</strong> {{ $rental->reference }}<br>
        <strong>Dress:</strong> {{ $rental->dress->name }} — {{ $rental->dress->size }} / {{ $rental->dress->color }}<br>
        <strong>Dates:</strong> {{ $rental->start_date->format('M j, Y') }} – {{ $rental->return_date->format('M j, Y') }}<br>
        <strong>Rental fee paid via PayMongo (3 days + additional days):</strong> ₱{{ number_format((float)$rental->rental_total, 2) }}<br>
        <strong>Refundable deposit, due before release:</strong> ₱{{ number_format((float)$rental->security_deposit, 2) }}<br>
        <strong>Booking status:</strong> {{ ucwords(str_replace('_', ' ', $rental->status)) }}<br>
        <strong>Deposit status:</strong> {{ ucwords(str_replace('_', ' ', $rental->deposit_status ?? 'not_collected')) }}<br>
        <strong>Shipping charges:</strong> Customer's account (delivery and return).<br>
        <strong>Cancellation:</strong> Paid rental fees are non-refundable under studio policy.
    </div>
    <p><a href="{{ request()->fullUrl() }}">Check current payment status ↻</a></p>
    <a class="button-primary" href="{{ route('home') }}#collection">BACK TO COLLECTION ↗</a>
</section>
@endsection
