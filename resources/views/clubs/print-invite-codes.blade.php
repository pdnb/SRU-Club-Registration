<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <title>รหัสสมัคร — {{ $club->name }}</title>
    <style>
        @font-face {
            font-family: 'NotoSansThai';
            font-style: normal;
            font-weight: 400;
            src: url('{{ str_replace('\\', '/', $fontPath) }}') format('truetype');
        }

        @page {
            margin: 8mm;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            padding: 0;
            font-family: 'NotoSansThai', DejaVu Sans, sans-serif;
            color: #0f172a;
            font-size: 10px;
        }

        .page {
            width: 100%;
            page-break-after: always;
        }

        .page:last-child {
            page-break-after: auto;
        }

        table.grid {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        td.slip {
            width: 25%;
            height: 45mm;
            border: 1px dashed #94a3b8;
            padding: 3mm 2mm;
            text-align: center;
            vertical-align: middle;
        }

        .club-name {
            font-size: 8px;
            color: #475569;
            line-height: 1.25;
            margin: 0 0 1.5mm;
            word-wrap: break-word;
        }

        .code {
            font-family: DejaVu Sans Mono, monospace;
            font-size: 16px;
            font-weight: bold;
            letter-spacing: 0.12em;
            margin: 0 0 2mm;
        }

        .qr {
            width: 22mm;
            height: 22mm;
            margin: 0 auto;
        }

        .qr img {
            width: 22mm;
            height: 22mm;
            display: block;
            margin: 0 auto;
        }

        .hint {
            margin: 1.5mm 0 0;
            font-size: 7px;
            color: #64748b;
            line-height: 1.3;
        }
    </style>
</head>
<body>
    @foreach ($pages as $pageCodes)
        <div class="page">
            <table class="grid">
                @foreach ($pageCodes->chunk(4) as $row)
                    <tr>
                        @foreach ($row as $invite)
                            <td class="slip">
                                <p class="club-name">{{ $club->name }}</p>
                                <p class="code">{{ $invite->code }}</p>
                                <div class="qr">
                                    <img src="{{ $qrDataUri }}" alt="">
                                </div>
                                <p class="hint">สแกนเปิดหน้าสมัคร แล้วกรอกรหัสด้านบน</p>
                            </td>
                        @endforeach
                        @for ($i = $row->count(); $i < 4; $i++)
                            <td class="slip" style="border-color: transparent;"></td>
                        @endfor
                    </tr>
                @endforeach
            </table>
        </div>
    @endforeach
</body>
</html>
