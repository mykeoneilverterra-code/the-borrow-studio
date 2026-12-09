@extends('layouts.admin-focus')
@section('title', $category->exists ? 'Edit Category' : 'Add Category')
@section('section_label', 'DRESS CATEGORIES')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/tbs-category-admin.css') }}?v=1">
@endpush
@section('content')
<section class="tbs-cat">
    <header class="page-intro"><div><span class="mini-label">THE COLLECTION / OCCASIONS</span><h1>{{ $category->exists ? 'Edit category' : 'Add a category' }}<span class="accent-dot">.</span></h1><p class="muted">Keep occasion names clear and easy to browse.</p></div><a class="table-action" href="{{ route('admin.categories.index') }}">← BACK TO CATEGORIES</a></header>
    <form class="tbs-cat-panel tbs-cat-form" method="POST" action="{{ $category->exists ? route('admin.categories.update', $category) : route('admin.categories.store') }}">
        @csrf
        @if($category->exists) @method('PUT') @endif
        <label for="category-name">Category name</label>
        <input id="category-name" name="name" value="{{ old('name', $category->name) }}" required maxlength="120" placeholder="e.g. Evening Wear" @error('name') aria-invalid="true" aria-describedby="category-name-error" @enderror>
        @error('name')<p id="category-name-error" class="tbs-cat-error" role="alert">{{ $message }}</p>@enderror
        @if($category->exists)<p class="helper-note">Existing collection link: <strong>{{ $category->slug }}</strong>. It will stay unchanged.</p>@else<p class="helper-note">A unique collection link is generated automatically from the name.</p>@endif
        <div class="tbs-cat-actions"><button class="button-primary" type="submit">{{ $category->exists ? 'Save changes' : 'Create category' }} ↗</button><a class="table-action" href="{{ $category->exists ? route('admin.categories.show', $category) : route('admin.categories.index') }}">Cancel</a></div>
    </form>
</section>
@endsection
