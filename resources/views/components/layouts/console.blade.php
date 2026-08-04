<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? config('app.name', 'ระบบสมัครชมรม') }} — คอนโซล</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-dvh bg-[var(--color-background)] text-[var(--color-text)] antialiased" x-data="{ navOpen: false }">
    {{-- Mobile top bar --}}
    <header class="sticky top-0 z-30 border-b border-[var(--color-border)] bg-[var(--color-surface)]/95 backdrop-blur lg:hidden">
        <div class="flex items-center justify-between gap-3 px-4 py-3">
            <div class="min-w-0">
                <p class="truncate text-base font-semibold text-[var(--color-primary)]">
                    {{ config('app.name', 'ระบบสมัครชมรม') }}
                </p>
                <p class="text-xs text-[var(--color-text-muted)]">คอนโซล</p>
            </div>
            <button
                type="button"
                class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-[var(--radius-md)] border border-[var(--color-border)] bg-[var(--color-surface)] text-[var(--color-secondary)]"
                @click="navOpen = !navOpen"
                :aria-expanded="navOpen.toString()"
                aria-controls="console-mobile-nav"
            >
                <span class="sr-only">เปิด/ปิดเมนู</span>
                <svg x-show="!navOpen" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
                <svg x-cloak x-show="navOpen" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>
        <div
            id="console-mobile-nav"
            x-cloak
            x-show="navOpen"
            x-transition
            class="border-t border-[var(--color-border)] bg-[var(--color-surface)] px-4 py-3"
            @click.outside="navOpen = false"
        >
            <x-console.nav />
            <div class="mt-4 border-t border-[var(--color-border)] pt-3">
                @auth
                    <p class="truncate px-3 text-sm text-[var(--color-text-muted)]">{{ auth()->user()->email ?? auth()->user()->name }}</p>
                    <form method="POST" action="{{ route('logout') }}" class="mt-1">
                        @csrf
                        <button type="submit" class="inline-flex min-h-11 w-full items-center px-3 text-sm font-medium text-[var(--color-text-muted)]">
                            ออกจากระบบ
                        </button>
                    </form>
                @endauth
            </div>
        </div>
    </header>

    <div class="lg:flex lg:min-h-dvh">
        {{-- Desktop sidebar --}}
        <aside class="hidden w-60 shrink-0 border-r border-[var(--color-border)] bg-[var(--color-surface)] lg:flex lg:flex-col">
            <div class="border-b border-[var(--color-border)] px-4 py-4">
                <p class="text-base font-semibold text-[var(--color-primary)]">
                    {{ config('app.name', 'สมัครชมรม') }}
                </p>
                <p class="text-xs text-[var(--color-text-muted)]">คอนโซล</p>
            </div>
            <div class="flex-1 overflow-y-auto px-3 py-4">
                <x-console.nav />
            </div>
            <div class="border-t border-[var(--color-border)] px-3 py-4">
                @auth
                    <p class="truncate px-3 text-sm text-[var(--color-text-muted)]">{{ auth()->user()->email ?? auth()->user()->name }}</p>
                    <form method="POST" action="{{ route('logout') }}" class="mt-1">
                        @csrf
                        <button type="submit" class="inline-flex min-h-11 w-full items-center rounded-[var(--radius-md)] px-3 text-sm font-medium text-[var(--color-text-muted)] hover:bg-[var(--color-border)]/60">
                            ออกจากระบบ
                        </button>
                    </form>
                @endauth
            </div>
        </aside>

        <main class="mx-auto w-full max-w-7xl flex-1 px-4 py-6 md:px-6 lg:px-8">
            {{ $slot }}
        </main>
    </div>

    @livewireScripts
</body>
</html>
