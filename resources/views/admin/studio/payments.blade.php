@extends('layouts.admin-focus')
@section('title','Payments & deposits')
@section('section_label','PAYMENTS')
@section('content')
<div class="studio-heading"><div><p class="eyebrow">FINANCIAL CONTROLS</p><h1>Payments & deposits</h1><p>New reservation requests use offline payment verification by an owner or manager. Security deposits are verified separately. Historical gateway records remain visible.</p></div></div>
<nav class="studio-tabbar" aria-label="Payment filters">@foreach(['all'=>'All','paid'=>'Verified rental payments','unpaid'=>'Unpaid / unknown','deposit_due'=>'Deposit outstanding'] as $key=>$name)<a class="{{ $view===$key?'selected':'' }}" href="{{ route('admin.studio.payments',['view'=>$key]) }}">{{ $name }}</a>@endforeach</nav>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Booking</th><th>Customer</th><th>Dress</th><th>Rental fee</th><th>Verified paid at</th><th>Deposit</th><th>Action</th></tr></thead><tbody>
@forelse($rentals as $r)<tr><td>{{ $r->reference }}<small>{{ ucwords(str_replace('_',' ',$r->status)) }}</small></td><td>{{ $r->customer_name }}</td><td>{{ $r->dress?->name ?? '—' }}</td><td>₱{{ number_format((float)$r->rental_total,2) }}<small>{{ ucfirst($r->payment_status ?? 'unknown') }}</small></td><td>{{ $r->rental_paid_at?->format('M j, Y g:i A') ?? 'Not verified' }}</td><td>₱{{ number_format((float)$r->security_deposit,2) }}<small>{{ ucwords(str_replace('_',' ',$r->deposit_status ?? 'unknown')) }}</small></td><td><a href="{{ route('admin.rentals.show',$r) }}">Manage ↗</a></td></tr>
@empty<tr><td colspan="7">No matching payments.</td></tr>@endforelse
</tbody></table></div><div class="admin-pager">{{ $rentals->links() }}</div>
@endsection
