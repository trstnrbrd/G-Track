{{--
    The frame for every error page (404, 403, 419, 429, 500, 503).

    Deliberately standalone: no app shell, no Alpine, and nothing that touches
    the database — not even auth()->check(), because sessions live in MySQL. An
    error page has to render when the database is the thing that's broken.
    The one button goes to "/", which already sends a signed-in user to the
    Dashboard and anyone else to Login.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="robots" content="noindex">
        <title>@yield('title') · GTrack</title>

        <script>
            (function () {
                var saved = localStorage.getItem('gtrack-theme') || 'system';
                var dark = saved === 'dark' ||
                    (saved === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                document.documentElement.classList.toggle('dark', dark);
            })();
        </script>

        <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('logo.png') }}">
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@100..900&family=Geist+Mono:wght@100..900&display=swap" rel="stylesheet" />
        @vite(['resources/css/app.css'])
    </head>
    <body class="antialiased bg-canvas">
        <main class="flex min-h-screen flex-col items-center justify-center px-6 py-12 pb-safe">
            <div class="w-full max-w-sm text-center">

                <img src="{{ asset('logo.png') }}" alt="GTrack" class="mx-auto h-10 w-10">

                <p class="mt-8 font-mono text-sm text-gray-600">@yield('code')</p>
                <h1 class="mt-2 text-2xl font-semibold tracking-tight text-gray-900">@yield('title')</h1>
                <p class="mt-3 text-sm leading-relaxed text-gray-600">@yield('message')</p>

                <div class="mt-8">
                    @hasSection('action')
                        @yield('action')
                    @else
                        <a href="{{ url('/') }}"
                           class="inline-flex h-12 w-full items-center justify-center rounded-xl bg-gcash-600 px-6 text-sm font-semibold text-white transition hover:bg-gcash-700">
                            Back to GTrack
                        </a>
                    @endif
                </div>
            </div>
        </main>
    </body>
</html>
