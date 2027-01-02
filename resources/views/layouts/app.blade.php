<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#183D32">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="PENRO Foreshore Monitoring and Management System">

    <title>{{ $title ?? config('app.name') }}</title>

    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js', 'resources/js/offline.js'])
    @livewireStyles
</head>

<body class="min-h-full overflow-x-clip bg-parchment-100 font-sans text-ink-900 antialiased">
    <a
        href="#main-content"
        class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-[60] focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-penro-900 focus:shadow-lg">
        Skip to content
    </a>

    <div x-data="{ sidebarOpen: false }" @keydown.escape.window="sidebarOpen = false" class="min-h-screen">
        <div
            x-cloak
            x-show="sidebarOpen"
            x-transition.opacity
            class="fixed inset-0 z-40 bg-penro-950/55 lg:hidden"
            @click="sidebarOpen = false"
            aria-hidden="true"></div>

        <aside
            id="application-sidebar"
            x-bind:class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
            class="fixed inset-y-0 left-0 z-50 flex w-72 max-w-[85vw] flex-col bg-penro-900 text-parchment-100 transition-transform duration-200 ease-out lg:translate-x-0"
            aria-label="Primary navigation">
            <div class="flex items-center gap-3 border-b border-white/10 px-5 py-5">
                <x-brand-mark class="h-11 w-11" />

                <div class="min-w-0 flex-1">
                    <p class="text-[0.62rem] font-semibold uppercase tracking-[0.24em] text-gold-400">PENRO</p>
                    <p class="truncate text-sm font-semibold leading-tight text-white">Foreshore Monitoring</p>
                    <p class="truncate text-[0.68rem] leading-tight text-parchment-100/55">&amp; Management System</p>
                </div>

                <button
                    type="button"
                    class="rounded-lg p-2 text-parchment-100/70 transition hover:bg-white/10 hover:text-white lg:hidden"
                    @click="sidebarOpen = false"
                    aria-label="Close navigation">
                    <x-icon name="x" :size="18" />
                </button>
            </div>

            <nav class="flex-1 overflow-y-auto px-4 py-6">
                <p class="px-2 text-[0.62rem] font-semibold uppercase tracking-[0.2em] text-parchment-100/45">Workspace</p>

                <div class="mt-2 space-y-1">
                    <a
                        href="{{ route('dashboard') }}"
                        wire:navigate
                        class="group flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition {{ request()->routeIs('dashboard') ? 'bg-white/10 text-white shadow-sm' : 'text-parchment-100/70 hover:bg-white/5 hover:text-white' }}"
                        @if (request()->routeIs('dashboard')) aria-current="page" @endif
                        >
                        <x-icon name="layout-dashboard" :size="18" class="{{ request()->routeIs('dashboard') ? 'text-gold-400' : 'text-parchment-100/50 group-hover:text-gold-400' }}" />
                        <span>Dashboard</span>
                    </a>

                    <a
                        href="{{ route('applications.index') }}"
                        wire:navigate
                        class="group flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition {{ request()->routeIs('applications.*') ? 'bg-white/10 text-white shadow-sm' : 'text-parchment-100/70 hover:bg-white/5 hover:text-white' }}"
                        @if (request()->routeIs('applications.*')) aria-current="page" @endif
                        >
                        <x-icon name="file-text" :size="18" class="{{ request()->routeIs('applications.*') ? 'text-gold-400' : 'text-parchment-100/50 group-hover:text-gold-400' }}" />
                        <span>Applications</span>
                    </a>

                    <a
                        href="{{ route('location.index') }}"
                        wire:navigate
                        class="group flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition {{ request()->routeIs('location.*') ? 'bg-white/10 text-white shadow-sm' : 'text-parchment-100/70 hover:bg-white/5 hover:text-white' }}"
                        @if (request()->routeIs('location.*')) aria-current="page" @endif
                        >
                        <x-icon name="map-pin" :size="18" class="{{ request()->routeIs('location.*') ? 'text-gold-400' : 'text-parchment-100/50 group-hover:text-gold-400' }}" />
                        <span>Location Monitoring</span>
                    </a>

                    <a
                        href="{{ route('rental.index') }}"
                        wire:navigate
                        class="group flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition {{ request()->routeIs('rental.*') ? 'bg-white/10 text-white shadow-sm' : 'text-parchment-100/70 hover:bg-white/5 hover:text-white' }}"
                        @if (request()->routeIs('rental.*')) aria-current="page" @endif
                        >
                        <x-icon name="banknote" :size="18" class="{{ request()->routeIs('rental.*') ? 'text-gold-400' : 'text-parchment-100/50 group-hover:text-gold-400' }}" />
                        <span>Rental Monitoring</span>
                    </a>

                    <a
                        href="{{ route('reports.index') }}"
                        wire:navigate
                        class="group flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition {{ request()->routeIs('reports.*') ? 'bg-white/10 text-white shadow-sm' : 'text-parchment-100/70 hover:bg-white/5 hover:text-white' }}"
                        @if (request()->routeIs('reports.*')) aria-current="page" @endif
                        >
                        <x-icon name="chart-bar" :size="18" class="{{ request()->routeIs('reports.*') ? 'text-gold-400' : 'text-parchment-100/50 group-hover:text-gold-400' }}" />
                        <span>Reports</span>
                    </a>
                </div>
            </nav>

            <div class="border-t border-white/10 p-4">
                <div class="flex items-center gap-3 rounded-xl bg-black/10 p-3">
                    <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-gold-500/15 text-sm font-semibold text-gold-400">
                        {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(auth()->user()->name, 0, 1)) }}
                    </span>

                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-white">{{ auth()->user()->name }}</p>
                        <p class="truncate text-xs text-parchment-100/55">{{ auth()->user()->email }}</p>
                    </div>
                </div>

                <form method="POST" action="{{ route('logout') }}" data-logout-form class="mt-3">
                    @csrf

                    <button
                        type="submit"
                        class="flex w-full items-center justify-center gap-2 rounded-xl border border-white/15 px-3 py-2 text-sm font-medium text-parchment-100/80 transition hover:border-white/25 hover:bg-white/5 hover:text-white">
                        <x-icon name="log-out" :size="16" />
                        Sign out
                    </button>
                </form>
            </div>
        </aside>

        <div class="flex min-h-screen min-w-0 flex-col lg:pl-72">
            <header class="sticky top-0 z-30 border-b border-line-200 bg-parchment-50/90 backdrop-blur">
                <div class="flex items-center gap-2 px-4 py-3 sm:gap-3 sm:px-6 lg:px-8">
                    <button
                        type="button"
                        class="-ml-1 shrink-0 rounded-lg p-2 text-ink-600 transition hover:bg-parchment-200/70 hover:text-penro-900 lg:hidden"
                        @click="sidebarOpen = true"
                        aria-controls="application-sidebar"
                        :aria-expanded="sidebarOpen"
                        aria-label="Open navigation">
                        <x-icon name="menu" :size="20" />
                    </button>

                    <div class="min-w-0 flex-1">
                        <p class="truncate text-[0.62rem] font-semibold uppercase tracking-[0.2em] text-ink-500">PENRO Foreshore</p>
                        <p data-header-title class="truncate text-sm font-semibold text-penro-900">{{ $title ?? 'Dashboard' }}</p>
                    </div>

                    <div class="hidden shrink-0 items-center gap-2 rounded-full border border-line-200 bg-white px-3 py-1.5 text-xs font-medium text-ink-600 sm:flex">
                        <x-icon name="calendar" :size="14" class="text-ink-500" />
                        {{ now()->translatedFormat('D, M j, Y') }}
                    </div>

                    <div
                        data-online-pill
                        x-data="{ online: true }"
                        x-init="online = navigator.onLine"
                        @online.window="online = true"
                        @offline.window="online = false"
                        class="inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-1 text-[0.68rem] font-semibold"
                        :class="online ? 'bg-success-50 text-success-600' : 'bg-warning-50 text-warning-600'">
                        <span data-online-pill-dot class="h-1.5 w-1.5 rounded-full" :class="online ? 'bg-success-600' : 'bg-warning-600'"></span>
                        <span data-online-pill-label x-text="online ? 'Online' : 'Offline'">Online</span>
                    </div>

                    <button
                        type="button"
                        id="offline-sync-trigger"
                        data-open-sync
                        class="inline-flex shrink-0 items-center gap-1.5 rounded-full border border-line-200 bg-white px-2.5 py-1 text-xs font-semibold text-penro-900 shadow-sm transition hover:border-penro-800/30 hover:bg-parchment-50"
                        aria-haspopup="dialog"
                        aria-label="Open offline sync and device settings">
                        <x-icon name="refresh-cw" :size="14" class="text-penro-800" />
                        <span data-sync-trigger-label class="hidden md:inline">Sync</span>
                        <span
                            data-sync-trigger-badge
                            hidden
                            class="inline-flex items-center rounded-full bg-warning-50 px-1.5 py-0.5 text-[0.65rem] font-semibold leading-none text-warning-600 ring-1 ring-inset ring-warning-600/20"></span>
                    </button>
                </div>
            </header>

            <div id="offline-banner-root" class="px-4 pt-4 sm:px-6 lg:px-8" hidden></div>
            <div id="offline-sw-update" class="px-4 pt-4 sm:px-6 lg:px-8" hidden></div>

            <main id="main-content" class="min-w-0 flex-1 overflow-x-hidden px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
                {{ $slot }}
            </main>

            <div id="offline-workspace" hidden class="min-w-0 flex-1 overflow-x-hidden px-4 py-6 sm:px-6 lg:px-8 lg:py-8"></div>

            <footer class="border-t border-line-200 px-4 py-4 text-xs text-ink-500 sm:px-6 lg:px-8">
                <p>Provincial Environment and Natural Resources Office &middot; For official use only</p>
            </footer>
        </div>
    </div>

    <div id="offline-modal-root"></div>
    <div id="offline-toast-root" class="pointer-events-none fixed bottom-4 right-4 left-4 z-[70] flex flex-col gap-2 sm:left-auto sm:w-full sm:max-w-sm sm:items-end" aria-live="polite"></div>

    @livewireScripts
</body>

</html>