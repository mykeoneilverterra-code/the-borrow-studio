<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#302720">
<title>@yield('title','Management') | The Borrow Studio</title>
<link rel="stylesheet" href="{{ asset('css/the-borrow-admin.css') }}?v=studio-v3-compact-v4">
@stack('styles')
</head>
<body class="tbs-admin-body">
<a class="skip-link" href="#main-content">Skip to content</a>
  <svg class="svg-sprite" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false">
    <symbol id="tbs-grid" viewBox="0 0 24 24"><rect x="3.5" y="3.5" width="7" height="7" rx="1"/><rect x="13.5" y="3.5" width="7" height="7" rx="1"/><rect x="3.5" y="13.5" width="7" height="7" rx="1"/><rect x="13.5" y="13.5" width="7" height="7" rx="1"/></symbol>
    <symbol id="tbs-calendar" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4M17 3v4M3 10h18M8 15h3M8 18h7"/></symbol>
    <symbol id="tbs-hanger" viewBox="0 0 24 24"><path d="M9 6.5a3 3 0 1 1 5 2.3c-1 .8-2 1.2-2 2.7v.4l8.4 5a1.5 1.5 0 0 1-.8 2.8H4.4a1.5 1.5 0 0 1-.8-2.8l8.4-5"/></symbol>
    <symbol id="tbs-external" viewBox="0 0 24 24"><path d="M8 16 19 5M10 5h9v9"/></symbol>
    <symbol id="tbs-arrow" viewBox="0 0 24 24"><path d="M4 12h16M14 6l6 6-6 6"/></symbol>
    <symbol id="tbs-wallet" viewBox="0 0 24 24"><rect x="3" y="6" width="18" height="14" rx="2"/><path d="M3 9h18M15 15h3M6 6V4h12"/></symbol>
    <symbol id="tbs-check" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="m8 12 2.5 2.5L16 9"/></symbol>
    <symbol id="tbs-bag" viewBox="0 0 24 24"><path d="M4 9h16l-1.5 12h-13L4 9Z"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></symbol>
    <symbol id="tbs-search" viewBox="0 0 24 24"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></symbol>
    <symbol id="tbs-shield" viewBox="0 0 24 24"><path d="M12 2.5 20 6v6c0 4.6-3.1 7.6-8 9.5-4.9-1.9-8-4.9-8-9.5V6L12 2.5Z"/><path d="m9 12 2 2 4-4"/></symbol>
    <symbol id="tbs-clock" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l4 2"/></symbol>
    <symbol id="tbs-log-out" viewBox="0 0 24 24"><path d="M10 4H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h5M14 16l4-4-4-4M8 12h10"/></symbol>
  </svg>

<div class="admin-shell">
<aside class="admin-sidebar" aria-label="Studio navigation">
  <div>
    <a class="admin-brand" href="{{ route('admin.dashboard') }}">
      <span class="brand-monogram">TBS</span><span class="brand-name">The Borrow <em>Studio</em></span>
      <span class="brand-subtitle">MANAGEMENT CONSOLE</span>
    </a>
    <p class="side-caption">WORKSPACE</p>
    <nav class="admin-nav" aria-label="Primary">
      @foreach([
        ['admin.dashboard','Overview','admin.dashboard'],
        ['admin.rentals.index','Smart bookings','admin.rentals.*'],
        ['admin.studio.calendar','Availability calendar','admin.studio.calendar'],
        ['admin.dresses.index','Dress collection','admin.dresses.*'],
        ['admin.studio.units','Physical inventory','admin.studio.units*'],
        ['admin.studio.model-photos','Model photo review','admin.studio.model-photos*'],
        ['admin.studio.payments','Payments & deposits','admin.studio.payments'],
        ['admin.studio.customers','Customers','admin.studio.customers'],
        ['admin.studio.reports','Reports','admin.studio.reports'],
        ['admin.studio.settings','Settings','admin.studio.settings'],
      ] as [$route,$label,$pattern])
        <a href="{{ route($route) }}" class="{{ request()->routeIs($pattern) ? 'active':'' }}" @if(request()->routeIs($pattern)) aria-current="page" @endif>{{ $label }}</a>
      @endforeach
      @if(auth()->user()->borrow_role === 'owner')
        <a href="{{ route('admin.studio.staff.index') }}" class="{{ request()->routeIs('admin.studio.staff.*') ? 'active':'' }}">Staff permissions</a>
        <a href="{{ route('admin.studio.audit') }}" class="{{ request()->routeIs('admin.studio.audit') ? 'active':'' }}">Audit log</a>
      @endif
    </nav>
    <p class="side-caption">STORE</p>
    <nav class="admin-nav"><a href="{{ route('home') }}" target="_blank" rel="noopener noreferrer">Open storefront ↗</a></nav>
  </div>
  <div class="sidebar-bottom">
    <div class="admin-user"><span class="user-avatar">{{ strtoupper(mb_substr(auth()->user()->name ?? 'A',0,1)) }}</span>
      <span class="admin-user-meta"><strong>{{ auth()->user()->name }}</strong><small>{{ ucfirst(auth()->user()->borrow_role ?? 'Staff') }}</small></span>
    </div>
    <form method="POST" action="{{ route('admin.logout') }}">@csrf<button type="submit" class="sign-out">Sign out ↗</button></form>
  </div>
</aside>
<div class="admin-page">
<header class="admin-topbar"><div class="topbar-location"><strong>THE BORROW STUDIO</strong> <span>/</span> @yield('section_label','OVERVIEW')</div>
<div class="topbar-meta">{{ now('Asia/Manila')->format('F j, Y') }} · Private portal</div></header>
<main id="main-content" class="admin-main">
@if(session('success'))<div class="flash success" role="status">{{ session('success') }}</div>@endif
@if(session('warning'))<div class="flash warning" role="status">{{ session('warning') }}</div>@endif
@if(session('error'))<div class="flash error" role="alert">{{ session('error') }}</div>@endif
@if($errors->any())<div class="flash error" role="alert"><strong>Please review:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@yield('content')
</main>
<footer class="admin-footer">© {{ now()->year }} The Borrow Studio <span>Private rental management · Philippine time</span></footer>
</div></div>
@stack('scripts')
</body></html>
