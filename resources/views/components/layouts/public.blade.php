@props(['title' => null])
@php($navigation = \App\Support\Navigation::items())
{{-- On every page, not only editable ones: wire:navigate is too late to load these. --}}
@php($canEditPages = auth()->user()?->can('update', \App\Models\Page::class) ?? false)

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ $title ? $title.' · ' : '' }}{{ config('app.name') }}</title>

        <link rel="icon" href="/favicon.ico" sizes="32x32">
        <link rel="icon" href="{{ asset(config('brand.icon')) }}" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        @if (\App\Enums\Feature::PhoneNotifications->enabled())
            <link rel="manifest" href="{{ route('manifest') }}">
            <meta name="apple-mobile-web-app-title" content="{{ config('app.name') }}">
        @endif

        @fonts
        @if ($canEditPages)
            @filamentStyles
            @vite('resources/css/filament/public-editor.css')
        @endif
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
        @fluxAppearance
        {{ $head ?? '' }}
    </head>
    <body class="min-h-screen bg-zinc-50 text-zinc-800 antialiased dark:bg-zinc-900 dark:text-zinc-200">
        <flux:header container class="border-b border-zinc-200 bg-white py-2 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:dropdown class="lg:hidden" position="bottom" align="start">
                <flux:button variant="ghost" icon="bars-2" aria-label="Menu" />

                <flux:menu>
                    {{-- Phones have no room for it beside the logo. --}}
                    @if (\App\Enums\Feature::Search->enabled())
                        <flux:menu.item :href="route('search')" icon="magnifying-glass" class="sm:hidden" wire:navigate>Search</flux:menu.item>
                    @endif
                    @foreach ($navigation as $item)
                        @if ($item['children'])
                            <flux:menu.group :heading="$item['label']">
                                @foreach ($item['children'] as $child)
                                    <flux:menu.item :href="$child['url']" :aria-current="$child['current'] ? 'page' : null" :wire:navigate="$child['navigate']">{{ $child['label'] }}</flux:menu.item>
                                @endforeach
                            </flux:menu.group>
                        @else
                            <flux:menu.item :href="$item['url']" :aria-current="$item['current'] ? 'page' : null" :wire:navigate="$item['navigate']">{{ $item['label'] }}</flux:menu.item>
                        @endif
                    @endforeach
                </flux:menu>
            </flux:dropdown>

            {{-- The logo spells out the name, so phones drop the text beside it. --}}
            <flux:brand :href="route('home')" :name="config('app.name')" :aria-label="config('app.name')" class="me-4 h-14 min-w-0 max-sm:[&>div:last-child]:hidden" wire:navigate>
                <x-slot:logo class="h-14">
                    <img src="{{ asset(config('brand.logo')) }}" alt="" width="62" height="56" class="h-14 w-auto">
                </x-slot:logo>
            </flux:brand>

            <flux:navbar class="-mb-px max-lg:hidden">
                @foreach ($navigation as $item)
                    @if ($item['children'])
                        <flux:dropdown>
                            <flux:navbar.item :current="$item['current']" icon:trailing="chevron-down">{{ $item['label'] }}</flux:navbar.item>

                            <flux:navmenu>
                                @foreach ($item['children'] as $child)
                                    <flux:navmenu.item :href="$child['url']" :aria-current="$child['current'] ? 'page' : null" :wire:navigate="$child['navigate']">{{ $child['label'] }}</flux:navmenu.item>
                                @endforeach
                            </flux:navmenu>
                        </flux:dropdown>
                    @else
                        <flux:navbar.item :href="$item['url']" :current="$item['current']" :wire:navigate="$item['navigate']">{{ $item['label'] }}</flux:navbar.item>
                    @endif
                @endforeach
            </flux:navbar>

            <flux:spacer />

            @if (\App\Enums\Feature::Search->enabled())
                <a href="{{ route('search') }}" class="me-2 rounded-lg p-2 hover:bg-zinc-800/5 max-sm:hidden dark:hover:bg-white/15" aria-label="Search" wire:navigate>
                    <flux:icon.magnifying-glass class="size-5" />
                </a>
            @endif

            @auth
                @php($unread = auth()->user()->unreadNotifications()->count())
                <a href="{{ route('notifications.index') }}" class="relative me-2 rounded-lg p-2 hover:bg-zinc-800/5 dark:hover:bg-white/15" aria-label="Notifications{{ $unread ? ", {$unread} unread" : '' }}">
                    <flux:icon.bell class="size-5" />
                    @if ($unread)
                        <span class="absolute -end-0.5 -top-0.5 min-w-4 rounded-full bg-red-600 px-1 text-center text-[0.65rem] leading-4 font-semibold text-white" aria-hidden="true">{{ min($unread, 99) }}</span>
                    @endif
                </a>

                <flux:dropdown position="bottom" align="end">
                    <flux:profile :name="auth()->user()->name" :avatar="auth()->user()->getFilamentAvatarUrl()" />

                    <flux:menu>
                        @foreach (\Filament\Facades\Filament::getPanels() as $panel)
                            @if (auth()->user()->canAccessPanel($panel))
                                <flux:menu.item :href="$panel->getUrl()">
                                    {{ \App\Support\PanelLinks::label($panel) }}
                                </flux:menu.item>
                            @endif
                        @endforeach

                        @if (\App\Enums\Feature::Messages->enabled())
                            <flux:menu.item :href="route('messages.index')">Messages</flux:menu.item>
                        @endif
                        <flux:menu.item :href="auth()->user()->notificationChoicesUrl()">Email choices</flux:menu.item>

                        <flux:menu.separator />

                        <form method="POST" action="{{ route('filament.member.auth.logout') }}">
                            @csrf
                            <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">Sign out</flux:menu.item>
                        </form>
                    </flux:menu>
                </flux:dropdown>
            @else
                <div class="flex gap-2">
                    <flux:button variant="ghost" size="sm" :href="route('sign-in', request()->routeIs('home') ? [] : ['next' => request()->getRequestUri()])">Sign in</flux:button>
                    <flux:button variant="primary" size="sm" :href="route('join', request()->routeIs('home') ? [] : ['next' => request()->getRequestUri()])">Join</flux:button>
                </div>
            @endauth
        </flux:header>

        <flux:main container>
            {{ $slot }}
        </flux:main>

        <flux:footer container class="border-t border-zinc-200 dark:border-zinc-700">
            <flux:text size="sm">&copy; {{ now()->year }} {{ config('app.name') }}</flux:text>
        </flux:footer>

        @include('filament.impersonation-bar')
        <x-push-sign-out />

        @if ($canEditPages)
            @livewire('notifications')
        @endif

        @livewireScripts
        @if ($canEditPages)
            @filamentScripts
        @endif
        @fluxScripts
        @stack('scripts')
    </body>
</html>
