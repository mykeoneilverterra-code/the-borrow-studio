@extends('layouts.admin-focus')
@section('title', 'Categories')
@section('section_label', 'DRESS CATEGORIES')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/tbs-category-admin.css') }}?v=1">
@endpush
@section('content')
<section class="tbs-cat">
    <header class="page-intro">
        <div><span class="mini-label">THE COLLECTION / OCCASIONS</span><h1>Dress categories<span class="accent-dot">.</span></h1><p class="muted">Organize your collection by occasion, so customers can find the right dress.</p></div>
        @can('create', \App\Models\Category::class)<a class="button-primary" href="{{ route('admin.categories.create') }}">+ Add category ↗</a>@endcan
    </header>
    <div class="tbs-cat-panel">
        <form class="tbs-cat-search" method="GET" action="{{ route('admin.categories.index') }}">
            <label for="category-search">Search categories</label>
            <div><input id="category-search" type="search" name="q" value="{{ $q }}" maxlength="120" placeholder="Name or category link"><button class="button-primary" type="submit">Search</button>@if($q !== '')<a class="table-action" href="{{ route('admin.categories.index') }}">Clear</a>@endif</div>
        </form>
        <div class="table-heading"><div><strong>Occasion categories</strong><span>{{ $categories->total() }} matching categories</span></div><a class="table-action" href="{{ route('admin.dresses.index') }}">DRESS INVENTORY ↗</a></div>
        <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>CATEGORY</th><th>COLLECTION LINK</th><th>DRESSES</th><th>ACTIONS</th></tr></thead><tbody>
            @forelse($categories as $category)
                <tr><td><strong>{{ $category->name }}</strong></td><td>{{ $category->slug }}</td><td>{{ $category->dresses_count }}</td><td><div class="row-actions">
                    <a class="table-action" href="{{ route('admin.categories.show', $category) }}">VIEW ↗</a>
                    @can('update', $category)<a class="table-action" href="{{ route('admin.categories.edit', $category) }}">EDIT</a>@endcan
                    @can('delete', $category)
                        @if($category->dresses_count === 0)<form method="POST" action="{{ route('admin.categories.destroy', $category) }}" onsubmit="return confirm('Delete this empty category?');">@csrf @method('DELETE')<button class="delete-link" type="submit">DELETE</button></form>
                        @else <span class="tbs-cat-protected" title="Move all dresses before deletion">In use</span> @endif
                    @endcan
                </div></td></tr>
            @empty <tr><td colspan="4" class="empty-state">No matching categories. Try another search or add a category.</td></tr> @endforelse
        </tbody></table></div>
        @include('admin.categories.pagination', ['page' => $categories])
    </div>
    <p class="helper-note">Categories containing dresses cannot be deleted. Move those dresses through Dress Inventory first. Renaming a category keeps its existing collection link.</p>
</section>
@endsection
