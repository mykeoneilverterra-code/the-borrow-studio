@extends('layouts.admin-focus')
@section('title', $category->name)
@section('section_label', 'DRESS CATEGORIES')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/tbs-category-admin.css') }}?v=1">
@endpush
@section('content')
<section class="tbs-cat">
    <header class="page-intro"><div><span class="mini-label">CATEGORY DETAILS</span><h1>{{ $category->name }}<span class="accent-dot">.</span></h1><p class="muted">{{ $category->dresses_count }} assigned dress variants · {{ $category->slug }}</p></div><div class="tbs-cat-actions"><a class="table-action" href="{{ route('admin.categories.index') }}">← CATEGORIES</a>@can('update', $category)<a class="button-primary" href="{{ route('admin.categories.edit', $category) }}">Edit category ↗</a>@endcan</div></header>
    <div class="tbs-cat-panel">
        <div class="table-heading"><div><strong>Assigned dresses</strong><span>Includes published and hidden dresses.</span></div><a class="table-action" href="{{ route('admin.dresses.index') }}">DRESS INVENTORY ↗</a></div>
        <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>DRESS</th><th>SIZE / COLOR</th><th>VISIBILITY</th><th>ACTIONS</th></tr></thead><tbody>
            @forelse($dresses as $dress)<tr><td>{{ $dress->name }}</td><td>{{ $dress->size }} / {{ $dress->color }}</td><td>{{ $dress->is_active ? 'Published' : 'Hidden' }}</td><td>@can('update', $dress)<a class="table-action" href="{{ route('admin.dresses.edit', $dress) }}">EDIT DRESS ↗</a>@else View only @endcan</td></tr>
            @empty<tr><td colspan="4" class="empty-state">No dresses are assigned to this category yet.</td></tr>@endforelse
        </tbody></table></div>
        @include('admin.categories.pagination', ['page' => $dresses])
        @can('delete', $category)
            @if($category->dresses_count === 0)<form class="tbs-cat-delete" method="POST" action="{{ route('admin.categories.destroy', $category) }}" onsubmit="return confirm('Delete this empty category?');">@csrf @method('DELETE')<button type="submit" class="delete-link">DELETE CATEGORY</button></form>@else<p class="helper-note">Deletion is blocked while dresses are assigned.</p>@endif
        @endcan
    </div>
</section>
@endsection
