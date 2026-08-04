<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'สถานะที่นั่งชมรม' }}</title>
    <script>
        (function () {
            try {
                if (localStorage.getItem('wall-theme') === 'dark') {
                    document.documentElement.classList.add('wall-dark');
                }
            } catch (e) {}
        })();
    </script>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="wall-body min-h-dvh bg-[var(--color-background)] text-[var(--color-text)] antialiased">
    {{ $slot }}

    @livewireScripts
</body>
</html>
