<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>GTrack</title>

        {{-- Same device theme as the app (layouts/app.blade.php), applied before paint. --}}
        <script>
            (function () {
                var saved = localStorage.getItem('gtrack-theme') || 'system';
                var dark = saved === 'dark' ||
                    (saved === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                document.documentElement.classList.toggle('dark', dark);
            })();
        </script>

        <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('logo.png') }}">
        <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('logo.png') }}">

        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        {{-- Variable fonts: one request covers every weight. The families are named
             in tailwind.config.js, the single source of truth. --}}
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@100..900&family=Geist+Mono:wght@100..900&display=swap" rel="stylesheet" />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="antialiased bg-white">
        @include('partials.loader')

        <div class="min-h-screen lg:flex lg:p-3">

            {{-- ===== Brand panel =====
                 A banner across the top on phones, the left half on a laptop. One
                 element for both, so only one WebGL canvas ever runs.

                 Colors here are arbitrary values (bg-[#…], text-[#…]) on purpose:
                 app.css remaps bg-white / text-gray-* in the dark theme, and this
                 panel is dark in both themes, so it must not be remapped.

                 The fluid is GCash blue only (gcash-800 → 600 → 200): it's the
                 brand accent. Green would say "cash". Behind it, a static gradient
                 stays visible if WebGL is unavailable or motion is reduced. --}}
            <aside class="relative overflow-hidden h-52 rounded-b-[28px] lg:h-auto lg:w-1/2 xl:w-[55%] lg:rounded-2xl text-white"
                   style="background: radial-gradient(120% 90% at 85% 10%, #163C93 0%, #0A1A45 45%, #060E24 100%);">

                <div class="absolute inset-0"
                     data-liquid-ether='{"colors":["#163C93","#1F5AE0","#BACDFB"],"mouseForce":20,"cursorSize":100,"persistence":0.75,"autoDemo":true,"autoSpeed":0.5,"autoIntensity":2.2,"resolution":0.5}'></div>

                <div class="relative z-10 flex h-full flex-col justify-between p-6 lg:p-10 pointer-events-none">

                    {{-- Wordmark --}}
                    <div class="flex items-center gap-2.5">
                        <img src="{{ asset('logo.png') }}" alt="" class="h-8 w-8 lg:h-9 lg:w-9">
                        <span class="text-lg lg:text-xl font-extrabold tracking-tight">GTrack</span>
                    </div>

                    {{-- Headline (laptop gets the longer version + the three steps) --}}
                    <div>
                        <div class="lg:grid lg:grid-cols-[1fr_auto] lg:items-end lg:gap-10">
                            <h1 class="text-[26px] leading-[1.1] lg:text-5xl font-semibold tracking-tight">
                                Every peso,<br>accounted for.
                            </h1>
                            <p class="hidden lg:block max-w-[15rem] text-sm leading-relaxed text-[rgba(255,255,255,0.72)]">
                                The counter logbook for GCash cash in and cash out, with the day's balance in one place.
                            </p>
                        </div>

                        {{-- How a day runs. The highlight walks through the steps; it
                             stays on the first one if the user prefers reduced motion. --}}
                        <ol class="hidden lg:grid grid-cols-3 gap-3 mt-10"
                            x-data="{ step: 0 }"
                            x-init="if (! window.matchMedia('(prefers-reduced-motion: reduce)').matches) setInterval(() => step = (step + 1) % 3, 3200)">
                            @foreach (['Start the day', 'Record cash in & out', 'End the day'] as $i => $label)
                                <li class="flex h-28 flex-col justify-between rounded-2xl border p-4 transition-colors duration-500"
                                    :class="step === {{ $i }}
                                        ? 'bg-[#FFFFFF] border-[#FFFFFF] text-[#0B1220]'
                                        : 'bg-[rgba(255,255,255,0.06)] border-[rgba(255,255,255,0.10)] text-[rgba(255,255,255,0.80)] backdrop-blur-sm'">
                                    <span class="flex h-6 w-6 items-center justify-center rounded-full text-xs font-semibold transition-colors duration-500"
                                          :class="step === {{ $i }} ? 'bg-[#0B1220] text-[#FFFFFF]' : 'bg-[rgba(255,255,255,0.14)] text-[#FFFFFF]'">
                                        {{ $i + 1 }}
                                    </span>
                                    <span class="text-sm font-medium">{{ $label }}</span>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                </div>
            </aside>

            {{-- ===== Form ===== --}}
            <main class="flex flex-1 flex-col items-center justify-center px-6 pt-10 pb-safe lg:pt-12">
                <div class="w-full max-w-sm">
                    {{ $slot }}
                </div>

                <p class="mt-12 mb-6 text-xs text-gray-500">© {{ date('Y') }} GTrack by Tristan &amp; Lhenna</p>
            </main>
        </div>
    </body>
</html>
