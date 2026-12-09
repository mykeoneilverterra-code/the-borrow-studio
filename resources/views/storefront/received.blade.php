@extends('layouts.site')
@section('title', 'Dress Reserved — The Borrow Studio')
@section('content')
@php($receipt = session('booking_receipt'))
<section class="received shell" style="min-height:70vh;">
  <span class="mini-label">THE BORROW STUDIO / RENTAL RESERVATION</span>
  <div class="received-symbol">✳</div>
  @if($receipt)
    <h1>Reservation request<br><em>received.</em></h1>
    <p>Your dress-rental request has been received for review. It is not confirmed or paid yet. Our team will coordinate courier delivery and offline payment separately.</p>
    <div class="received-ref" style="margin:24px auto;max-width:420px;line-height:1.9">
      YOUR BOOKING REFERENCE<br><strong>{{ $receipt['reference'] }}</strong>
      <div style="margin-top:14px;font-size:13px;letter-spacing:normal;text-transform:none;text-align:left">
        <div><strong>Dress:</strong> {{ $receipt['dress'] }} — {{ $receipt['size'] }} / {{ $receipt['color'] }}</div>
        <div><strong>Rental dates:</strong> {{ $receipt['start_date'] }} – {{ $receipt['return_date'] }}</div>
        <div><strong>Booking status:</strong> Pending / Unpaid</div>
        <div><strong>Rental fee:</strong> ₱{{ number_format($receipt['rental_fee'], 2) }}</div>
        <div><strong>Refundable deposit:</strong> ₱{{ number_format($receipt['deposit'], 2) }}</div>
        <div><strong>Rental fee + separate refundable deposit:</strong> ₱{{ number_format($receipt['rental_fee'] + $receipt['deposit'], 2) }}</div>
      </div>
    </div>
    <p>Reservation is subject to the studio's rental and payment terms. The studio will coordinate courier delivery and payment instructions.</p>
  @else
    <h1>Your next moment<br><em>starts here.</em></h1>
    <p>The reservation receipt is available immediately after a successful booking. Return to the collection if you need to make another reservation.</p>
  @endif
  <a class="button-primary" href="{{ route('home') }}#collection">BACK TO THE COLLECTION ↗</a>
</section>
@endsection
