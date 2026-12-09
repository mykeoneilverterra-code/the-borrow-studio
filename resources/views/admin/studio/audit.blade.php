@extends('layouts.admin-focus')
@section('title','Audit log')
@section('section_label','AUDIT')
@section('content')
<div class="studio-heading"><div><p class="eyebrow">ACCOUNTABILITY</p><h1>Admin activity log</h1><p>Recent actions recorded by the existing Phase 2 audit log and the new operational modules.</p></div></div>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Date</th><th>Administrator</th><th>Action</th><th>Booking</th><th>From → To</th><th>Note</th></tr></thead><tbody>@forelse($logs as $l)<tr><td>{{ \Illuminate\Support\Carbon::parse($l->created_at)->format('M j, Y g:i A') }}</td><td>{{ $l->admin_name??'Unknown admin' }}</td><td>{{ str_replace('_',' ',$l->action) }}</td><td>{{ $l->booking_reference??'—' }}</td><td>{{ $l->before_value??'—' }} → {{ $l->after_value??'—' }}</td><td>{{ $l->note??'—' }}</td></tr>@empty<tr><td colspan="6">No activity recorded.</td></tr>@endforelse</tbody></table></div><div class="admin-pager">{{ $logs->links() }}</div>
@endsection
