@extends('layouts.admin-focus')
@section('title','Reports')
@section('section_label','REPORTS')
@section('content')
<div class="studio-heading"><div><p class="eyebrow">BUSINESS PERFORMANCE</p><h1>Rental reports</h1><p>Verified rental payments only. Deposits are refundable liabilities and not included in revenue.</p></div></div>
<form class="studio-filter"><label>Reporting year<input type="number" min="2020" max="2100" name="year" value="{{ $year }}"></label><button class="button-primary">Apply year</button></form>
<div class="studio-stat-grid studio-stat-grid-three"><div class="studio-stat"><span>Verified rental revenue</span><strong>₱{{ number_format($yearRevenue,2) }}</strong></div><div class="studio-stat"><span>Bookings created</span><strong>{{ $counts['bookings'] }}</strong></div><div class="studio-stat"><span>Verified paid bookings</span><strong>{{ $counts['paid'] }}</strong></div></div>
<section class="studio-panel studio-margin"><h2>Revenue by month — {{ $year }}</h2><div class="studio-bars">@foreach($monthly as $row)<div class="studio-bar-row"><span>{{ $row['name'] }}</span><div class="studio-bar-track"><span style="width:{{ $yearRevenue>0 ? max(0,min(100,$row['total']/$yearRevenue*100)) : 0 }}%"></span></div><strong>₱{{ number_format($row['total'],2) }}</strong></div>@endforeach</div></section>
<p class="studio-note">This operational summary uses the rental fee and verified payment timestamp in MySQL; it is not a substitute for financial accounting, a general ledger, or tax reports.</p>
@endsection
