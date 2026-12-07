@php
    $user = auth()->user();
    $links = [
        ['Dashboard', 'grid-1x2', 'admin.dashboard', request()->routeIs('admin.dashboard'), $user->hasPermission('dashboard.view') || $user->hasPermission('orders.view') || $user->hasPermission('riders.view')],
        ['Orders', 'box-seam', 'admin.orders.index', request()->routeIs('admin.orders.*') && !request()->routeIs('admin.orders.dailyHistory'), $user->hasPermission('orders.view') || $user->hasPermission('orders.manage')],
        ['Order History', 'calendar3', 'admin.orders.dailyHistory', request()->routeIs('admin.orders.dailyHistory'), $user->hasPermission('orders.view') || $user->hasPermission('orders.manage')],
        ['Riders', 'people', 'admin.riders.index', request()->routeIs('admin.riders.*') && !request()->routeIs('admin.riders.settlements'), $user->hasPermission('riders.view') || $user->hasPermission('riders.manage')],
        ['Cities', 'geo-alt', 'admin.cities.index', request()->routeIs('admin.cities.*'), $user->hasPermission('cities.manage')],
        ['COD Collections', 'cash-stack', 'admin.riders.settlements', request()->routeIs('admin.riders.settlements'), $user->hasPermission('riders.settle') || $user->hasPermission('riders.manage')],
        ['Online Payments', 'credit-card', 'admin.payments.online', request()->routeIs('admin.payments.online'), $user->hasPermission('orders.view') || $user->hasPermission('orders.manage')],
        ['Admins', 'shield-lock', 'admin.admins.index', request()->routeIs('admin.admins.*'), $user->hasPermission('admins.manage')],
        ['Password', 'key', 'admin.password.form', request()->routeIs('admin.password.form'), true],
    ];
@endphp
<nav class="admin-nav" aria-label="Admin navigation">
    @foreach($links as [$label, $icon, $route, $current, $allowed])
        @if($allowed)
            <a class="admin-nav-link {{ $current ? 'is-current' : '' }}" href="{{ route($route) }}"
               @if($current) aria-current="page" @endif>
                <x-admin.icon :name="$icon" /><span>{{ $label }}</span>
            </a>
        @endif
    @endforeach
</nav>
<form class="admin-signout" method="POST" action="{{ route('logout') }}">
    @csrf
    <button type="submit" class="admin-nav-link">
        <x-admin.icon name="box-arrow-right" /><span>Sign out</span>
    </button>
</form>
