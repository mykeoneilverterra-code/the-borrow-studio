@extends('layouts.site')

@section('content')
<section class="bs-rental-hero" aria-labelledby="rental-hero-title">
  <div class="bs-rental-hero-copy">
    <span class="bs-kicker">THE BORROW STUDIO / DRESS RENTALS</span>
    <h1 id="rental-hero-title">The Borrow<br><em>Studio.</em></h1>
    <p>Every unforgettable occasion deserves a beautiful dress. Browse the collection, request your dates, and arrange courier delivery without paying online.</p>
    <a class="bs-rental-hero-cta" href="{{ route('collection.index') }}">EXPLORE THE COLLECTION <span aria-hidden="true">↗</span></a>
    <div class="bs-rental-hero-hint"><span>01 / CURATED OCCASIONWEAR</span><span>RENT. WEAR. RETURN.</span></div>
  </div>

  <div class="bs-rental-hero-gallery" data-dress-slider aria-label="The Borrow Studio dresses slideshow">
    <div class="bs-rental-slide-stage">
      @forelse($heroSlides as $index => $slide)
        <div class="bs-rental-slide {{ $index === 0 ? 'is-active' : '' }}"
             data-slide-index="{{ $index }}" aria-hidden="{{ $index === 0 ? 'false' : 'true' }}">
          <img src="{{ $slide->image_url }}" alt="{{ $slide->name }} — {{ $slide->color }}, size {{ $slide->size }}"
               loading="{{ $index === 0 ? 'eager' : 'lazy' }}" @if($index === 0) fetchpriority="high" @endif>
        </div>
      @empty
        <div class="bs-rental-slide-empty">Your dress collection will appear here.</div>
      @endforelse
    </div>
    @if($heroSlides->isNotEmpty())
      <div class="bs-rental-slide-bar">
        <button type="button" class="bs-rental-slide-arrow" data-slide-prev aria-label="Previous dress">←</button>
        <div class="bs-rental-slide-meta" aria-live="polite" aria-atomic="true">
          <span data-slide-title>{{ $heroSlides->first()->name }}</span>
          <small><span data-slide-current>01</span> / {{ str_pad($heroSlides->count(), 2, '0', STR_PAD_LEFT) }}</small>
        </div>
        <button type="button" class="bs-rental-slide-arrow" data-slide-next aria-label="Next dress">→</button>
      </div>
    @endif
  </div>
</section>

<section class="bs-intro bs-container" id="about" aria-labelledby="bs-intro-heading">
  <div class="bs-intro-side"><span class="bs-kicker">01 — ABOUT US</span></div>
  <div class="bs-intro-content">
    <h2 id="bs-intro-heading">For every occasion<br>worth <em>remembering.</em></h2>
    <p>Celebrate beautifully without the commitment of owning a dress you'll only wear once. Browse our online collection and request your rental dates. We arrange delivery and returns by courier only—there is no walk-in studio or customer pickup.</p>
  </div>
</section>

<section class="bs-collection" id="collection" aria-labelledby="bs-collection-heading">
  <div class="bs-container">
    <div class="bs-section-heading">
      <div><span class="bs-kicker">02 — THE COLLECTION</span><h2 id="bs-collection-heading">Explore the dresses</h2></div>
      <p>Dress photos, sizes, and rental requests — all in one place.</p>
    </div>
    <nav class="bs-category-tabs" aria-label="Filter by occasion">
      <a class="bs-category-tab {{ !$selected ? 'is-active' : '' }}" href="{{ route('home') }}#collection">All dresses</a>
      @foreach($categories as $category)
        <a class="bs-category-tab {{ $selected === $category->slug ? 'is-active' : '' }}" href="{{ route('home', ['occasion' => $category->slug]) }}#collection">{{ $category->name }}</a>
      @endforeach
    </nav>
    <div class="bs-product-grid">
      @forelse($dresses as $dress)
        <article class="bs-product">
          <a class="bs-product-photo" href="{{ route('dresses.show', $dress->slug) }}" aria-label="View {{ $dress->name }} and reserve dates">
            @if($dress->image_url)
              <img src="{{ $dress->image_url }}" alt="{{ $dress->name }}" loading="lazy">
            @endif
            <span class="bs-product-view" aria-hidden="true">VIEW DRESS ↗</span>
          </a>
          <div class="bs-product-details">
            <div>
              <span class="bs-product-category">{{ strtoupper($dress->categories->pluck('name')->join(' · ') ?: $dress->category->name) }} · SIZE {{ strtoupper($dress->size) }}</span>
              <h3><a href="{{ route('dresses.show', $dress->slug) }}">{{ $dress->name }}</a></h3>
            </div>
            <div class="bs-product-price">
              @if((float) $dress->rental_price > 0)
                ₱{{ number_format((float)$dress->rental_price, 0) }}<small>/ 3 DAYS</small>
              @else
                <span class="bs-ask-price">PRICE ON REQUEST</span>
              @endif
            </div>
          </div>
        </article>
      @empty
        <p class="bs-empty">No dresses in this occasion category yet. <a href="{{ route('home') }}#collection">Explore all dresses</a>.</p>
      @endforelse
    </div>
  </div>
</section>

<section class="bs-philosophy" aria-labelledby="bs-philosophy-heading">
  <div class="bs-philosophy-photo">
    <img src="{{ asset('images/dresses/daphne-l-cream-01.png') }}" alt="Daphne cream gown from The Borrow Studio" loading="lazy">
  </div>
  <div class="bs-philosophy-copy">
    <span class="bs-kicker">AN INVITATION TO DRESS UP</span>
    <h2 id="bs-philosophy-heading">The moment is yours.<br><em>The dress can be borrowed.</em></h2>
    <p>Whether it's a debut, a wedding, graduation, or a beautiful night out, we believe the right dress makes every occasion a little more special.</p>
    <a href="#collection" class="bs-underline-link">FIND YOUR DRESS <span aria-hidden="true">↗</span></a>
  </div>
</section>

<section class="bs-process bs-container" id="how-it-works">
  <div class="bs-section-heading bs-process-heading">
    <div><span class="bs-kicker">03 — THE EXPERIENCE</span><h2>How it works</h2></div>
    <p>A simple way to make your next special occasion effortless.</p>
  </div>
  <div class="bs-process-grid">
    <article><span class="bs-process-number">01</span><h3>Choose your dress</h3><p>Browse the collection and find the style and size that fit your occasion.</p></article>
    <article><span class="bs-process-number">02</span><h3>Request your dates</h3><p>Choose your requested courier delivery date; your standard 3-day return date is calculated automatically. Track your request using the booking reference.</p></article>
    <article><span class="bs-process-number">03</span><h3>Wear &amp; return</h3><p>Our team confirms availability and payment offline. Wear your dress, then coordinate the return courier. The refundable deposit is collected before dispatch.</p></article>
  </div>
</section>

<section class="bs-ending">
  <span class="bs-kicker">YOUR NEXT MOMENT STARTS HERE</span>
  <h2>Something beautiful<br>is waiting for you.</h2>
  <a href="#collection" class="bs-ending-button">BROWSE DRESSES <span aria-hidden="true">↗</span></a>
</section>
@endsection
