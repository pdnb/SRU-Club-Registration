<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? config('app.name', 'ระบบสมัครชมรม มรส.') }}</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body
    class="min-h-dvh bg-[var(--color-background)] text-[var(--color-text)] antialiased"
    data-presence
    @if (! empty($presenceClubId)) data-club-id="{{ $presenceClubId }}" @endif
>
    <header class="sticky top-0 z-30 border-b border-[var(--color-border)] bg-[var(--color-surface)]/95 backdrop-blur">
        <div class="mx-auto flex {{ !empty($wide) ? 'max-w-4xl' : 'max-w-2xl' }} items-center justify-between gap-3 px-4 py-3 md:px-6">
            <a href="{{ route('clubs.index') }}" class="text-base font-semibold text-[var(--color-primary)]">
                {{ config('app.name', 'ระบบสมัครชมรม') }}
            </a>
            <nav class="flex flex-wrap items-center justify-end gap-1 text-sm sm:gap-2">
                @auth
                    @if (auth()->user()->canAccessStaffConsole())
                        <a href="{{ route('staff.dashboard') }}" class="inline-flex min-h-11 items-center px-2 font-medium text-[var(--color-secondary)]">
                            คอนโซล
                        </a>
                    @endif
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="inline-flex min-h-11 items-center px-2 font-medium text-[var(--color-text-muted)]">
                            ออกจากระบบ
                        </button>
                    </form>
                @else
                    <a href="{{ route('my-registration') }}" class="inline-flex min-h-11 items-center px-2 font-medium text-[var(--color-secondary)]">
                        ชมรมของฉัน
                    </a>
                @endauth
            </nav>
        </div>
    </header>

    <main class="mx-auto w-full {{ !empty($wide) ? 'max-w-4xl' : 'max-w-2xl' }} px-4 pt-4 md:px-6 {{ ($padBottom ?? true) ? 'pb-28' : 'pb-8' }}">
        {{ $slot }}
    </main>

    @livewireScripts
</body>
</html>
