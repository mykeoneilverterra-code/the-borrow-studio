@extends('layouts.admin-focus')
@section('title','Dress Collection')
@section('section_label','DRESS COLLECTION')
@section('content')
<section class="page-intro"><div><span class="mini-label">THE COLLECTION <span class="caption-star">✦</span></span><h1>The dress edit<span class="accent-dot">.</span></h1><p class="muted">Manage the pieces that make every occasion memorable.</p></div>@can('create', \App\Models\Dress::class)<a class="button-primary" href="{{ route('admin.dresses.create') }}">+ Add new dress ↗</a>@endcan</section>
<div class="collection-banner"><div><span class="eyebrow">CURATED WITH INTENTION</span><p>Beautiful dresses, thoughtfully managed.</p></div><span class="collection-banner-mark">✳</span></div>
@can('viewAny', \App\Models\Category::class)
<p><a class="table-action" href="{{ route('admin.categories.index') }}">MANAGE OCCASION CATEGORIES ↗</a></p>
@endcan
<div class="table-heading"><div><strong>Your inventory</strong><span>{{ $dresses->total() }} dress variant(s) in your collection</span></div><span class="table-heading-meta">EDIT • PUBLISH • MANAGE</span></div>
<div class="admin-table-wrap"><table class="admin-table inventory-table"><thead><tr><th>DRESS</th><th>OCCASION</th><th>SIZE / COLOR</th><th>RENTAL FEE</th><th>VISIBILITY</th><th class="align-right">ACTIONS</th></tr></thead><tbody>
@forelse($dresses as $dress)
@php
  $rawImage = trim((string) $dress->image_url);
  $photo = $rawImage !== ''
      ? (preg_match('/^https?:\/\//i', $rawImage) ? $rawImage : asset(ltrim($rawImage, '/')))
      : asset('images/dresses/'.$dress->slug.'-01.png');
@endphp
<tr>
  <td><div class="inventory-product"><img class="inventory-thumb" src="{{ $photo }}" alt="{{ $dress->name }}" loading="lazy"><div><strong>{{ $dress->name }}</strong><small>{{ $dress->slug }}</small></div></div></td>
  <td>{{ $dress->category?->name ?? 'Uncategorized' }}@foreach($dress->categories->where('id', '!=', $dress->category_id) as $occasion)<br><small>+ {{ $occasion->name }}</small>@endforeach</td>
  <td><strong>{{ $dress->size }}</strong><small>{{ $dress->color }}</small></td>
  <td class="amount-cell">₱{{ number_format((float)$dress->rental_price, 2) }}<small>Standard rental fee</small></td>
  <td><span class="status-tag {{ $dress->is_active ? 'status-active' : 'status-hidden' }}"><span class="status-dot"></span>{{ $dress->is_active ? 'Published' : 'Hidden' }}</span></td>
  <td class="align-right"><div class="row-actions">@can('update', $dress)<a class="table-action" href="{{ route('admin.dresses.edit',$dress) }}">EDIT <span>↗</span></a>@endcan @can('delete', $dress)<form method="POST" action="{{ route('admin.dresses.destroy',$dress) }}" onsubmit="return confirm('Remove this dress? A dress with a rental history cannot be deleted.');">@csrf @method('DELETE')<button class="delete-link" type="submit">DELETE</button></form>@else View only @endcan</div></td>
</tr>
@empty<tr><td colspan="6" class="empty-state">No dresses in the inventory yet. Add your first dress to start your collection.</td></tr>@endforelse
</tbody></table></div>
<div class="admin-pager">{{ $dresses->links() }}</div>
<p class="helper-note">Tip: dresses with rental history should be hidden, not deleted, to preserve booking and payment records.</p>
@endsection
