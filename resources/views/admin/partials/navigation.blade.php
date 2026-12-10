@php
    $user = auth()->user();
@endphp
<nav class="admin-nav" aria-label="Admin navigation">
    @foreach(config('admin_access.sections') as $permission => $section)
        @if($user->hasPermission($permission))
            @php
                $current = request()->routeIs($section['active'] ?? $section['route'])
                    && !(isset($section['except']) && request()->routeIs($section['except']));
            @endphp
            <a class="admin-nav-link {{ $current ? 'is-current' : '' }}" href="{{ route($section['route']) }}"
               @if($current) aria-current="page" @endif>
                <x-admin.icon :name="$section['icon']" /><span>{{ $section['label'] }}</span>
            </a>
        @endif
    @endforeach
    @if($user->isSuperAdmin())
        <a class="admin-nav-link {{ request()->routeIs('admin.admins.*') ? 'is-current' : '' }}" href="{{ route('admin.admins.index') }}"
           @if(request()->routeIs('admin.admins.*')) aria-current="page" @endif>
            <x-admin.icon name="shield-lock" /><span>Admins</span>
        </a>
    @endif
</nav>
<div class="admin-signout">
    <a class="admin-nav-link {{ request()->routeIs('admin.password.form') ? 'is-current' : '' }}" href="{{ route('admin.password.form') }}"
       @if(request()->routeIs('admin.password.form')) aria-current="page" @endif>
        <x-admin.icon name="key" /><span>Change password</span>
    </a>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="admin-nav-link">
            <x-admin.icon name="box-arrow-right" /><span>Sign out</span>
        </button>
    </form>
</div>
