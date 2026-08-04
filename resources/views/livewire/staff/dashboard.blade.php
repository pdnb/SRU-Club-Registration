@php
    $statusLabels = [
        'draft' => 'แบบร่าง',
        'scheduled' => 'กำหนดเวลาแล้ว',
        'waiting_room' => 'ห้องรอคิว',
        'open' => 'เปิดแล้ว',
        'closed' => 'ปิดแล้ว',
        'cancelled' => 'ยกเลิกแล้ว',
    ];
@endphp

<div wire:poll.5s="refreshMetrics">
    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold md:text-3xl">Dashboard</h1>
            <p class="mt-1 text-sm text-[var(--color-text-muted)]">
                สถานะสดของรอบที่เลือก รีเฟรชทุก 5 วินาที
            </p>
        </div>
        <div class="min-w-[14rem]">
            <label for="metricsRound" class="field-label">รอบ</label>
            <select id="metricsRound" wire:model.live="roundId" class="field-input">
                @forelse ($rounds as $option)
                    <option value="{{ $option->id }}">{{ $option->name }} ({{ $statusLabels[$option->status] ?? $option->status }})</option>
                @empty
                    <option value="">ไม่มีรอบ</option>
                @endforelse
            </select>
        </div>
    </div>

    @if (! ($snapshot['round'] ?? null))
        <div class="banner banner-warning">เลือกรอบสมัครเพื่อดูตัวชี้วัด</div>
    @else
        <p class="mb-4 text-sm text-[var(--color-text-muted)]">
            {{ $snapshot['round']['name'] }} · {{ $statusLabels[$snapshot['round']['status']] ?? $snapshot['round']['status'] }}
            · เก็บข้อมูลเมื่อ {{ \Illuminate\Support\Carbon::parse($snapshot['sampled_at'])->diffForHumans() }}
        </p>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-[var(--radius-lg)] border border-[var(--color-border)] bg-[var(--color-surface)] p-4">
                <p class="text-sm text-[var(--color-text-muted)]">ที่นั่งที่ยืนยันแล้ว</p>
                <p class="mt-2 text-3xl font-semibold tabular-nums">{{ $snapshot['confirmed'] }}</p>
                <p class="mt-1 text-sm tabular-nums text-[var(--color-text-muted)]">
                    ใช้ไป {{ $snapshot['registered_seats'] }} / {{ $snapshot['capacity'] }} ที่นั่ง
                </p>
            </div>
            <div class="rounded-[var(--radius-lg)] border border-[var(--color-border)] bg-[var(--color-surface)] p-4">
                <p class="text-sm text-[var(--color-text-muted)]">ที่นั่งคงเหลือ</p>
                <p class="mt-2 text-3xl font-semibold tabular-nums">{{ $snapshot['remaining'] }}</p>
                <p class="mt-1 text-sm tabular-nums text-[var(--color-text-muted)]">
                    {{ $snapshot['regs_last_minute'] }} ยืนยัน / นาทีล่าสุด
                </p>
            </div>
            <div class="rounded-[var(--radius-lg)] border border-[var(--color-border)] bg-[var(--color-surface)] p-4">
                <p class="text-sm text-[var(--color-text-muted)]">รายชื่อรอ</p>
                <p class="mt-2 text-3xl font-semibold tabular-nums">{{ $snapshot['waitlisted'] }}</p>
                <p class="mt-1 text-sm tabular-nums text-[var(--color-text-muted)]">
                    {{ $snapshot['active_waitlist_entries'] }} รายการที่ใช้งาน · ยกเลิก {{ $snapshot['cancelled'] }}
                </p>
            </div>
            <div class="rounded-[var(--radius-lg)] border border-[var(--color-border)] bg-[var(--color-surface)] p-4">
                <p class="text-sm text-[var(--color-text-muted)]">ชมรม</p>
                <p class="mt-2 text-3xl font-semibold tabular-nums">{{ $snapshot['clubs_total'] }}</p>
                <p class="mt-1 text-sm tabular-nums text-[var(--color-text-muted)]">
                    เปิด {{ $snapshot['clubs_open'] }} · เต็ม {{ $snapshot['clubs_full'] }}
                </p>
            </div>
        </div>

        @if ($snapshot['round']['virtual_queue_enabled'])
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div class="rounded-[var(--radius-lg)] border border-[var(--color-border)] bg-[var(--color-surface)] p-4">
                    <p class="text-sm text-[var(--color-text-muted)]">คิวที่รอ</p>
                    <p class="mt-2 text-3xl font-semibold tabular-nums">{{ $snapshot['queue_waiting'] }}</p>
                </div>
                <div class="rounded-[var(--radius-lg)] border border-[var(--color-border)] bg-[var(--color-surface)] p-4">
                    <p class="text-sm text-[var(--color-text-muted)]">คิวที่ผ่านแล้ว (ยังใช้ได้)</p>
                    <p class="mt-2 text-3xl font-semibold tabular-nums">{{ $snapshot['queue_admitted'] }}</p>
                </div>
            </div>
        @endif
    @endif
</div>
