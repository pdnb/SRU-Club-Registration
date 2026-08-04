<div
    class="waiting-room-shell flex min-h-[70dvh] flex-col"
    wire:poll.1s="refreshState"
    style="overscroll-behavior: contain;"
>
    <div class="flex-1">
        <p class="text-sm font-medium text-[var(--color-primary)]">{{ $round->name }}</p>

        @if ($flashMessage)
            <div class="banner banner-danger mt-4" role="alert">
                {{ $flashMessage }}
                @if ($flashCode === 'QUEUE_TICKET_INVALID' || $flashCode === 'QUEUE_REQUIRED')
                    <span class="mt-1 block text-[var(--color-text-muted)]">เข้าคิวใหม่อีกครั้งเพื่อรับบัตรคิวใหม่</span>
                @endif
            </div>
        @endif

        <div class="mt-8 text-center">
            @if ($canContinue)
                <p class="text-sm font-medium text-[var(--color-success)]">คุณพร้อมสมัครแล้ว</p>
                <p class="mt-3 text-4xl font-semibold tabular-nums text-[var(--color-text)] md:text-5xl" aria-live="polite">
                    เปิดแล้ว
                </p>
                <p class="mt-4 text-base text-[var(--color-text-muted)]">
                    ไปเลือกชมรมและจองที่นั่งของคุณ
                </p>
            @elseif ($admitted && ! $registrationOpen)
                <p class="text-sm font-medium text-[var(--color-text-muted)]">คุณผ่านคิวแล้ว — เปิดสมัครใน</p>
                <p
                    class="mt-3 text-4xl font-semibold tabular-nums text-[var(--color-text)] md:text-5xl"
                    aria-live="polite"
                    wire:key="countdown-{{ $secondsRemaining }}"
                >
                    {{ gmdate($secondsRemaining >= 3600 ? 'H:i:s' : 'i:s', $secondsRemaining) }}
                </p>
                <p class="mt-4 text-base text-[var(--color-text-muted)]">
                    อยู่หน้านี้จนกว่าจะเปิดรับสมัคร
                </p>
            @elseif ($ticket && $ticket->status === 'waiting')
                <p class="text-sm font-medium text-[var(--color-text-muted)]">คุณอยู่ในคิวแล้ว</p>
                <p class="mt-3 text-4xl font-semibold tabular-nums text-[var(--color-text)] md:text-5xl" aria-live="polite">
                    #{{ $ticket->position }}
                </p>
                <p class="mt-4 text-base text-[var(--color-text-muted)]">
                    เราจะเรียกตามลำดับ โปรดเปิดหน้านี้ไว้
                </p>
                @if ($peopleAhead > 0)
                    <p class="mt-3 text-sm tabular-nums text-[var(--color-text-muted)]">
                        มี {{ $peopleAhead }} คนอยู่ข้างหน้าคุณ
                    </p>
                @endif
            @elseif ($secondsRemaining > 0)
                <p class="text-sm font-medium text-[var(--color-text-muted)]">เปิดสมัครใน</p>
                <p
                    class="mt-3 text-4xl font-semibold tabular-nums text-[var(--color-text)] md:text-5xl"
                    aria-live="polite"
                    wire:key="countdown-open-{{ $secondsRemaining }}"
                >
                    {{ gmdate($secondsRemaining >= 3600 ? 'H:i:s' : 'i:s', $secondsRemaining) }}
                </p>
                <p class="mt-4 text-base text-[var(--color-text-muted)]">
                    พร้อมไว้ — ระบบจะเปิดอัตโนมัติ
                </p>
            @else
                <p class="text-sm font-medium text-[var(--color-text-muted)]">ห้องรอคิว</p>
                <p class="mt-3 text-2xl font-semibold text-[var(--color-text)]">ยังไม่เปิด</p>
                <p class="mt-4 text-base text-[var(--color-text-muted)]">
                    กลับมาใหม่เมื่อห้องรอคิวของรอบนี้เปิด
                </p>
            @endif
        </div>
    </div>

    @if ($canContinue)
        <div class="sticky-cta mx-auto w-full max-w-2xl px-0">
            <a href="{{ route('clubs.index') }}" class="btn-primary w-full" wire:navigate>
                ไปเลือกชมรม
            </a>
        </div>
    @elseif ($queueEnabled && ! $ticket)
        <div class="sticky-cta mx-auto w-full max-w-2xl px-0">
            <button type="button" class="btn-primary w-full" wire:click="joinQueue" wire:loading.attr="disabled">
                เข้าคิว
            </button>
        </div>
    @endif
</div>
