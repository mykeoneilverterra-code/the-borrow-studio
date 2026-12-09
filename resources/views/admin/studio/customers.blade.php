@extends('layouts.admin-focus')
@section('title','Customers')
@section('section_label','CUSTOMERS')
@section('content')
<div class="studio-heading"><div><p class="eyebrow">CUSTOMER DIRECTORY</p><h1>Your customers</h1><p>Grouped by booking phone number. Customers do not need accounts to rent a dress.</p></div></div>
<form class="studio-filter"><label>Search name or phone<input name="q" value="{{ $filter['q']??'' }}" maxlength="80" placeholder="Search customer"></label><button class="button-primary">Search</button></form>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Customer</th><th>Phone</th><th>Bookings</th><th>Latest booking</th></tr></thead><tbody>@forelse($customers as $c)<tr><td>{{ $c->customer_name }}</td><td>{{ $c->phone }}</td><td>{{ $c->bookings }}</td><td>{{ \Illuminate\Support\Carbon::parse($c->last_booking)->format('M j, Y') }}</td></tr>@empty<tr><td colspan="4">No customers found.</td></tr>@endforelse</tbody></table></div><div class="admin-pager">{{ $customers->links() }}</div><p class="studio-note">Personal information is visible only to authenticated admins. Avoid exporting or sharing these records unnecessarily.</p>
@endsection
