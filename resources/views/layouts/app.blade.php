<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? config('app.name') }} - Editor</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    @fluxAppearance
    @stack('styles')
</head>

<body class="min-h-screen bg-white dark:bg-zinc-800 antialiased">
    <flux:sidebar sticky collapsible="mobile"
        class="bg-zinc-50 dark:bg-zinc-900 border-r border-zinc-200 dark:border-zinc-700">
        <flux:sidebar.header>
            <flux:sidebar.brand>
                Pluma <span class="ml-1.5 text-xs font-normal text-zinc-500 dark:text-zinc-400">{{ \Composer\InstalledVersions::getPrettyVersion('nuzkito/pluma') }}</span>
            </flux:sidebar.brand>

            <flux:sidebar.collapse class="lg:hidden" />
        </flux:sidebar.header>

        <flux:navlist>
            <flux:navlist.item href="{{ route('pages.index') }}" class="pl-10" wire:navigate>Pages</flux:navlist.item>
            <flux:navlist.item href="{{ route('tags.index') }}" icon="tag" wire:navigate>Tags</flux:navlist.item>
            <flux:navlist.item href="{{ route('types.index') }}" icon="squares-2x2" wire:navigate>Types</flux:navlist.item>
            <flux:navlist.item href="{{ route('settings.index') }}" icon="cog-6-tooth" wire:navigate>Settings</flux:navlist.item>
        </flux:navlist>

        <flux:spacer />

    </flux:sidebar>

    <flux:header class="lg:hidden">
        <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />
    </flux:header>

    <flux:main class="flex-1 overflow-y-auto p-6">
        {{ $slot }}
    </flux:main>

    <flux:toast.group>
        <flux:toast />
    </flux:toast.group>

    @livewireScripts
    @fluxScripts
    @stack('scripts')
</body>

</html>
