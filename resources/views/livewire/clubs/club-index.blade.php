<div>
    <div class="mb-4">
        <h1 class="text-2xl font-semibold md:text-3xl">{{ $round?->name ?? 'ชมรม' }}</h1>
        <p class="mt-1 text-sm text-[var(--color-text-muted)]">เลือกชมรมแล้วเปิดเพื่อสมัคร</p>
    </div>

    @if ($round)
        @if ($showWaitingBanner ?? false)
            <div class="banner banner-info mb-4">
                ระบบคิวเสมือนเปิดอยู่
                <a href="{{ route('waiting-room') }}" class="font-semibold underline" wire:navigate>เข้าห้องรอคิว</a>
                ก่อนสมัคร
            </div>
        @endif

        <div class="mb-4">
            <label for="search" class="sr-only">ค้นหาชมรม</label>
            <input
                id="search"
                type="search"
                wire:model.live.debounce.300ms="search"
                placeholder="ค้นหาชมรม"
                class="field-input"
            >
        </div>

        <div class="divide-y-0" wire:poll.10s>
            @forelse ($clubs as $club)
                @php
                    $remaining = $club->remainingSeats();
                    $chipClass = $remaining === 0 ? 'seat-chip-full' : ($remaining <= 5 ? 'seat-chip-few' : 'seat-chip-open');
                    $chipLabel = $remaining === 0 ? 'เต็ม' : 'เหลือ '.$remaining;
                @endphp
                <a href="{{ route('clubs.show', $club) }}" class="list-row" wire:navigate>
                    <div class="min-w-0 flex-1">
                        <div class="truncate">{{ $club->name }}</div>
                    </div>
                    <span class="seat-chip {{ $chipClass }}" aria-label="ที่นั่ง {{ $chipLabel }}">{{ $chipLabel }}</span>
                </a>
            @empty
                <div class="py-12 text-center">
                    <p class="font-medium">ไม่มีชมรมในรอบนี้</p>
                    <p class="mt-1 text-sm text-[var(--color-text-muted)]">หากข้อมูลไม่ถูกต้อง ติดต่อฝ่ายกิจการนักศึกษา</p>
                </div>
            @endforelse
        </div>
    @else
        <div class="banner banner-info">ยังไม่มีรอบสมัครที่เปิดใช้งาน</div>
    @endif
</div>
