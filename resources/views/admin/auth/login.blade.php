<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
  <meta name="theme-color" content="#2b2622"><title>Administrator Sign In · The Borrow Studio</title>
  <link rel="stylesheet" href="{{ asset('css/the-borrow-admin.css') }}?v=luxe-20261103">
</head>
<body class="login-screen">
  <main class="login-panel">
    <div class="login-content">
      <div class="login-mark">T<span>B</span>S <i>✦</i></div>
      <p class="eyebrow">THE BORROW STUDIO / PRIVATE ACCESS</p>
      <h1>Welcome <em>back.</em></h1>
      <p class="muted login-description">A beautiful business deserves a beautiful place to manage it.</p>
      @if(session('success'))<div class="flash success" role="status">{{ session('success') }}</div>@endif
      @if($errors->any())<div class="flash error" role="alert">{{ $errors->first() }}</div>@endif
      <form method="POST" action="{{ route('admin.authenticate') }}">@csrf
        <label class="field">EMAIL ADDRESS<input type="email" name="email" required autofocus autocomplete="username" value="{{ old('email') }}" placeholder="Your admin email"></label>
        <label class="field">PASSWORD<input type="password" name="password" required autocomplete="current-password" placeholder="Your secure password"></label>
        <button type="submit" class="button-primary full">ENTER YOUR STUDIO <span aria-hidden="true">↗</span></button>
      </form>
      <a class="login-home" href="{{ route('admin.password.request') }}">FORGOT PASSWORD?</a>
      <p class="login-footnote">Private staff access only. Accounts are created by the studio owner; public registration is disabled.</p>
      <a class="login-home" href="{{ route('home') }}">← RETURN TO THE COLLECTION</a>
    </div>
  </main>
  <aside class="login-art" aria-hidden="true">
    <img src="{{ asset('images/dresses/celeste-l-cream-01.png') }}" alt="">
    <div class="login-art-overlay"></div>
    <span class="login-art-top">THE BORROW STUDIO <span>✦</span> EST. 2026</span>
    <div class="login-art-caption"><span>A COLLECTION OF BEAUTIFUL MOMENTS</span><h2>Elegance is<br><em>in the details.</em></h2><p>CURATED OCCASIONWEAR RENTALS</p></div>
  </aside>
</body>
</html>
