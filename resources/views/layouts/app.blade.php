<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- Theme before first paint: saved choice (light, dark, system), following the OS live for system. --}}
    <script nonce="{{ $cspNonce ?? '' }}">(function(){var d=document.documentElement,q=matchMedia('(prefers-color-scheme: dark)'),m='system';try{m=localStorage.getItem('crm-theme')||'system'}catch(e){}function a(){d.setAttribute('data-bs-theme',m==='dark'||(m==='system'&&q.matches)?'dark':'light')}a();q.addEventListener('change',function(){if(m==='system')a()});window.crmTheme={mode:function(){return m},set:function(v){m=v;try{localStorage.setItem('crm-theme',v)}catch(e){}a()}}})();</script>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Dashboard') | {{ setting('site_name', config('app.name')) }}</title>
    <link rel="icon" type="image/png" href="{{ favicon_url() }}">
    <link rel="apple-touch-icon" href="{{ asset('assets/brand/favicon-192.png') }}">
    <meta name="theme-color" content="#9446cf">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/core@1.0.0/dist/css/tabler.min.css">
    <link rel="stylesheet" href="{{ asset('assets/app/app.css') }}?v={{ filemtime(public_path('assets/app/app.css')) }}">
</head>
<body>
@php
    $me = auth()->user();
    $nav = [
        'Work' => [
            ['dashboard', 'Dashboard', 'home', 'dashboard', null],
            ['deals.index', 'Sales', 'receipt', 'deals.*', null],
            ($me->isManager() && ! $me->runsInstalls()) ? null : ['installations', 'Installations', 'wrench', 'installations', 'installations'],
            ['customers.index', 'Clients', 'store', 'customers.*', null],
        ],
    ];
    $nav['Work'] = array_values(array_filter($nav['Work']));
    if ($me->isEngineer()) {
        $nav['Work'][] = ['engineers.me', 'My work and costs', 'briefcase', 'engineers.show', 'my-work'];
    }
    if ($me->isSales()) {
        $nav['Work'][] = ['sellers.me', 'My sales', 'award', 'sellers.show', null];
    }
    if ($me->isEngineer() || $me->runsInstalls()) {
        $nav['Work'][] = ['feedback.index', 'Feedback', 'star', 'feedback.*', null];
    }
    if ($me->can('sales-pages')) {
        $office = $me->can('manage');
        $nav['Money'] = array_values(array_filter([
            ['payments.index', 'Payments', 'wallet', 'payments.*', null],
            $office ? ['expenses.index', 'Install costs', 'coins', 'expenses.*', 'expenses'] : null,
            ['sellers.index', 'Sales team', 'award', 'sellers.*', null],
            $office ? ['engineers.index', 'Engineers', 'wrench', 'engineers.*', null] : null,
            ['reports', 'Reports', 'chart', 'reports', null],
        ]));
        if ($office) {
            $nav['Setup'] = [['resource.index', 'Devices', 'printer', 'resource.*', null, 'products']];
        }
    }
    if ($me->can('suppliers')) {
        $nav['Money'][] = ['suppliers.index', 'Suppliers', 'truck', ['suppliers.*', 'purchases.*', 'challans.*'], null];
    }
    if ($me->can('people')) {
        $nav['Setup'][] = ['users.index', $me->can('team') ? 'Team' : 'Sales staff', 'users', 'users.*', null];
    }
    if ($me->is_superadmin) {
        $nav['Setup'][] = ['permissions.edit', 'Permissions', 'lock', 'permissions.*', null];
    }
    if ($me->can('activity')) {
        $nav['Setup'][] = ['activity.index', 'Activity', 'pulse', 'activity.*', null];
    }
    if ($me->can('settings')) {
        $nav['Setup'][] = ['settings', 'Settings', 'settings', 'settings*', null];
    }
@endphp
@php
    $brand = setting('site_name', config('app.name'));
    $canSell = $me->can('create', \App\Models\Deal::class);
    $tabs = [
        ['dashboard', 'Home', 'home', 'dashboard', null],
        ['deals.index', 'Sales', 'receipt', 'deals.index', null],
        ['installations', 'Installs', 'wrench', 'installations', 'installations'],
    ];
    if ($me->isManager() && ! $me->runsInstalls()) {
        $tabs = array_values(array_filter($tabs, fn ($tab) => $tab[0] !== 'installations'));
    }
    if ($me->isEngineer()) {
        $tabs[] = ['engineers.me', 'My work', 'briefcase', 'engineers.show', 'my-work'];
    }
@endphp
{{-- With notifications required, every page checks they are still on in this browser. --}}
<div class="shell {{ $me->isViewOnly() ? 'is-view-only' : '' }}" x-data="shell" :class="shellClass" @if (session('push_ok') && ! session('push_unsupported')) data-push-forget="{{ route('push.forget', [], false) }}" @endif>
    <aside class="side" id="side" aria-label="Main menu">
        <div class="side-head">
            <a href="{{ route('dashboard') }}" class="brand" aria-label="{{ $brand }}, home">
                <img src="{{ logo_url() }}" alt="" class="brand-logo when-light-img" width="111" height="40">
                <img src="{{ logo_dark_url() }}" alt="" class="brand-logo when-dark-img" width="111" height="40">
            </a>
            <button type="button" class="icon-btn side-close" @click="closeNav" aria-label="Close menu">{!! icon('x') !!}</button>
        </div>
        <nav class="side-nav" id="side-nav" data-sync>
            @foreach ($nav as $section => $links)
                @unless ($loop->first)<div class="side-section">{{ $section }}</div>@endunless
                @foreach ($links as $link)
                    @php
                        [$routeName, $label, $iconName, $pattern, $badgeKey] = $link;
                        $param = $link[5] ?? null;
                        // Devices and Suppliers share the list routes; the resource tells them apart.
                        $active = request()->routeIs(...(array) $pattern) && (! $param || request()->route('resource') === $param);
                        $badge = $badgeKey ? ($navBadges[$badgeKey] ?? 0) : 0;
                    @endphp
                    <a class="side-link {{ $active ? 'is-active' : '' }}" href="{{ $param ? route($routeName, $param) : route($routeName) }}" @if ($active) aria-current="page" @endif>
                        {!! icon($iconName) !!}<span>{{ $label }}</span>
                        @if ($badge)<span class="count-pill" title="Due today or earlier">{{ $badge }}</span>@endif
                    </a>
                @endforeach
            @endforeach
        </nav>
    </aside>
    <div class="side-overlay" @click="closeNav" x-show="navOpen" x-cloak></div>

    <div class="main">
        @if ($me->isViewOnly())
            <div class="view-only-note">This is a view-only account: you can see every report, but not change anything.</div>
        @endif
        @if ($impersonator)
            <div class="viewing-as d-print-none" role="status">
                <span>{!! icon('eye') !!} Viewing as <strong>{{ $me->name }}</strong> ({{ $me->role->label() }}). Everything you do is saved under their name.</span>
                <form method="POST" action="{{ route('impersonate.stop') }}" x-data="ajaxForm" x-on:submit="submit">
                    @csrf
                    <button type="submit" class="btn btn-sm">Back to {{ $impersonator->name }}</button>
                </form>
            </div>
        @endif
        <header class="topbar d-print-none">
            <button type="button" class="icon-btn menu-btn" @click="openNav" aria-label="Open menu" aria-controls="side">{!! icon('menu') !!}</button>
            <a href="{{ route('dashboard') }}" class="brand topbar-brand" aria-label="{{ $brand }}, home">
                <img src="{{ logo_url() }}" alt="" class="brand-logo when-light-img" width="89" height="32">
                <img src="{{ logo_dark_url() }}" alt="" class="brand-logo when-dark-img" width="89" height="32">
            </a>
            <form action="{{ route('deals.index') }}" class="topbar-search" :class="searchClass" role="search" data-no-ajax>
                <span class="search-icon">{!! icon('search') !!}</span>
                <input type="search" name="q" class="form-control" placeholder="Find a client by name, shop or phone" aria-label="Search sales" autocomplete="off">
            </form>
            <div class="topbar-actions">
                <button type="button" class="icon-btn search-btn" @click="toggleSearch" aria-label="Search">{!! icon('search') !!}</button>
                @if ($canSell)
                    <a href="{{ route('deals.create') }}" class="btn btn-primary new-sale-btn">{!! icon('plus') !!} <span>New sale</span></a>
                @endif
                {{-- data-sync: the unread count follows every in-page load (region in ui.js). --}}
                <a href="{{ route('notifications.index') }}" class="icon-btn bell-btn" id="bell" data-sync title="Notifications">
                    {!! icon('bell') !!}<span class="visually-hidden">Notifications{{ $unreadNotices ? ', '.$unreadNotices.' unread' : '' }}</span>@if ($unreadNotices)<span class="bell-count" aria-hidden="true">{{ $unreadNotices > 99 ? '99+' : $unreadNotices }}</span>@endif
                </a>
                <div class="dropdown" x-data="themeMenu">
                    <button type="button" class="icon-btn theme-btn" data-bs-toggle="dropdown" aria-label="Colour theme" title="Colour theme">
                        {!! icon('sun', 'icon when-light') !!}{!! icon('moon', 'icon when-dark') !!}
                    </button>
                    <div class="dropdown-menu dropdown-menu-end">
                        <button type="button" class="dropdown-item" :class="lightClass" @click="light">{!! icon('sun') !!} Light</button>
                        <button type="button" class="dropdown-item" :class="darkClass" @click="dark">{!! icon('moon') !!} Dark</button>
                        <button type="button" class="dropdown-item" :class="systemClass" @click="system">{!! icon('monitor') !!} Same as device</button>
                    </div>
                </div>
                <div class="dropdown">
                    <button type="button" class="top-avatar" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Account menu, {{ $me->name }}">
                        @if ($me->avatar)
                            <span class="avatar" style="background-image:url({{ media($me->avatar) }})"></span>
                        @else
                            <span class="avatar">{{ initials($me->name) }}</span>
                        @endif
                    </button>
                    <div class="dropdown-menu dropdown-menu-end user-menu">
                        <div class="user-menu-head">
                            @if ($me->avatar)
                                <span class="avatar" style="background-image:url({{ media($me->avatar) }})"></span>
                            @else
                                <span class="avatar">{{ initials($me->name) }}</span>
                            @endif
                            <span class="min-w-0">
                                <span class="d-block text-truncate fw-semibold">{{ $me->name }}</span>
                                <span class="d-block small text-muted-2">{{ $me->designation ?: $me->role->label() }}</span>
                                <span class="d-block small text-muted-2 text-truncate">{{ $me->email }}</span>
                            </span>
                        </div>
                        <div class="dropdown-divider"></div>
                        <a class="dropdown-item" href="{{ route('profile') }}">{!! icon('user') !!} My profile</a>
                        @if ($me->isEngineer())
                            <a class="dropdown-item" href="{{ route('engineers.me') }}">{!! icon('briefcase') !!} My work and costs</a>
                        @endif
                        <div class="dropdown-divider"></div>
                        <form method="POST" action="{{ route('logout') }}" data-no-ajax>
                            @csrf
                            <button type="submit" class="dropdown-item user-menu-out">{!! icon('logout') !!} Sign out</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <div x-data="region" data-region="main" class="region is-entering">
            <div class="page-head @yield('head_class') d-print-none">
                <div class="page-head-text">
                    @hasSection('pretitle')<div class="page-kicker">@yield('pretitle')</div>@endif
                    <h1 class="page-h1">@yield('title', 'Dashboard')</h1>
                    @yield('head_extra')
                </div>
                @hasSection('actions')
                    <div class="page-actions">@yield('actions')</div>
                @endif
            </div>
            <div class="page-content">
                @include('partials.alerts')
                @yield('content')
            </div>
        </div>
        <footer class="foot d-print-none">Developed by <a href="https://faraitltd.com" target="_blank" rel="noopener">Fara IT Fusion Ltd.</a></footer>
    </div>

    <nav class="tabbar d-print-none" id="tab-nav" data-sync aria-label="Quick menu">
        @foreach ($tabs as $i => [$routeName, $label, $iconName, $pattern, $badgeKey])
            @if ($i === 2 && $canSell)
                <a href="{{ route('deals.create') }}" class="tab tab-new {{ request()->routeIs('deals.create') ? 'is-active' : '' }}" aria-label="New sale"><span class="tab-plus">{!! icon('plus') !!}</span><span>New</span></a>
            @endif
            @php $badge = $badgeKey ? ($navBadges[$badgeKey] ?? 0) : 0; @endphp
            <a href="{{ route($routeName) }}" class="tab {{ request()->routeIs($pattern) ? 'is-active' : '' }}">
                <span class="tab-icon">{!! icon($iconName) !!}@if ($badge)<span class="tab-badge">{{ $badge > 99 ? '99+' : $badge }}</span>@endif</span>
                <span>{{ $label }}</span>
            </a>
        @endforeach
        <button type="button" class="tab" @click="openNav" aria-controls="side"><span class="tab-icon">{!! icon('menu') !!}</span><span>More</span></button>
    </nav>
</div>

<div class="toasts" id="toasts" aria-live="polite"></div>
@include('partials.confirm-dialog')
<div class="progress-line" aria-hidden="true"></div>

<script src="https://cdn.jsdelivr.net/npm/@tabler/core@1.0.0/dist/js/tabler.min.js"></script>
<script defer src="{{ asset('assets/app/ui.js') }}?v={{ filemtime(public_path('assets/app/ui.js')) }}"></script>
<script defer src="https://cdn.jsdelivr.net/npm/@alpinejs/csp@3.14.9/dist/cdn.min.js"></script>
</body>
</html>
