@extends('layouts.admin-focus')
@section('title','Reservations')
@section('section_label','RESERVATIONS')
@section('content')
<section class="page-intro"><div><span class="mini-label">THE BOOKING JOURNAL <span class="caption-star">✦</span></span><h1>Reservations<span class="accent-dot">.</span></h1><p class="muted">Every special occasion begins with a carefully managed booking.</p></div><div class="page-intro-deco">RESERVATIONS / STUDIO 02</div></section>

<form class="filter-bar" method="GET" action="{{ route('admin.rentals.index') }}">
  <label class="search-field">FIND A RESERVATION<span class="field-input-wrap"><svg class="input-icon"><use href="#tbs-search"/></svg><input type="search" name="q" value="{{ $filter['q'] ?? '' }}" placeholder="Search reference or customer"></span></label>
  <label>BOOKING STATUS<select name="status"><option value="">All booking statuses</option>@foreach(\App\Models\Rental::STATUSES as $st)<option value="{{ $st }}" @selected(($filter['status'] ?? '') === $st)>{{ ucwords(str_replace('_',' ',$st)) }}</option>@endforeach</select></label>
  <button class="button-primary" type="submit">APPLY FILTER <svg class="button-icon"><use href="#tbs-arrow"/></svg></button>
  <a class="button-text" href="{{ route('admin.rentals.index') }}">CLEAR</a>
</form>

<p class="studio-note">Payments become Paid only after signed PayMongo confirmation. Bookings marked Reserved without a verified payment timestamp should be investigated before release.</p>
<div class="table-heading"><div><strong>All reservations</strong><span>{{ $rentals->total() }} booking(s) found</span></div><span class="table-heading-meta">SORTED BY MOST RECENT</span></div>
<div class="admin-table-wrap"><table class="admin-table reservations-table"><thead><tr><th>REFERENCE</th><th>CUSTOMER</th><th>DRESS</th><th>RENTAL PERIOD</th><th>FEE</th><th>STATUS</th><th>PAYMENT</th><th>DEPOSIT</th><th class="align-right">ACTION</th></tr></thead><tbody>
@forelse($rentals as $rental)
<tr>
 <td class="reference-cell"><a href="{{ route('admin.rentals.show',$rental) }}">{{ $rental->reference }}</a></td>
 <td class="customer-cell">{{ $rental->customer_name }}</td>
 <td class="dress-cell"><strong>{{ $rental->dress?->name ?? 'Missing dress' }}</strong><small>{{ $rental->dress?->size ?? '—' }} · {{ $rental->dress?->color ?? '—' }}</small></td>
 <td class="date-cell">{{ $rental->start_date?->format('M d, Y') ?? '—' }}<small>to {{ $rental->return_date?->format('M d, Y') ?? '—' }}</small></td>
 <td class="amount-cell">₱{{ number_format((float)$rental->rental_total, 2) }}</td>
 <td><span class="status-tag status-{{ str_replace('_','-',$rental->status) }}"><span class="status-dot"></span>{{ ucwords(str_replace('_',' ',$rental->status)) }}</span></td>
 <td><span class="status-tag status-{{ str_replace('_','-',$rental->payment_status ?? 'unknown') }}">{{ ucwords(str_replace('_',' ',$rental->payment_status ?? 'unknown')) }}</span></td>
 <td><span class="status-tag status-{{ str_replace('_','-',$rental->deposit_status ?? 'unknown') }}">{{ ucwords(str_replace('_',' ',$rental->deposit_status ?? 'unknown')) }}</span></td>
 <td class="align-right"><a class="table-action" href="{{ route('admin.rentals.show',$rental) }}">MANAGE <span>↗</span></a></td>
</tr>
@empty<tr><td colspan="9" class="empty-state">No matching reservations. Try adjusting your search or status filter.</td></tr>@endforelse
</tbody></table></div>
<div class="admin-pager">{{ $rentals->links() }}</div>
@endsection
