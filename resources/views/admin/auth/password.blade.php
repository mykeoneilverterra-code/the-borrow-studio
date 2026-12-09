<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">
  <meta name="theme-color" content="#2b2622">
  <title>{{ $reset ? 'Reset Password' : 'Forgot Password' }} · The Borrow Studio</title>
  <link rel="stylesheet" href="{{ asset('css/the-borrow-admin.css') }}?v=luxe-20261103">
  <link rel="stylesheet" href="{{ asset('css/tbs-auth-recovery.css') }}?v=1">
</head>
<body class="login-screen recovery-screen">
  <main class="login-panel"><div class="login-content">
    <div class="login-mark">T<span>B</span>S <i>✦</i></div>
    <p class="eyebrow">THE BORROW STUDIO / PRIVATE ACCESS</p>
    @if($reset)
      <h1>Choose a new <em>password.</em></h1>
      <p class="muted login-description">Create a new password of at least 12 characters to regain access to your studio account.</p>
    @else
      <h1>Forgot your <em>password?</em></h1>
      <p class="muted login-description">Enter your registered staff email. If your account is active, we will send you a secure reset link.</p>
    @endif
    @if(session('status'))<div class="flash success" role="status">{{ session('status') }}</div>@endif
    <form method="POST" action="{{ route($reset ? 'admin.password.update' : 'admin.password.email') }}">
      @csrf
      @if($reset)<input type="hidden" name="token" value="{{ $token }}">@endif
      <label class="field">STAFF EMAIL<input name="email" type="email" required autocomplete="username" value="{{ old('email', $email ?? '') }}" placeholder="Your registered staff email" @if(!$reset) autofocus @endif></label>
      @error('email')<p class="recovery-error" role="alert">{{ $message }}</p>@enderror
      @if($reset)
        <label class="field">NEW PASSWORD<input name="password" type="password" required minlength="12" autocomplete="new-password" placeholder="At least 12 characters" autofocus></label>
        @error('password')<p class="recovery-error" role="alert">{{ $message }}</p>@enderror
        <label class="field">CONFIRM PASSWORD<input name="password_confirmation" type="password" required minlength="12" autocomplete="new-password" placeholder="Repeat your new password"></label>
        @error('token')<p class="recovery-error" role="alert">{{ $message }}</p>@enderror
      @endif
      <button type="submit" class="button-primary full">{{ $reset ? 'RESET PASSWORD' : 'SEND RESET LINK' }} <span aria-hidden="true">↗</span></button>
    </form>
    <p class="login-footnote">Private staff access only. Accounts are created by the studio owner; public registration is disabled.</p>
    <a class="login-home" href="{{ route('admin.login') }}">← BACK TO STAFF LOGIN</a>
  </div></main>
  <aside class="login-art" aria-hidden="true">
    <img src="{{ asset('images/dresses/celeste-l-cream-01.png') }}" alt="">
    <div class="login-art-overlay"></div>
    <span class="login-art-top">THE BORROW STUDIO <span>✦</span> EST. 2026</span>
    <div class="login-art-caption"><span>PRIVATE STUDIO ACCESS</span><h2>Your studio.<br><em>Securely yours.</em></h2><p>ACCOUNT RECOVERY</p></div>
  </aside>
</body>
</html>
