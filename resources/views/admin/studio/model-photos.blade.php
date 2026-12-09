@extends('layouts.admin')
@section('title','Model photo review')
@section('section_label','MODEL PHOTO REVIEW')
@section('content')
<div class="studio-heading"><div><p class="eyebrow">PHASE 5.2 · PRODUCT PHOTOGRAPHY</p><h1>Model photo review</h1><p>Compare each AI styling preview with the real rental dress before publishing it.</p></div></div>
<p class="studio-note"><strong>Review gate:</strong> A model image is never shown in the public Collection until the owner approves it. The original product photo remains on the dress-details page. Check color, straps, neckline, fabric, embellishments, hem length, and silhouette. AI imagery may differ from the actual dress.</p>
<p class="studio-note"><strong>{{ $approved }} of {{ $dresses->count() }}</strong> published dresses have an approved model photo. No candidate is automatically approved.</p>
<style>
.tbs-model-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px;margin-top:24px}.tbs-model-card{background:#fffdfa;border:1px solid #dfc9ba;border-radius:10px;padding:16px;min-width:0}.tbs-model-card h2{font:500 22px/1.2 Georgia,serif;margin:0 0 6px;color:#382b24}.tbs-model-card p{font-size:12px;color:#80675a;margin:0 0 12px}.tbs-photo-pair{display:grid;grid-template-columns:1fr 1fr;gap:10px}.tbs-photo-pair figure{margin:0;min-width:0}.tbs-photo-pair img{display:block;width:100%;height:310px;object-fit:contain;background:#ead8c9;border-radius:5px}.tbs-photo-pair figcaption{font-size:11px;padding:7px 0;color:#5e463b;text-align:center}.tbs-empty-photo{height:310px;display:grid;place-items:center;text-align:center;background:#f2e8df;color:#846b5e;padding:18px;border:1px dashed #cdb7a6;border-radius:5px;font-size:13px}.tbs-review-actions{border-top:1px solid #eadbd0;padding-top:12px;margin-top:12px}.tbs-review-actions form{margin:10px 0}.tbs-review-actions input[type=file]{max-width:100%;font-size:12px}.tbs-review-actions label{font-size:12px;line-height:1.5;display:block;margin:8px 0}.tbs-review-actions button{border:1px solid #6a4c3d;padding:10px 14px;background:#604438;color:#fff;cursor:pointer;font-size:12px}.tbs-review-actions .withdraw{background:#fff7f0;color:#604438}.tbs-photo-status{font:600 11px 'Jost',sans-serif;letter-spacing:.05em;color:#725345}.tbs-model-info{margin:12px 0 16px;font-size:13px}@media(max-width:1000px){.tbs-model-grid{grid-template-columns:1fr}}@media(max-width:520px){.tbs-photo-pair img,.tbs-empty-photo{height:210px}}
</style>
<div class="tbs-model-grid">
@foreach($dresses as $dress)
@php
$photo = $dress->modelPhoto;
$candidate = $photo && str_starts_with($photo->image_path, 'images/model-looks/') && !str_contains($photo->image_path, '..') && is_file(public_path($photo->image_path));
$draftPath = 'images/model-looks/'.$dress->slug.'.webp';
$draft = !$candidate && is_file(public_path($draftPath));
$previewPath = $candidate ? $photo->image_path : ($draft ? $draftPath : null);
@endphp
<article class="tbs-model-card">
<h2>{{ $dress->name }} · {{ strtoupper($dress->size) }}</h2>
<p>{{ $dress->color }} · {{ $dress->category?->name ?? 'The Collection' }}</p>
<div class="tbs-photo-pair">
  <figure><img src="{{ $dress->image_url }}" alt="Original {{ $dress->name }} studio dress photo" loading="lazy"><figcaption>ORIGINAL GARMENT</figcaption></figure>
  <figure>@if($previewPath)<img src="{{ asset($previewPath) }}" alt="Unapproved AI styling draft for {{ $dress->name }}" loading="lazy">@else<div class="tbs-empty-photo">No model candidate uploaded yet</div>@endif<figcaption>MODEL STYLING CANDIDATE</figcaption></figure>
</div>
<div class="tbs-review-actions">
<div class="tbs-photo-status">{{ $photo?->isPubliclyApproved() ? 'APPROVED · LIVE ON COLLECTION' : ($candidate ? 'PENDING OWNER APPROVAL' : ($draft ? 'BUNDLED DRAFT · NOT APPROVED' : 'ORIGINAL PHOTO ACTIVE')) }}</div>
@if(auth()->user()->borrow_role === 'owner')
@if($draft)
<form method="POST" action="{{ route('admin.studio.model-photos.stage-draft', $dress) }}">@csrf<button type="submit">Stage this draft for review</button></form>
@endif
<form method="POST" action="{{ route('admin.studio.model-photos.upload', $dress) }}" enctype="multipart/form-data">@csrf
  <label>Upload model photo (JPG, PNG or WebP; maximum 6 MB; minimum 600 × 750 px)
  <input type="file" name="image" accept="image/jpeg,image/png,image/webp" required></label>
  <button type="submit">Upload candidate</button>
</form>
@if($candidate)
  <form method="POST" action="{{ route('admin.studio.model-photos.decision', $dress) }}">@csrf
   <label><input type="checkbox" name="checked" value="1" required> I reviewed this AI illustration beside the real dress and confirmed it is an acceptable styling preview, not an exact product photograph.</label>
   <input type="hidden" name="approve" value="1"><button type="submit">Approve model preview</button>
  </form>
  @if($photo?->approved_at)
  <form method="POST" action="{{ route('admin.studio.model-photos.decision', $dress) }}">@csrf<input type="hidden" name="approve" value="0"><button type="submit" class="withdraw">Withdraw approval</button></form>
  @endif
@endif
@endif
</div>
</article>
@endforeach
</div>
@endsection
