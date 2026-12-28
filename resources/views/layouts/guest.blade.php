<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#183D32">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="PENRO Foreshore Monitoring and Management System">

    <title>{{ $title ?? config('app.name') }}</title>

    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-full bg-parchment-100 font-sans text-ink-900 antialiased">
    <main class="grid min-h-screen lg:grid-cols-[1.05fr_1fr]">
        <section class="relative hidden overflow-hidden bg-penro-900 px-10 py-12 text-parchment-100 lg:flex lg:flex-col xl:px-16">
            <svg class="pointer-events-none absolute inset-0 h-full w-full" viewBox="0 0 640 900" fill="none" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
                <circle cx="520" cy="160" r="260" stroke="#C5A66A" stroke-opacity="0.14" stroke-width="1.5" />
                <circle cx="520" cy="160" r="190" stroke="#C5A66A" stroke-opacity="0.12" stroke-width="1.5" />
                <circle cx="520" cy="160" r="120" stroke="#C5A66A" stroke-opacity="0.1" stroke-width="1.5" />
                <path d="M-40 640C80 600 160 700 280 660S480 580 700 640" stroke="#C5A66A" stroke-opacity="0.2" stroke-width="1.5" />
                <path d="M-40 700C80 660 160 760 280 720S480 640 700 700" stroke="#C5A66A" stroke-opacity="0.14" stroke-width="1.5" />
                <path d="M-40 760C80 720 160 820 280 780S480 700 700 760" stroke="#C5A66A" stroke-opacity="0.1" stroke-width="1.5" />
                <path d="M-40 820C80 780 160 880 280 840S480 760 700 820" stroke="#C5A66A" stroke-opacity="0.07" stroke-width="1.5" />
            </svg>

            <div class="relative flex items-center gap-3">
                <x-brand-mark class="h-12 w-12" />

                <div>
                    <p class="text-[0.62rem] font-semibold uppercase tracking-[0.26em] text-gold-400">PENRO</p>
                    <p class="text-sm font-semibold leading-tight text-white">Foreshore Monitoring</p>
                    <p class="text-[0.7rem] leading-tight text-parchment-100/55">&amp; Management System</p>
                </div>
            </div>

            <div class="relative my-auto max-w-xl py-16">
                <p class="text-[0.65rem] font-semibold uppercase tracking-[0.22em] text-gold-400">
                    Provincial Environment and Natural Resources Office
                </p>

                <h1 class="mt-5 text-3xl font-semibold leading-[1.15] text-white xl:text-[2.6rem]">
                    Foreshore monitoring with a single, accountable record.
                </h1>

                <p class="mt-5 max-w-lg text-sm leading-relaxed text-parchment-100/70">
                    Track foreshore applications and appraisal records across municipalities, barangays,
                    and CENRO jurisdictions in one verified workspace.
                </p>

                <div class="mt-10 space-y-5">
                    <div class="flex items-start gap-3.5">
                        <span class="mt-0.5 grid h-9 w-9 shrink-0 place-items-center rounded-lg border border-white/10 bg-white/5 text-gold-400">
                            <x-icon name="shield-check" :size="17" />
                        </span>
                        <div>
                            <p class="text-sm font-medium text-white">Accountable access</p>
                            <p class="mt-0.5 text-xs leading-relaxed text-parchment-100/60">
                                One designated administrator, with sign-in activity recorded for audit.
                            </p>
                        </div>
                    </div>

                    <div class="flex items-start gap-3.5">
                        <span class="mt-0.5 grid h-9 w-9 shrink-0 place-items-center rounded-lg border border-white/10 bg-white/5 text-gold-400">
                            <x-icon name="database" :size="17" />
                        </span>
                        <div>
                            <p class="text-sm font-medium text-white">Verified records</p>
                            <p class="mt-0.5 text-xs leading-relaxed text-parchment-100/60">
                                Missing values stay blank. Records are never padded with guessed figures.
                            </p>
                        </div>
                    </div>

                    <div class="flex items-start gap-3.5">
                        <span class="mt-0.5 grid h-9 w-9 shrink-0 place-items-center rounded-lg border border-white/10 bg-white/5 text-gold-400">
                            <x-icon name="map-pin" :size="17" />
                        </span>
                        <div>
                            <p class="text-sm font-medium text-white">Provincial scope</p>
                            <p class="mt-0.5 text-xs leading-relaxed text-parchment-100/60">
                                Organized by municipality, barangay, and CENRO jurisdiction.
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="relative flex items-center gap-3 border-t border-white/10 pt-6 text-[0.68rem] text-parchment-100/45">
                <span class="h-px w-8 bg-gold-500/60"></span>
                <p>Authorized personnel only. All activity is subject to audit.</p>
            </div>
        </section>

        <section
            class="flex min-h-screen flex-col bg-cover bg-center bg-no-repeat"
            style="background-image: url('{{ asset('images/foreshore-login-bg-layers.svg') }}')">
            <header class="flex items-center gap-3 border-b border-line-200 px-5 py-4 sm:px-8 lg:hidden">
                <x-brand-mark class="h-10 w-10" />

                <div>
                    <p class="text-[0.6rem] font-semibold uppercase tracking-[0.22em] text-gold-600">PENRO</p>
                    <p class="text-sm font-semibold leading-tight text-penro-900">Foreshore Monitoring</p>
                    <p class="text-[0.68rem] leading-tight text-ink-500">&amp; Management System</p>
                </div>
            </header>

            <div class="flex flex-1 items-center justify-center px-5 py-10 sm:px-8">
                {{ $slot }}
            </div>

            <footer class="px-5 pb-6 text-center text-[0.68rem] text-ink-500 sm:px-8 lg:text-left">
                <p>&copy; {{ now()->year }} Provincial Environment and Natural Resources Office</p>
            </footer>
        </section>
    </main>

    @livewireScripts
</body>
</html>
