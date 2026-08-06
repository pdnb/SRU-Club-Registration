@php
    $trend = $snapshot['trend'] ?? [];
    $maxTrend = max(1, ...array_map(fn ($p) => (int) ($p['total'] ?? 0), $trend ?: [['total' => 1]]));
@endphp

<div wire:poll.5s="refreshPresence">
    <div class="mb-6">
        <h1 class="text-2xl font-semibold md:text-3xl">Concurrent Users</h1>
        <p class="mt-1 text-sm text-[var(--color-text-muted)]">
            ประมาณการจาก heartbeat บนหน้าเว็บนักศึกษา · รีเฟรชทุก 5 วินาที
        </p>
    </div>

    <p class="mb-6 text-sm text-[var(--color-text-muted)]">
        เก็บข้อมูลเมื่อ {{ \Illuminate\Support\Carbon::parse($snapshot['sampled_at'])->diffForHumans() }}
        · หน้าต่าง active {{ (int) config('presence.active_window_seconds', 60) }} วินาที
    </p>

    <div class="mb-8">
        <p class="text-sm text-[var(--color-text-muted)]">ผู้ใช้ออนไลน์โดยประมาณ</p>
        <p class="mt-2 text-6xl font-semibold tabular-nums tracking-tight md:text-7xl">
            {{ number_format($snapshot['total']) }}
        </p>
    </div>

    <div class="mb-10">
        <p class="mb-3 text-sm font-medium">แนวโน้ม ~{{ (int) config('presence.trend_minutes', 15) }} นาที</p>
        @if ($trend === [])
            <p class="text-sm text-[var(--color-text-muted)]">ยังไม่มีข้อมูลแนวโน้ม — รอ heartbeat สักครู่</p>
        @else
            <div
                class="flex h-24 items-end gap-px"
                role="img"
                aria-label="กราฟแนวโน้ม concurrent users"
            >
                @foreach ($trend as $point)
                    @php
                        $height = max(4, (int) round(((int) $point['total'] / $maxTrend) * 100));
                    @endphp
                    <div
                        class="min-w-0 flex-1 rounded-t-sm bg-[var(--color-primary)]/80"
                        style="height: {{ $height }}%"
                        title="{{ number_format($point['total']) }} · {{ \Illuminate\Support\Carbon::createFromTimestamp($point['t'])->format('H:i:s') }}"
                    ></div>
                @endforeach
            </div>
            <div class="mt-2 flex justify-between text-xs text-[var(--color-text-muted)]">
                <span>{{ \Illuminate\Support\Carbon::createFromTimestamp($trend[0]['t'])->format('H:i') }}</span>
                <span>{{ \Illuminate\Support\Carbon::createFromTimestamp($trend[array_key_last($trend)]['t'])->format('H:i') }}</span>
            </div>
        @endif
    </div>

    <div>
        <p class="mb-3 text-sm font-medium">ชมรมที่กำลังถูกเข้าชม (สูงสุด {{ (int) config('presence.club_top_n', 20) }})</p>
        @if (($snapshot['by_club'] ?? []) === [])
            <p class="text-sm text-[var(--color-text-muted)]">ยังไม่มีใครอยู่บนหน้าชมรมใด</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[20rem] text-left text-sm">
                    <thead>
                        <tr class="border-b border-[var(--color-border)] text-[var(--color-text-muted)]">
                            <th class="py-2 pr-4 font-medium">ชมรม</th>
                            <th class="py-2 text-right font-medium tabular-nums">ออนไลน์</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($snapshot['by_club'] as $row)
                            <tr class="border-b border-[var(--color-border)]/60">
                                <td class="py-2.5 pr-4">{{ $row['name'] }}</td>
                                <td class="py-2.5 text-right tabular-nums font-medium">{{ number_format($row['count']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
