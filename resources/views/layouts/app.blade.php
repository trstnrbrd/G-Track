<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        {{-- Keeps the login alive while the app is open (resources/js/app.js). --}}
        <meta name="gtrack-keepalive" content="{{ route('keep-alive') }}">

        <title>{{ config('app.name', 'GTrack') }}</title>

        {{-- Apply the saved device theme before the page paints, preventing a light flash. --}}
        <script>
            (function () {
                var savedTheme = localStorage.getItem('gtrack-theme') || 'system';
                var isDark = savedTheme === 'dark' ||
                    (savedTheme === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                document.documentElement.classList.toggle('dark', isDark);

                window.setGTrackTheme = function (theme) {
                    localStorage.setItem('gtrack-theme', theme);
                    document.documentElement.classList.toggle(
                        'dark',
                        theme === 'dark' || (theme === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches)
                    );
                };
            })();
        </script>

        <!-- Favicon -->
        <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('logo.png') }}?v={{ time() }}">
        <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('logo.png') }}?v={{ time() }}">
        <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('logo.png') }}?v={{ time() }}">
        <link rel="shortcut icon" href="{{ asset('logo.png') }}?v={{ time() }}">

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        {{-- Variable fonts: one request covers every weight. The families are named
             in tailwind.config.js, the single source of truth. --}}
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@100..900&family=Geist+Mono:wght@100..900&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])

        {{-- SweetAlert2 for alerts & confirmations --}}
        <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

        {{-- Entrance animation (inline so it applies before first paint, even in Vite dev mode) --}}
        <style>
            @keyframes gtRise {
                from { opacity: 0; transform: translateY(18px); }
                to   { opacity: 1; transform: translateY(0); }
            }
            .js-rise {
                opacity: 0;
                animation: gtRise 0.55s cubic-bezier(0.22, 1, 0.36, 1) forwards;
            }
            .js-rise:nth-child(1) { animation-delay: 0.05s; }
            .js-rise:nth-child(2) { animation-delay: 0.12s; }
            .js-rise:nth-child(3) { animation-delay: 0.19s; }
            .js-rise:nth-child(4) { animation-delay: 0.26s; }
            .js-rise:nth-child(5) { animation-delay: 0.33s; }
            .js-rise:nth-child(6) { animation-delay: 0.40s; }
        </style>
    </head>
    <body class="antialiased bg-canvas">
        @include('partials.loader')

        @php
            $firstName = explode(' ', trim(Auth::user()->name))[0];
            $nav = [
                ['label' => 'Dashboard',      'url' => route('dashboard'), 'active' => request()->routeIs('dashboard'),
                 'icon' => 'M2.25 12l8.954-8.955a1.5 1.5 0 012.122 0L21 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75'],
                ['label' => 'History',        'url' => route('history'), 'active' => request()->routeIs('history'),
                 'icon' => 'M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z'],
                ['label' => 'Balance',        'url' => route('balance'), 'active' => request()->routeIs('balance'),
                 'icon' => 'M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3M3.75 6h16.5a1.5 1.5 0 011.5 1.5v9a1.5 1.5 0 01-1.5 1.5H3.75a1.5 1.5 0 01-1.5-1.5v-9A1.5 1.5 0 013.75 6z'],
                ['label' => 'Store',          'url' => route('store'), 'active' => request()->routeIs('store'),
                 'icon' => 'M15.75 10.5V6a3.75 3.75 0 10-7.5 0v4.5m11.356-1.993l1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 01-1.12-1.243l1.264-12A1.125 1.125 0 015.513 7.5h12.974c.576 0 1.059.435 1.119 1.007zM8.625 10.5a.375.375 0 11-.75 0 .375.375 0 01.75 0zm7.5 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z'],
            ];
            // Owner-only pages. The routes are guarded by the `owner` middleware;
            // this just keeps the links out of staff's way.
            if (Auth::user()->isSuperAdmin()) {
                $nav[] = ['label' => 'Capital',        'url' => route('capital'), 'active' => request()->routeIs('capital'),
                    'icon' => 'M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0zm3 0h.008v.008H18V10.5zm-12 0h.008v.008H6V10.5z'];
                $nav[] = ['label' => 'User Management', 'url' => route('user-management'), 'active' => request()->routeIs('user-management'),
                    'icon' => 'M15 19.128a9.38 9.38 0 002.625.372 9.337 9.337 0 004.121-.952 4.125 4.125 0 00-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 018.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0111.964-3.07M12 6.375a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zm8.25 2.25a2.625 2.625 0 11-5.25 0 2.625 2.625 0 015.25 0z'];
            }
            $activeLabel = match (true) {
                request()->routeIs('settings') => 'Settings',
                request()->routeIs('search') => 'Search',
                default => collect($nav)->firstWhere('active', true)['label'] ?? 'Dashboard',
            };

            // Mobile bottom bar: 4 primary tabs + a "More" sheet for the rest
            $primaryNav = array_slice($nav, 0, 4);
            $moreNav    = array_slice($nav, 4);
            $moreActive = collect($moreNav)->contains('active', true) || request()->routeIs('settings');
        @endphp

        {{-- ===== Sidebar (desktop only) ===== --}}
        <aside class="hidden lg:flex lg:flex-col fixed inset-y-0 left-0 w-64 bg-surface border-r border-gray-100 z-40">

            {{-- Logo --}}
            <div class="h-16 flex items-center px-5 border-b border-gray-100">
                <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5">
                    <img src="{{ asset('logo.png') }}" alt="GTrack" class="w-8 h-8">
                    <span class="brand-wordmark text-xl text-gray-900">GTrack</span>
                </a>
            </div>

            {{-- Nav links --}}
            <nav class="flex-1 px-3 py-4 space-y-1 overflow-y-auto">
                @foreach ($nav as $item)
                    <a href="{{ $item['url'] }}"
                       class="group flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-medium transition-all duration-200 ease-out
                              {{ $item['active']
                                  ? 'bg-gcash-50 text-gcash-700'
                                  : 'text-gray-500 hover:bg-gray-50 hover:text-gray-800' }}">
                        <svg class="w-5 h-5 shrink-0"
                             fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}"/>
                        </svg>
                        {{ $item['label'] }}
                    </a>
                @endforeach
            </nav>
        </aside>

        {{-- ===== Main area ===== --}}
        <div class="lg:pl-64 min-h-screen flex flex-col">

            {{-- Topbar --}}
            <header class="sticky top-0 z-30 h-16 bg-surface/90 backdrop-blur border-b border-gray-100 flex items-center justify-between px-4 lg:px-8">
                <h1 class="text-lg font-bold text-gray-900">{{ $activeLabel }}</h1>

                <div class="flex items-center gap-2 lg:gap-4">

                {{-- Global search (SearchController). Desktop: a box, focused with "/".
                     Phone: an icon to the search page, which has its own box. --}}
                <form method="GET" action="{{ route('search') }}" role="search" class="hidden lg:block">
                    <label for="global-search" class="sr-only">Search transactions</label>
                    <div class="relative">
                        <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"/>
                        </svg>
                        <input id="global-search" type="search" name="q" value="{{ request()->routeIs('search') ? request('q') : '' }}"
                               maxlength="50" autocomplete="off" placeholder="Reference, number or amount"
                               x-data
                               @keydown.window.slash="if (! ['INPUT', 'TEXTAREA', 'SELECT'].includes($event.target.tagName) && ! $event.target.isContentEditable) { $event.preventDefault(); $el.focus(); $el.select(); }"
                               class="h-9 w-72 rounded-lg border border-gray-200 bg-gray-50 pl-9 pr-8 text-sm text-gray-900 placeholder-gray-400 focus:border-gcash-500 focus:ring-2 focus:ring-gcash-500">
                        <kbd class="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 rounded border border-gray-200 px-1.5 text-[11px] font-sans text-gray-400">/</kbd>
                    </div>
                </form>
                <a href="{{ route('search') }}" aria-label="Search"
                   class="lg:hidden flex h-11 w-11 items-center justify-center rounded-full text-gray-600 hover:bg-gray-100 {{ request()->routeIs('search') ? 'bg-gray-100' : '' }}">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z"/>
                    </svg>
                </a>

                {{-- Account dropdown --}}
                <div x-data="{ open: false }" class="relative">
                    <button @click="open = !open"
                            class="w-11 h-11 lg:w-9 lg:h-9 rounded-full flex items-center justify-center font-semibold text-white bg-gcash-600 transition hover:bg-gcash-700 focus:outline-none focus:ring-2 focus:ring-gcash-300 focus:ring-offset-2"
                            :class="open ? 'ring-gcash-400' : 'ring-gcash-300'"
                            :aria-expanded="open"
                            aria-haspopup="true">
                        {{ strtoupper(substr($firstName, 0, 1)) }}
                    </button>
                    <div x-show="open" x-cloak @click.outside="open = false"
                         x-transition:enter="transition ease-out duration-200"
                         x-transition:enter-start="opacity-0 scale-95 -translate-y-2"
                         x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                         x-transition:leave="transition ease-in duration-150"
                         x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                         x-transition:leave-end="opacity-0 scale-95 -translate-y-2"
                         class="absolute right-0 mt-2 w-52 bg-surface rounded-xl shadow-xl ring-1 ring-black/5 py-1.5 z-40 origin-top-right">
                        <div class="px-4 py-2.5 border-b border-gray-100">
                            <p class="text-sm font-semibold text-gray-800 truncate">{{ Auth::user()->name }}</p>
                            <p class="text-xs text-gray-400 capitalize">{{ str_replace('_', ' ', Auth::user()->role) }}</p>
                        </div>
                        <div class="py-1">
                            {{-- Settings --}}
                            <a href="{{ route('settings') }}" class="group flex items-center gap-2.5 px-4 py-2 text-sm text-gray-600 hover:bg-gray-50 hover:text-gray-900 transition">
                                <svg class="w-4 h-4 text-gray-400 group-hover:text-gray-600 transition-transform duration-300 group-hover:rotate-90" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.324.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.431l-1.003.827c-.293.24-.438.613-.43.992a6.759 6.759 0 010 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.57 6.57 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.28c-.09.543-.56.941-1.11.941h-2.594c-.55 0-1.02-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.431l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 010-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.087.22-.128.332-.183.582-.495.644-.869l.214-1.281z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                </svg>
                                Settings
                            </a>
                            {{-- Log out (opens confirmation modal) --}}
                            <button type="button" @click="open = false; $dispatch('open-logout')"
                                    class="group w-full flex items-center gap-2.5 px-4 py-2 text-sm text-red-600 hover:bg-red-50 transition">
                                <svg class="w-4 h-4 transition-transform duration-200 group-hover:translate-x-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15M12 9l-3 3m0 0l3 3m-3-3h12.75"/>
                                </svg>
                                Log out
                            </button>
                        </div>
                    </div>
                </div>
                </div>
            </header>

            {{-- Page content (extra bottom space on mobile for the tab bar) --}}
            <main class="flex-1 pb-20 lg:pb-0">
                {{ $slot }}
            </main>
        </div>

        {{-- ===== Mobile bottom tab bar ===== --}}
        <div x-data="{ moreOpen: false }" class="lg:hidden">

            {{-- "More" bottom sheet --}}
            <div x-show="moreOpen" x-cloak class="fixed inset-0 z-50">
                <div x-show="moreOpen" x-transition.opacity @click="moreOpen = false" class="absolute inset-0 bg-black/40"></div>
                <div x-show="moreOpen"
                     x-transition:enter="transition ease-out duration-300"
                     x-transition:enter-start="translate-y-full" x-transition:enter-end="translate-y-0"
                     x-transition:leave="transition ease-in duration-200"
                     x-transition:leave-start="translate-y-0" x-transition:leave-end="translate-y-full"
                     class="absolute bottom-0 inset-x-0 bg-surface rounded-t-3xl p-4 pb-safe-sheet">
                    <div class="w-10 h-1 bg-gray-200 rounded-full mx-auto mb-4"></div>
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide px-2 mb-2">More</p>
                    @foreach ($moreNav as $item)
                        <a href="{{ $item['url'] }}"
                           class="flex items-center gap-3 px-3 py-3 rounded-xl text-sm font-medium
                                  {{ $item['active'] ? 'bg-gcash-50 text-gcash-700' : 'text-gray-600 hover:bg-gray-50' }}">
                            <svg class="w-5 h-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}"/>
                            </svg>
                            {{ $item['label'] }}
                        </a>
                    @endforeach

                    {{-- Settings + Log out live here so they're a thumb away on the phone --}}
                    <a href="{{ route('settings') }}"
                       class="flex items-center gap-3 px-3 py-3 rounded-xl text-sm font-medium
                              {{ request()->routeIs('settings') ? 'bg-gcash-50 text-gcash-700' : 'text-gray-600 hover:bg-gray-50' }}">
                        <svg class="w-5 h-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.324.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.431l-1.003.827c-.293.24-.438.613-.43.992a6.759 6.759 0 010 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.57 6.57 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.28c-.09.543-.56.941-1.11.941h-2.594c-.55 0-1.02-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.431l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 010-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.087.22-.128.332-.183.582-.495.644-.869l.214-1.281z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                        </svg>
                        Settings
                    </a>
                    <div class="mt-2 border-t border-gray-100">
                        <button type="button" @click="moreOpen = false; $dispatch('open-logout')"
                                class="w-full flex items-center gap-3 px-3 py-3 rounded-xl text-sm font-medium text-red-600 hover:bg-red-50">
                            <svg class="w-5 h-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15M12 9l-3 3m0 0l3 3m-3-3h12.75"/>
                            </svg>
                            Log out
                        </button>
                    </div>
                </div>
            </div>

            {{-- Tab bar --}}
            <nav class="fixed bottom-0 inset-x-0 bg-surface border-t border-gray-100 z-40 flex pb-safe">
                @foreach ($primaryNav as $item)
                    <a href="{{ $item['url'] }}"
                       class="relative flex-1 flex flex-col items-center justify-center gap-1 py-2.5 transition
                              {{ $item['active'] ? 'text-gcash-600' : 'text-gray-400' }}">
                        @if ($item['active'])
                            <span class="absolute top-0 w-8 h-[3px] rounded-b-full bg-gcash-600"></span>
                        @endif
                        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7">
                            <path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}"/>
                        </svg>
                        <span class="text-[10px] font-medium">{{ $item['label'] }}</span>
                    </a>
                @endforeach

                {{-- More tab --}}
                <button @click="moreOpen = true"
                        class="relative flex-1 flex flex-col items-center justify-center gap-1 py-2.5 transition
                               {{ $moreActive ? 'text-gcash-600' : 'text-gray-400' }}">
                    <svg class="w-6 h-6" fill="currentColor" viewBox="0 0 24 24">
                        <path d="M6 10.5a1.5 1.5 0 100 3 1.5 1.5 0 000-3zM12 10.5a1.5 1.5 0 100 3 1.5 1.5 0 000-3zM18 10.5a1.5 1.5 0 100 3 1.5 1.5 0 000-3z"/>
                    </svg>
                    <span class="text-[10px] font-medium">More</span>
                </button>
            </nav>
        </div>

        {{-- ===== Logout confirmation modal ===== --}}
        <div x-data="{ open: false }" @open-logout.window="open = true" x-show="open" x-cloak
             @keydown.escape.window="open = false"
             class="fixed inset-0 z-[60] flex items-center justify-center p-4">

            {{-- Overlay --}}
            <div x-show="open" x-transition.opacity
                 @click="open = false"
                 class="absolute inset-0 bg-black/50 backdrop-blur-sm"></div>

            {{-- Dialog --}}
            <div x-show="open"
                 x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0 scale-95 translate-y-3"
                 x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                 x-transition:leave="transition ease-in duration-150"
                 x-transition:leave-start="opacity-100 scale-100"
                 x-transition:leave-end="opacity-0 scale-95"
                 class="relative bg-surface rounded-xl shadow-2xl w-full max-w-sm p-6 text-center">

                <div class="w-14 h-14 rounded-full bg-red-50 flex items-center justify-center mx-auto mb-4">
                    <svg class="w-7 h-7 text-red-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15M12 9l-3 3m0 0l3 3m-3-3h12.75"/>
                    </svg>
                </div>

                <h3 class="text-lg font-bold text-gray-900 mb-1">Log out?</h3>
                <p class="text-sm text-gray-500 mb-6">Are you sure you want to log out of your account?</p>

                <div class="flex gap-3">
                    <button type="button" @click="open = false"
                            class="flex-1 py-2.5 rounded-xl font-semibold text-gray-600 bg-gray-100 hover:bg-gray-200 transition active:scale-95">
                        Cancel
                    </button>
                    <form method="POST" action="{{ route('logout') }}" class="flex-1">
                        @csrf
                        <button type="submit"
                                class="w-full py-2.5 rounded-xl font-semibold text-white bg-red-500 hover:bg-red-600 shadow-md transition active:scale-95">
                            Log out
                        </button>
                    </form>
                </div>
            </div>
        </div>

        {{-- Fire any server-side SweetAlert flashed from a controller --}}
        @if (session('swal'))
            <script>
                document.addEventListener('DOMContentLoaded', function () {
                    Swal.fire(Object.assign({ confirmButtonColor: '#1F5AE0' }, @json(session('swal'))));
                });
            </script>
        @endif
    </body>
</html>
