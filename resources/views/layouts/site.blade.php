<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#f4f0eb">
  <meta name="description" content="The Borrow Studio — occasionwear rentals curated for your most memorable celebrations. Browse dresses, select dates and request a reservation.">
  <title>@yield('title', 'The Borrow Studio — Luxury Dress Rentals')</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Jost:wght@300;400;500;600&family=Italiana&family=Playfair+Display:ital,wght@0,400;0,500;1,400&display=swap" rel="stylesheet">
  @vite(['resources/css/app.css', 'resources/css/boutique.css', 'resources/css/collection-editorial.css', 'resources/js/app.js', 'resources/js/collection-editorial.js'])
</head>
<body class="boutique-site">
  <a class="bs-skip-link" href="#main-content">Skip to main content</a>
  <header class="bs-header">
    <div class="bs-header-inner">
      <a class="bs-wordmark" href="{{ route('home') }}" aria-label="The Borrow Studio home">
        <span>THE BORROW</span><small>STUDIO</small>
      </a>
      <button class="bs-mobile-toggle" id="nav-toggle" aria-label="Open navigation" aria-controls="nav-links" aria-expanded="false">MENU <span>☰</span></button>
      <nav class="bs-nav" id="nav-links" aria-label="Main navigation">
        <a href="{{ route('collection.index') }}">THE COLLECTION</a>
        <a href="{{ route('home') }}#how-it-works">HOW IT WORKS</a>
        <a href="{{ route('home') }}#about">ABOUT US</a>
        <a href="{{ route('booking.track') }}">TRACK BOOKING</a>
      </nav>
      <a class="bs-header-cta" href="{{ route('collection.index') }}">RESERVE A DRESS <span aria-hidden="true">↗</span></a>
    </div>
  </header>

  <main id="main-content" tabindex="-1">@yield('content')</main>

  <footer class="bs-footer" id="story">
    <div class="bs-footer-inner">
      <div class="bs-footer-primary">
        <p class="bs-kicker">THE BORROW STUDIO</p>
        <h2>Beautiful moments.<br><em>Thoughtfully dressed.</em></h2>
        <p>The Borrow Studio is an online dress-rental service with courier delivery and return arrangements. We do not currently offer a physical showroom, walk-in fittings, or studio pickup.</p>
      </div>
      <div class="bs-footer-links">
        <p class="bs-kicker">EXPLORE</p>
        <a href="{{ route('collection.index') }}">View the collection</a>
        <a href="{{ route('home') }}#how-it-works">How renting works</a>
        <a href="{{ route('home') }}#about">About Us</a>
        <a href="{{ route('booking.track') }}">Track your booking</a>
      </div>
    </div>
    <div class="bs-footer-bottom"><span>© {{ date('Y') }} THE BORROW STUDIO</span><span>MADE FOR MOMENTS THAT MATTER</span></div>
  </footer>
</body>
</html>
