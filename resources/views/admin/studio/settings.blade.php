@extends('layouts.admin')
@section('title','Studio settings')
@section('section_label','SETTINGS')
@section('content')
<div class="studio-heading"><div><p class="eyebrow">BUSINESS CONFIGURATION</p><h1>Studio settings</h1><p>Operational notes and current published rental terms.</p></div></div>
<div class="studio-two-column"><section class="studio-panel"><h2>Studio details</h2><p>Saved for internal reference only. These fields do not automatically change your customer-facing storefront.</p>
<form method="POST" action="{{ route('admin.studio.settings.update') }}" class="studio-stack">@csrf @method('PATCH')
<label>Contact phone<input name="studio_phone" value="{{ old('studio_phone',$settings['studio_phone']??'') }}" maxlength="80" @disabled(auth()->user()->borrow_role!=='owner')></label>
<label>Studio location<input name="studio_location" value="{{ old('studio_location',$settings['studio_location']??'') }}" maxlength="200" @disabled(auth()->user()->borrow_role!=='owner')></label>
<label>Pickup / delivery instructions<textarea name="pickup_instructions" rows="4" maxlength="2000" @disabled(auth()->user()->borrow_role!=='owner')>{{ old('pickup_instructions',$settings['pickup_instructions']??'') }}</textarea></label>
@if(auth()->user()->borrow_role==='owner')<button class="button-primary">Save settings</button>@endif
</form></section><section class="studio-panel"><h2>Current rental policy</h2><dl class="studio-dl"><dt>Standard days</dt><dd>{{ $policy['standard_days']??3 }}</dd><dt>Standard fee</dt><dd>₱{{ number_format($policy['rental_fee']??500,2) }}</dd><dt>Each extra day</dt><dd>₱{{ number_format($policy['extra_day_fee']??200,2) }}</dd><dt>Refundable security deposit</dt><dd>₱{{ number_format($policy['security_deposit']??1000,2) }}</dd><dt>Maximum days currently accepted</dt><dd>{{ $policy['maximum_days']??14 }}</dd></dl><p class="studio-note">Pricing remains controlled by your Laravel booking configuration. Changing policy requires a coordinated storefront, server-side checkout, and testing update—not a casual admin edit.</p></section></div>
@endsection
