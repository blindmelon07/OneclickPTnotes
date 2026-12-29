<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        {{-- The address holds a private link: keep it out of search engines and other sites' logs. --}}
        <meta name="robots" content="noindex, nofollow" />
        <meta name="referrer" content="same-origin" />
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white antialiased dark:bg-zinc-800">
        <main class="mx-auto w-full max-w-2xl space-y-6 p-4 sm:p-8">
            <x-app-logo-icon class="mx-auto size-20" />
            {{ $slot }}
        </main>

        @fluxScripts
    </body>
</html>
