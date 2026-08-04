<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>พิมพ์ QR — {{ $club->name }}</title>
    <style>
        :root {
            --color-text: #0f172a;
            --color-muted: #475569;
            --color-primary: #1d4ed8;
            --color-border: #e2e8f0;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            font-family: 'Anuphan', ui-sans-serif, system-ui, sans-serif;
            color: var(--color-text);
            background: #f8fafc;
        }

        .toolbar {
            display: flex;
            gap: 0.75rem;
            align-items: center;
            justify-content: space-between;
            max-width: 48rem;
            margin: 0 auto;
            padding: 1rem;
        }

        .toolbar a, .toolbar button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding: 0.75rem 1.25rem;
            border-radius: 8px;
            font: inherit;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
        }

        .btn-primary {
            background: #1d4ed8;
            color: #fff;
            border: 0;
        }

        .btn-secondary {
            background: #fff;
            color: var(--color-text);
            border: 1px solid var(--color-border);
        }

        .sheet {
            max-width: 48rem;
            margin: 0 auto 2rem;
            padding: 2.5rem 1.5rem;
            background: #fff;
            border: 1px solid var(--color-border);
            border-radius: 12px;
            text-align: center;
        }

        .logo {
            width: 72px;
            height: 72px;
            object-fit: cover;
            border-radius: 8px;
            margin: 0 auto 1rem;
            display: block;
        }

        h1 {
            margin: 0;
            font-size: 1.75rem;
            font-weight: 600;
            line-height: 1.25;
        }

        .meta {
            margin-top: 0.5rem;
            color: var(--color-muted);
            font-size: 0.95rem;
        }

        .qr {
            margin: 2rem auto 0;
            width: min(100%, 360px);
        }

        .qr svg {
            width: 100%;
            height: auto;
            display: block;
        }

        .url {
            margin-top: 1.25rem;
            font-size: 0.8rem;
            color: var(--color-muted);
            word-break: break-all;
        }

        @media print {
            body { background: #fff; }
            .toolbar { display: none !important; }
            .sheet {
                border: 0;
                border-radius: 0;
                margin: 0;
                max-width: none;
                padding: 1.5cm;
            }
        }
    </style>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Anuphan:wght@100;200;300;400;500;600;700&display=swap&subset=thai,latin,latin-ext,vietnamese" rel="stylesheet">
</head>
<body>
    <div class="toolbar">
        <a class="btn-secondary" href="{{ route('clubs.show', $club) }}">← กลับไปหน้าชมรม</a>
        <button type="button" class="btn-primary" onclick="window.print()">พิมพ์แผ่น</button>
    </div>

    <article class="sheet">
        @if ($logo)
            <img class="logo" src="{{ $logo->url }}" alt="" width="72" height="72">
        @endif

        <h1>{{ $club->name }}</h1>
        @if ($club->round)
            <p class="meta">{{ $club->round->name }}</p>
        @endif

        <div class="qr" aria-label="คิวอาร์โค้ดเชื่อมไปหน้าชมรม">
            {!! $qrSvg !!}
        </div>

        <p class="url">{{ $deepLink }}</p>
    </article>
</body>
</html>
