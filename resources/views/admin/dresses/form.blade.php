@extends('layouts.admin-focus')
@section('title', $dress->exists ? 'Edit Dress' : 'Add Dress')
@section('section_label', 'DRESS COLLECTION')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/admin-dress-photo.css') }}?v=1">
@endpush
@push('scripts')
<script src="{{ asset('js/admin-dress-photo.js') }}?v=1" defer></script>
@endpush
@section('content')
@php
    $editing = $dress->exists;
    $currentPhoto = $dress->image_url ? asset(ltrim($dress->image_url, '/')) : null;
    $canRestore = $editing && $originalPhoto && $dress->image_url !== $originalPhoto;
@endphp
<div class="admin-heading">
    <div><span class="mini-label">DRESS INVENTORY</span><h1>{{ $editing ? 'Edit dress' : 'Add a dress' }}</h1></div>
    <a href="{{ route('admin.dresses.index') }}" class="admin-back">← BACK TO INVENTORY</a>
</div>
@if($errors->any())
    <div class="form-errors"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
<form method="POST" enctype="multipart/form-data" action="{{ $editing ? route('admin.dresses.update', $dress) : route('admin.dresses.store') }}" class="admin-form">
    @csrf
    @if($editing) @method('PUT') @endif

    <div class="field-grid">
        <label class="field">DRESS NAME<input required name="name" value="{{ old('name', $dress->name) }}">@error('name')<small role="alert">{{ $message }}</small>@enderror</label>
        <label class="field">URL SLUG<input required name="slug" value="{{ old('slug', $dress->slug) }}" placeholder="e.g. satin-evening-gown"></label>
    </div>
    <div class="field-grid">
        <label class="field">PRIMARY OCCASION
            <select name="category_id" required><option value="">Choose category</option>
                @foreach($categories as $category)
                    <option value="{{ $category->id }}" @selected(old('category_id', $dress->category_id) == $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="field">SIZE<input required name="size" value="{{ old('size', $dress->size) }}" placeholder="S-M, L, XL"></label>
    </div>
    <fieldset style="border:1px solid #ded0c2;padding:16px;margin:16px 0;border-radius:8px">
        <legend class="mini-label">ADDITIONAL OCCASIONS</legend>
        <p class="muted">Select any other occasions that suit this dress. The primary occasion is always included.</p>
        <input type="hidden" name="occasion_selection" value="1">
        @php
            $savedOccasions = $editing ? $dress->categories->modelKeys() : [];
            $selectedOccasions = old('occasion_selection') ? old('additional_category_ids', []) : array_diff($savedOccasions, [$dress->category_id]);
            $selectedOccasions = is_array($selectedOccasions) ? array_map('strval', array_filter($selectedOccasions, 'is_scalar')) : [];
        @endphp
        <div style="display:flex;flex-wrap:wrap;gap:12px 24px">
            @foreach($categories as $category)
                <label style="display:flex;align-items:center;gap:8px">
                    <input style="width:auto" type="checkbox" name="additional_category_ids[]" value="{{ $category->id }}" @checked(in_array((string) $category->id, $selectedOccasions, true))>
                    {{ $category->name }}
                </label>
            @endforeach
        </div>
        @error('additional_category_ids')<small role="alert">{{ $message }}</small>@enderror
        @error('additional_category_ids.*')<small role="alert">{{ $message }}</small>@enderror
    </fieldset>
    <label class="field">COLOR<input required name="color" value="{{ old('color', $dress->color) }}"></label>

    <section class="dress-photo-editor" aria-labelledby="dress-photo-title">
        <div class="dress-photo-intro">
            <div><span class="mini-label">DRESS PHOTOGRAPHY</span><h2 id="dress-photo-title">Main product photo</h2></div>
            <p>Upload a photo here to change the actual dress image throughout the customer website. No file path needed.</p>
        </div>
        <div class="dress-photo-grid" id="dress-photo-editor"
             data-current-photo="{{ $currentPhoto }}"
             data-original-photo="{{ $originalPhoto ? asset(ltrim($originalPhoto, '/')) : '' }}">
            <div class="dress-photo-preview" aria-label="Main dress photo preview">
                <img id="dress-photo-image" src="{{ $currentPhoto ?: '' }}" alt="{{ $editing ? 'Current photo of '.$dress->name : 'Selected new dress photo' }}" @if(!$currentPhoto) hidden @endif>
                <div id="dress-photo-placeholder" @if($currentPhoto) hidden @endif><span aria-hidden="true">✦</span><small>No photo selected yet</small></div>
                <span id="dress-photo-preview-label" class="dress-photo-preview-label">{{ $editing ? 'CURRENT PHOTO' : 'PREVIEW' }}</span>
            </div>
            <div class="dress-photo-actions">
                <label for="dress-photo-input" class="dress-photo-file-label">{{ $editing ? 'CHOOSE REPLACEMENT PHOTO' : 'UPLOAD DRESS PHOTO' }}</label>
                <input id="dress-photo-input" name="photo" type="file" accept="image/png,image/jpeg,image/webp" aria-describedby="dress-photo-hint">
                <p id="dress-photo-hint" class="dress-photo-help">JPG, PNG, or WebP · maximum 8 MB · minimum 500 × 650 px. Portrait photos look best.</p>
                <button id="dress-photo-reset" type="button" class="dress-photo-secondary" hidden>Cancel selected photo</button>
                @if($canRestore)
                    <label class="dress-photo-restore"><input id="dress-photo-restore" type="checkbox" name="restore_original" value="1" @checked(old('restore_original'))> Restore the original studio poster</label>
                    <a class="dress-photo-text-link" href="{{ asset(ltrim($originalPhoto, '/')) }}" target="_blank" rel="noopener noreferrer">View original studio poster ↗</a>
                @endif
                @if($editing)
                    <p class="dress-photo-help">Current saved path: <code>{{ $dress->image_url ?: 'No photo' }}</code></p>
                @endif
                <div class="dress-photo-divider"></div>
                <p class="dress-photo-help"><strong>Want a model wearing the dress?</strong> That's a separate AI styling preview and requires review before it appears publicly.</p>
                <a class="dress-photo-text-link" href="{{ route('admin.studio.model-photos') }}">Open Model Photo Review ↗</a>
            </div>
        </div>
    </section>

    <div class="field-grid">
        <label class="field">DAILY RENTAL PRICE (₱)<input required type="number" min="0" step="0.01" name="rental_price" value="{{ old('rental_price', $dress->rental_price ?? 0) }}"></label>
        <label class="field">REFUNDABLE DEPOSIT (₱)<input required type="number" min="0" step="0.01" name="deposit" value="{{ old('deposit', $dress->deposit ?? 0) }}"></label>
    </div>
    <label class="field">DESCRIPTION<textarea name="description" rows="4">{{ old('description', $dress->description) }}</textarea></label>
    <div class="field-grid">
        <label class="field">VISIBLE ON STOREFRONT
            <select name="is_active"><option value="1" @selected(old('is_active', $dress->exists ? (int) $dress->is_active : 1) == 1)>Yes</option><option value="0" @selected(old('is_active', $dress->exists ? (int) $dress->is_active : 1) == 0)>No</option></select>
        </label>
        <label class="field">FEATURED
            <select name="is_featured"><option value="0" @selected(old('is_featured', $dress->is_featured ?? 0) == 0)>No</option><option value="1" @selected(old('is_featured', $dress->is_featured ?? 0) == 1)>Yes</option></select>
        </label>
    </div>
    <button class="button-primary" type="submit">{{ $editing ? 'SAVE CHANGES' : 'ADD TO COLLECTION' }} ↗</button>
</form>
@endsection
