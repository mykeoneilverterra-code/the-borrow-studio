<nav class="neo-nav" aria-label="Daily operations">
<a class="{{ request()->routeIs('admin.dashboard') ? 'is-active' : '' }}" href="{{ route('admin.dashboard') }}"><span class="neo-ico">◫</span> Today <span class="neo-nav-trail">›</span></a>
<a class="{{ request()->routeIs('admin.rentals.*') ? 'is-active' : '' }}" href="{{ route('admin.rentals.index') }}"><span class="neo-ico">▤</span> Bookings <span class="neo-nav-trail">›</span></a>
<a class="{{ request()->routeIs('admin.studio.calendar') ? 'is-active' : '' }}" href="{{ route('admin.studio.calendar') }}"><span class="neo-ico">▦</span> Calendar <span class="neo-nav-trail">›</span></a>
<a class="{{ request()->routeIs('admin.studio.deliveries') ? 'is-active' : '' }}" href="{{ route('admin.studio.deliveries') }}"><span class="neo-ico">↺</span> Deliveries &amp; returns <span class="neo-nav-trail">›</span></a>
<a class="{{ request()->routeIs('admin.dresses.*') || request()->routeIs('admin.studio.units*') ? 'is-active' : '' }}" href="{{ route('admin.dresses.index') }}"><span class="neo-ico">◇</span> Dresses &amp; stock <span class="neo-nav-trail">›</span></a>
@can('viewAny', \App\Models\Category::class)
<a class="{{ request()->routeIs('admin.categories.*') ? 'is-active' : '' }}" href="{{ route('admin.categories.index') }}"><span class="neo-ico">▧</span> Categories <span class="neo-nav-trail">›</span></a>
@endcan
</nav>
