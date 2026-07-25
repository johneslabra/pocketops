@php
    /**
     * Application shell.
     *
     * Navigation is driven by this array so unbuilt phases render as disabled
     * entries with the phase they land in, instead of dead links.
     */
    $nav = [
        ['label' => 'Dashboard',  'icon' => 'grid',      'route' => 'dashboard', 'phase' => null],
        ['label' => 'Services',   'icon' => 'stack',     'route' => null,        'phase' => 4],
        ['label' => 'Processes',  'icon' => 'activity',  'route' => null,        'phase' => 5],
        ['label' => 'Files',      'icon' => 'folder',    'route' => null,        'phase' => 6],
        ['label' => 'Logs',       'icon' => 'list',      'route' => null,        'phase' => 6],
        ['label' => 'Git',        'icon' => 'branch',    'route' => null,        'phase' => 7],
        ['label' => 'Projects',   'icon' => 'box',       'route' => null,        'phase' => 7],
        ['label' => 'API Keys',   'icon' => 'key',       'route' => null,        'phase' => 8],
        ['label' => 'OpenClaw',   'icon' => 'cpu',       'route' => null,        'phase' => 8],
        ['label' => 'System',     'icon' => 'hardware',  'route' => null,        'phase' => 9],
        ['label' => 'Terminal',   'icon' => 'terminal',  'route' => null,        'phase' => 10],
        ['label' => 'Settings',   'icon' => 'gear',      'route' => null,        'phase' => 9],
    ];
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-bs-theme="{{ config('pocketops.ui.theme', 'dark') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0b0f14">
    <title>{{ $title ?? 'Dashboard' }} · {{ config('pocketops.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body>
    <div class="po-shell">

        {{-- Sidebar: static on desktop, offcanvas on a phone --}}
        <aside class="po-sidebar offcanvas-lg offcanvas-start" tabindex="-1" id="po-sidebar">
            <div class="po-brand">
                <span class="po-brand__mark">PO</span>
                <span class="po-brand__text">
                    {{ config('pocketops.name') }}
                    <small>v{{ config('pocketops.version') }}</small>
                </span>
                <button class="btn-close d-lg-none ms-auto" data-bs-dismiss="offcanvas" data-bs-target="#po-sidebar" aria-label="Close"></button>
            </div>

            <nav class="po-nav" aria-label="Main">
                @foreach ($nav as $item)
                    @if ($item['route'])
                        <a href="{{ route($item['route']) }}"
                           class="po-nav__item {{ request()->routeIs($item['route']) ? 'is-active' : '' }}"
                           @if (request()->routeIs($item['route'])) aria-current="page" @endif>
                            <x-ui.icon :name="$item['icon']" />
                            <span>{{ $item['label'] }}</span>
                        </a>
                    @else
                        <span class="po-nav__item is-disabled" aria-disabled="true">
                            <x-ui.icon :name="$item['icon']" />
                            <span>{{ $item['label'] }}</span>
                            <small class="po-nav__phase">P{{ $item['phase'] }}</small>
                        </span>
                    @endif
                @endforeach
            </nav>

            <div class="po-sidebar__footer">
                @php $driver = app(\App\Contracts\PlatformDriver::class); @endphp
                <div class="po-driver-chip po-driver-chip--{{ $driver->name() }}">
                    <span class="po-dot"></span>
                    {{ $driver->name() }}
                </div>
                @if ($driver->name() === 'stub')
                    <p class="po-sidebar__note">Synthetic data — development host</p>
                @endif
            </div>
        </aside>

        <div class="po-main">
            <header class="po-topbar">
                <button class="btn btn-sm po-icon-btn d-lg-none" type="button"
                        data-bs-toggle="offcanvas" data-bs-target="#po-sidebar" aria-controls="po-sidebar">
                    <x-ui.icon name="menu" />
                    <span class="visually-hidden">Open navigation</span>
                </button>

                <h1 class="po-topbar__title">{{ $title ?? 'Dashboard' }}</h1>

                <div class="po-topbar__actions">
                    @auth
                        <div class="dropdown">
                            <button class="po-avatar" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                {{ auth()->user()->initials() }}
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li class="dropdown-header">
                                    {{ auth()->user()->name }}
                                    <div class="text-body-secondary small">{{ auth()->user()->email }}</div>
                                </li>
                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <form method="POST" action="{{ route('logout') }}">
                                        @csrf
                                        <button type="submit" class="dropdown-item">Sign out</button>
                                    </form>
                                </li>
                            </ul>
                        </div>
                    @endauth
                </div>
            </header>

            <main class="po-content">
                {{ $slot }}
            </main>
        </div>
    </div>

    @livewireScripts
</body>
</html>
