<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#f7f3ee">
<title>@yield('title','Workspace') | The Borrow Studio</title>
<link rel="stylesheet" href="{{ asset('css/the-borrow-admin.css') }}?v=studio-v3-compact-v4">
<link rel="stylesheet" href="{{ asset('css/tbs-admin-focus.css') }}?v=4">
@stack('styles')
@yield('styles')
</head>
<body class="neo-body">
<a class="neo-skip" href="#main-content">Skip to content</a>
<div class="neo-shell">
  <aside class="neo-sidebar" aria-label="Admin navigation">
    <a class="neo-brand" href="{{ route('admin.dashboard') }}" aria-label="The Borrow Studio dashboard">
      <span class="neo-mark">TBS</span><span class="neo-brand-name">The Borrow <em>Studio</em><small>ADMIN WORKSPACE</small></span>
    </a>
    <p class="neo-nav-label">OPERATIONS</p>
    @include('admin.focus.navigation')
    <div class="neo-side-bottom">
      <details class="neo-tools"><summary>More tools &amp; settings <span>⌄</span></summary>
        <div class="neo-more-links">
          <a href="{{ route('admin.studio.payments') }}">Payments &amp; deposits</a>
          <a href="{{ route('admin.studio.customers') }}">Customers</a>
          <a href="{{ route('admin.studio.reports') }}">Reports</a>
          @if(Route::has('admin.studio.extensions'))<a href="{{ route('admin.studio.extensions') }}">Extension requests</a>@endif
          @if(Route::has('admin.studio.notifications'))<a href="{{ route('admin.studio.notifications') }}">Activity &amp; alerts</a>@endif
          @if(auth()->user()->borrow_role === 'owner')
            <a href="{{ route('admin.studio.staff.index') }}">Staff &amp; permissions</a>
            <a href="{{ route('admin.studio.audit') }}">Audit history</a>
          @endif
          <a href="{{ route('admin.studio.settings') }}">Studio settings</a>
        </div>
      </details>
      <a class="neo-store" href="{{ route('home') }}" target="_blank" rel="noopener noreferrer">Open customer website <span>↗</span></a>
      <div class="neo-profile"><span class="neo-avatar">{{ strtoupper(mb_substr(auth()->user()->name ?? 'A',0,1)) }}</span><span><strong>{{ auth()->user()->name }}</strong><small>{{ ucfirst(auth()->user()->borrow_role ?? 'Staff') }} · Existing account</small></span></div>
      <form method="POST" action="{{ route('admin.logout') }}">@csrf<button class="neo-signout" type="submit">Sign out</button></form>
    </div>
  </aside>
  <div class="neo-main">
    <header class="neo-topbar">
      <div class="neo-top-left"><span class="neo-top-location">THE BORROW STUDIO</span><span class="neo-divider">/</span><span>@yield('section_label','WORKSPACE')</span></div>
      <div class="neo-top-right"><span>{{ now('Asia/Manila')->format('M j, Y') }}</span><span class="neo-account-dot" aria-hidden="true"></span><strong>{{ auth()->user()->name }}</strong></div>
      <details class="neo-mobile"><summary>☰ &nbsp; Menu</summary><div class="neo-mobile-inner">@include('admin.focus.navigation')<a href="{{ route('admin.studio.payments') }}">Payments &amp; deposits</a><a href="{{ route('admin.studio.settings') }}">Settings</a></div></details>
    </header>
    <main class="neo-content" id="main-content">
      @if(session('success'))<div class="neo-notice good" role="status">{{ session('success') }}</div>@endif
      @if(session('warning'))<div class="neo-notice" role="status">{{ session('warning') }}</div>@endif
      @if(session('error'))<div class="neo-notice bad" role="alert">{{ session('error') }}</div>@endif
      @if($errors->any())<div class="neo-notice bad" role="alert"><strong>Please review:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
      @yield('content')
    </main>
    <footer class="neo-footer">© {{ now()->year }} The Borrow Studio <span>Secure admin workspace · Philippine time</span></footer>
  </div>
</div>
@stack('scripts')
@yield('scripts')
</body></html>
