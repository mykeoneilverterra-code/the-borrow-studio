@extends('layouts.site')

@section('title', 'The Collection — The Borrow Studio')

@section('content')
<div class="ec-page">
  <section class="ec-hero" aria-labelledby="ec-title">
    <div class="ec-hero-florals" aria-hidden="true"></div>
    <div class="ec-hero-photo" aria-hidden="true"></div>
    <div class="ec-hero-copy">
      <span class="ec-overline">THE BORROW STUDIO</span>
      <h1 id="ec-title">The <em>Collection.</em></h1>
      <p>A curated selection of elegant dresses for life's most memorable moments.</p>
      <span class="ec-hero-flourish" aria-hidden="true">✧</span>
    </div>
  </section>

  <div class="ec-shop-shell" id="dresses">
    <aside class="ec-sidebar" aria-label="Collection filters">
      <div class="ec-sidebar-head"><span class="ec-overline">REFINE YOUR SEARCH</span><span aria-hidden="true">✦</span></div>
      <form id="ec-filter-form" method="GET" action="{{ route('collection.index') }}#dresses">
        <fieldset class="ec-filter-group">
          <legend>Dress Size</legend>
          <div class="ec-size-options">
            @foreach($sizes as $size)
              <label class="ec-size-choice">
                <input type="checkbox" name="size[]" value="{{ $size }}" @checked(in_array($size, $chosenSizes, true))>
                <span>{{ strtoupper($size) }}</span>
              </label>
            @endforeach
          </div>
        </fieldset>

        <fieldset class="ec-filter-group">
          <legend>Occasion</legend>
          <label class="ec-radio-choice">
            <input type="radio" name="occasion" value="" @checked(!$chosenOccasion)>
            <span>All occasions</span>
          </label>
          @foreach($categories as $category)
            <label class="ec-radio-choice">
              <input type="radio" name="occasion" value="{{ $category->slug }}" @checked($chosenOccasion === $category->slug)>
              <span>{{ $category->name }}</span>
            </label>
          @endforeach
        </fieldset>

        <fieldset class="ec-filter-group">
          <legend>Color</legend>
          <div class="ec-color-options">
            <label class="ec-color-choice" title="All colors">
              <input type="radio" name="color" value="" @checked(!$chosenColor)>
              <span class="ec-color-dot ec-color-all" aria-hidden="true">×</span>
              <span class="ec-sr-only">All colors</span>
            </label>
            @foreach($colors as $color)
              <label class="ec-color-choice" title="{{ $color }}">
                <input type="radio" name="color" value="{{ $color }}" @checked($chosenColor === $color)>
                <span class="ec-color-dot ec-color-{{ \Illuminate\Support\Str::slug($color) }}" aria-hidden="true"></span>
                <span class="ec-sr-only">{{ $color }}</span>
              </label>
            @endforeach
          </div>
          <div class="ec-selected-color">{{ $chosenColor ?: 'All colors' }}</div>
        </fieldset>
        <input type="hidden" name="sort" value="{{ $sort }}" id="ec-sort-hidden">
        <button type="submit" class="ec-apply">APPLY FILTERS <span aria-hidden="true">↗</span></button>
        <a class="ec-clear" href="{{ route('collection.index') }}#dresses">RESET FILTERS ↻</a>
      </form>
      <div class="ec-sidebar-note">Need help choosing your size? Open a dress to compare its measurements with your own.</div>
    </aside>

    <section class="ec-results" aria-label="Available dress collection">
      <div class="ec-results-toolbar">
        <div>
          <h2>Dresses <span>({{ $dresses->count() }})</span></h2>
          <p>Explore the styles and find the one for you.</p>
        </div>
        <div class="ec-toolbar-actions">
          <label for="ec-search" class="ec-sr-only">Search dresses</label>
          <input form="ec-filter-form" id="ec-search" type="search" name="q" value="{{ $search }}" placeholder="Search dresses" maxlength="80">
          <label for="ec-sort" class="ec-sort-label">Sort by:</label>
          <select id="ec-sort" aria-label="Sort dresses">
            <option value="featured" @selected($sort === 'featured')>Featured</option>
            <option value="name" @selected($sort === 'name')>Name: A–Z</option>
            <option value="price_asc" @selected($sort === 'price_asc')>Price: Low to High</option>
            <option value="price_desc" @selected($sort === 'price_desc')>Price: High to Low</option>
            <option value="newest" @selected($sort === 'newest')>Newest</option>
          </select>
          <button type="button" class="ec-favorites-only" id="ec-favorites-only" aria-pressed="false" title="Show saved dresses"><svg class="ec-heart-svg" width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg> <span>Saved</span></button>
        </div>
      </div>
      <details class="ec-photo-disclaimer">
        <summary>
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8h.01"/></svg>
          <span>About our dress photos</span>
        </summary>
        <p>We show original studio photos by default. AI styling previews appear only after owner review and are clearly labeled. Open any dress to see its original photograph, measurements, and available dates.</p>
      </details>
      <div class="ec-product-grid" id="ec-product-grid">
        @forelse($dresses as $dress)
          @php
            $measure = config('studio_dress_measurements.'.$dress->slug, []);
            $showModel = $dress->modelPhoto?->isPubliclyApproved() ?? false;
            $cardPhoto = $showModel ? asset($dress->modelPhoto->image_path) : $dress->image_url;
          @endphp
          <article class="ec-card" data-dress-slug="{{ $dress->slug }}">
            <div class="ec-image-wrap">
              <a class="ec-photo-link" href="{{ route('dresses.show', $dress->slug) }}" aria-label="View {{ $dress->name }} dress details and available dates">
                @unless($showModel)
                  <img class="ec-dress-backdrop" src="{{ $cardPhoto }}" alt="" aria-hidden="true" loading="lazy" decoding="async">
                @endunless
                <img class="ec-dress-photo {{ $showModel ? 'ec-dress-photo--model' : 'ec-dress-photo--original' }}"
                     src="{{ $cardPhoto }}"
                     alt="{{ $showModel ? 'AI styling illustration of' : 'Original studio product photo of' }} {{ $dress->name }}"
                     loading="lazy" decoding="async">
                @if($showModel)
                  <span class="ec-photo-type">AI MODEL PREVIEW</span>
                @endif
                <span class="ec-image-cta" aria-hidden="true">VIEW ORIGINAL DRESS <span>↗</span></span>
              </a>
              <button type="button" class="ec-heart" data-save-slug="{{ $dress->slug }}" aria-pressed="false" aria-label="Save {{ $dress->name }} to favorites"><svg class="ec-heart-svg" width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg></button>
            </div>
            <div class="ec-card-copy">
              <span class="ec-card-category">{{ strtoupper($dress->categories->pluck('name')->join(' · ') ?: ($dress->category?->name ?? 'THE COLLECTION')) }}</span>
              <div class="ec-card-heading">
                <h3><a href="{{ route('dresses.show', $dress->slug) }}">{{ $dress->name }}</a></h3>
                <div class="ec-price">
                  @if((float) $dress->rental_price > 0)
                    <strong>₱{{ number_format((float) $dress->rental_price, 0) }}</strong>
                    <small>/ {{ config('borrow_terms.standard_days', 3) }} DAYS</small>
                  @else
                    <strong>ASK</strong><small>FOR PRICE</small>
                  @endif
                </div>
              </div>
              <div class="ec-size-row"><span class="ec-size-badge">{{ strtoupper($dress->size) }}</span><span class="ec-size-label">SIZE</span></div>
              <div class="ec-measures">
                @if(count($measure) > 0)
                  <span>BUST <b>{{ $measure['bust'] }}″</b></span>
                  <span>WAIST <b>{{ $measure['waist'] }}″</b></span>
                  <span>LENGTH <b>{{ $measure['length'] }}″</b></span>
                @else
                  <span>View the actual dress photo for measurements</span>
                @endif
              </div>
            </div>
          </article>
        @empty
          <div class="ec-empty"><h3>No dresses found</h3><p>Try another size, color, or occasion.</p><a href="{{ route('collection.index') }}#dresses">Clear filters ↗</a></div>
        @endforelse
      </div>
      <p class="ec-no-saved" id="ec-no-saved" hidden>No saved dresses match your current filters.</p>
      <p class="ec-terms-note">Sizing measurements are based on the original studio dress posters and should be verified against the actual garment. Prices are for the first three rental days; additional days and refundable deposits are calculated separately.</p>
    </section>
  </div>
</div>
@endsection
