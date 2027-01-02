<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    @include('layouts.partials.head')
</head>

<body class="min-h-screen bg-white dark:bg-zinc-800 antialiased">
    <main class="mx-auto max-w-xl px-6 py-16">
        {{ $slot }}
    </main>

    @livewireScripts
    @fluxScripts
    @stack('scripts')
</body>

</html>
