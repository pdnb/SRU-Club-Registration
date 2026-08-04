<div>
    <div class="mb-6">
        <h1 class="text-2xl font-semibold md:text-3xl">รายชื่อชมรม</h1>
        <p class="mt-1 text-sm text-[var(--color-text-muted)]">เปิดชมรมเพื่อดูสมาชิกที่ยืนยันแล้วและรายชื่อรอ</p>
    </div>

    @forelse ($clubs as $club)
        <a
            href="{{ route('staff.club-members', $club) }}"
            class="list-row"
            wire:navigate
            wire:key="roster-{{ $club->id }}"
        >
            <div class="min-w-0 flex-1">
                <div class="truncate font-semibold">{{ $club->name }}</div>
                <div class="text-sm text-[var(--color-text-muted)]">
                    {{ $club->round?->name }}
                </div>
            </div>
            <span class="seat-chip seat-chip-open tabular-nums">
                {{ $club->quota?->registered_count ?? 0 }}/{{ $club->quota?->capacity ?? 0 }}
            </span>
        </a>
    @empty
        <div class="banner banner-info">ยังไม่มีชมรมที่มอบหมายให้คุณ</div>
    @endforelse
</div>
