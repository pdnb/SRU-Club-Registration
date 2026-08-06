<div wire:poll.5s="refreshSeats">
    <a href="{{ route('clubs.index') }}" wire:navigate class="inline-flex min-h-11 items-center text-sm font-medium text-[var(--color-primary)]">
        ← ย้อนกลับ
    </a>

    <div class="mt-3 flex items-start gap-3">
        @if ($club->media->first())
            <img
                src="{{ $club->media->first()->url }}"
                alt=""
                class="h-14 w-14 rounded-[var(--radius-sm)] object-cover"
                width="48"
                height="48"
            >
        @endif
        <div class="min-w-0">
            <h1 class="text-2xl font-semibold md:text-3xl">{{ $club->name }}</h1>
            @if ($club->round)
                <p class="mt-1 text-sm text-[var(--color-text-muted)]">{{ $club->round->name }}</p>
            @endif
        </div>
    </div>

    @php
        $chipClass = $remaining === 0 ? 'seat-chip-full' : ($remaining <= 5 ? 'seat-chip-few' : 'seat-chip-open');
        $chipLabel = $remaining === 0 ? ($club->allow_waitlist ? 'เต็ม · เปิดรอคิว' : 'เต็ม') : 'เหลือ '.$remaining.' ที่';
    @endphp

    <div class="mt-4 flex items-center gap-2">
        <span class="seat-chip {{ $chipClass }}">{{ $chipLabel }}</span>
        @if ($club->quota)
            <span class="text-sm text-[var(--color-text-muted)] tabular-nums">
                {{ $club->quota->registered_count }}/{{ $club->quota->capacity }} ยืนยันแล้ว
            </span>
        @endif
    </div>

    @if ($flashMessage)
        <div class="banner {{ str_contains($flashCode ?? '', 'FULL') || str_contains($flashCode ?? '', 'ERROR') || str_contains($flashCode ?? '', 'NOT_') || str_contains($flashCode ?? '', 'ALREADY') || str_contains($flashCode ?? '', 'RATE') || str_contains($flashCode ?? '', 'LOCK') || str_contains($flashCode ?? '', 'CANCEL') || str_contains($flashCode ?? '', 'IDEMPOTENCY') || str_contains($flashCode ?? '', 'QUEUE') || str_contains($flashCode ?? '', 'ROUND') || str_contains($flashCode ?? '', 'INVITE') || str_contains($flashCode ?? '', 'UNAVAILABLE') || str_contains($flashCode ?? '', 'STUDENT') ? 'banner-danger' : 'banner-info' }} mt-4" role="alert">
            <strong class="font-semibold">{{ $flashCode }}</strong>
            <span class="ml-1">{{ $flashMessage }}</span>
        </div>
    @endif

    @if (! empty($cta['banner']))
        <div class="banner banner-warning mt-4">{{ $cta['banner'] }}</div>
    @endif

    <div class="mt-8 space-y-3 text-sm text-[var(--color-text-muted)]">
        {{-- <p>นักศึกษาสมัครได้เพียง 1 ที่นั่ง (ยืนยันแล้วหรือรอคิว) ต่อรอบ</p> --}}
        @if ($canPrintQr ?? false)
            <p>
                <a href="{{ route('clubs.print-qr', $club) }}" class="font-medium text-[var(--color-cta)]">
                    พิมพ์แผ่น QR ชมรม
                </a>
            </p>
        @endif
    </div>

    @if (($cta['type'] ?? 'none') !== 'none')
        <div class="sticky-cta md:static md:mt-8 md:border-0 md:bg-transparent md:p-0 md:shadow-none">
            @if ($cta['type'] === 'link')
                <a
                    href="{{ $cta['href'] }}"
                    wire:navigate
                    class="{{ ($cta['style'] ?? 'primary') === 'primary' ? 'btn-primary' : 'btn-secondary' }} w-full md:w-auto"
                >
                    {{ $cta['label'] }}
                </a>
            @elseif ($cta['type'] === 'disabled')
                <button type="button" class="btn-primary w-full md:w-auto" disabled>{{ $cta['label'] }}</button>
            @elseif ($cta['type'] === 'action')
                <button
                    type="button"
                    class="btn-primary w-full md:w-auto"
                    wire:click="openConfirm('{{ $cta['action'] }}')"
                >
                    {{ $cta['label'] }}
                </button>
            @endif
        </div>
    @endif

    @if ($confirmOpen)
        <div class="sheet-backdrop" wire:click="closeConfirm" aria-hidden="true"></div>
        <div class="sheet-panel" role="dialog" aria-modal="true" aria-labelledby="confirm-title">
            <h2 id="confirm-title" class="text-lg font-semibold">
                {{ $pendingAction === 'waitlist' ? 'เข้าร่วมรายชื่อรอ?' : 'ยืนยันการสมัคร' }}
            </h2>
            <p class="mt-2 text-sm text-[var(--color-text-muted)]">
                คุณกำลังจะ{{ $pendingAction === 'waitlist' ? 'เข้าร่วมรายชื่อรอของ' : 'สมัคร' }}
                <strong class="text-[var(--color-text)]">{{ $club->name }}</strong>
                — กรอกข้อมูลด้านล่างให้ครบถ้วน
            </p>
            <div class="mt-4 space-y-3">
                <div>
                    <label for="guest-student-code" class="inline-flex items-center gap-1.5 text-sm font-medium">
                        <x-icon name="student-code" />
                        รหัสนักศึกษา
                    </label>
                    <input
                        id="guest-student-code"
                        type="text"
                        wire:model="student_code"
                        class="mt-1 w-full rounded-[var(--radius-sm)] border border-[var(--color-border)] bg-white px-3 py-2 text-base"
                        autocomplete="username"
                    >
                    @error('student_code') <p class="mt-1 text-sm text-[var(--color-danger)]">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="guest-name" class="inline-flex items-center gap-1.5 text-sm font-medium">
                        <x-icon name="user" />
                        ชื่อ-นามสกุล
                    </label>
                    <input
                        id="guest-name"
                        type="text"
                        wire:model="name"
                        class="mt-1 w-full rounded-[var(--radius-sm)] border border-[var(--color-border)] bg-white px-3 py-2 text-base"
                        autocomplete="name"
                    >
                    @error('name') <p class="mt-1 text-sm text-[var(--color-danger)]">{{ $message }}</p> @enderror
                </div>
                @if ($club->require_invite_code)
                    <div>
                        <label for="guest-invite-code" class="inline-flex items-center gap-1.5 text-sm font-medium">
                            <x-icon name="invite" />
                            รหัสสมัคร (เลข 6 ตัว)
                        </label>
                        <input
                            id="guest-invite-code"
                            type="text"
                            inputmode="numeric"
                            pattern="[0-9]*"
                            maxlength="6"
                            wire:model="invite_code"
                            class="mt-1 w-full rounded-[var(--radius-sm)] border border-[var(--color-border)] bg-white px-3 py-2 text-base tracking-widest"
                            autocomplete="one-time-code"
                        >
                        @error('invite_code') <p class="mt-1 text-sm text-[var(--color-danger)]">{{ $message }}</p> @enderror
                    </div>
                @endif
            </div>
            <div class="mt-5 flex flex-col gap-2 sm:flex-row-reverse">
                <button
                    type="button"
                    class="btn-primary inline-flex w-full items-center justify-center gap-2 sm:w-auto"
                    wire:click="confirm"
                    wire:loading.attr="disabled"
                >
                    <span wire:loading.remove wire:target="confirm" class="inline-flex items-center gap-2">
                        <x-icon name="check" />
                        ยืนยัน
                    </span>
                    <span wire:loading wire:target="confirm">กำลังดำเนินการ…</span>
                </button>
                <button
                    type="button"
                    class="btn-secondary inline-flex w-full items-center justify-center gap-2 sm:w-auto"
                    wire:click="closeConfirm"
                >
                    <x-icon name="x-mark" />
                    ยกเลิก
                </button>
            </div>
        </div>
    @endif
</div>
