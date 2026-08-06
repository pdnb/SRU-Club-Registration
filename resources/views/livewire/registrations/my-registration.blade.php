<div>
    <h1 class="text-2xl font-semibold md:text-3xl">การสมัครชมรมของฉัน</h1>
    <p class="mt-2 text-sm text-[var(--color-text-muted)]">ค้นหาด้วยรหัสนักศึกษาที่ใช้ตอนสมัคร</p>

    @if ($flashMessage)
        <div class="banner {{ in_array($flashCode ?? '', ['CANCELLED', 'CONFIRMED', 'PROMOTED'], true) ? 'banner-info' : 'banner-danger' }} mt-4" role="alert">
            <strong class="font-semibold">{{ $flashCode }}</strong>
            <span class="ml-1">{{ $flashMessage }}</span>
        </div>
    @endif

    @if (! $lookedUp)
        <form wire:submit="lookup" class="mt-6 max-w-full space-y-4">
            <div>
                <label for="lookup-student-code" class="inline-flex items-center gap-1.5 text-sm font-medium">
                    <x-icon name="student-code" />
                    รหัสนักศึกษา
                </label>
                <input
                    id="lookup-student-code"
                    type="text"
                    wire:model="student_code"
                    class="mt-1 w-full rounded-[var(--radius-sm)] border border-[var(--color-border)] bg-white px-3 py-2 text-base"
                    autocomplete="username"
                >
                @error('student_code') <p class="mt-1 text-sm text-[var(--color-danger)]">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="btn-primary inline-flex w-full items-center justify-center gap-2 sm:w-auto">
                <x-icon name="search" />
                ค้นหา
            </button>
        </form>
    @else
        <div class="mt-4 flex flex-wrap items-center gap-3 text-sm text-[var(--color-text-muted)]">
            <span>รหัส {{ $student_code }}</span>
            <button type="button" class="font-medium text-[var(--color-cta)]" wire:click="clearLookup">ค้นหาใหม่</button>
        </div>

        @if ($registration)
            @php
                $statusLabel = $registration->status === 'confirmed' ? 'ยืนยันแล้ว' : 'รอคิว';
                $statusColor = $registration->status === 'confirmed' ? 'text-[var(--color-success)]' : 'text-[var(--color-warning)]';
            @endphp

            <div class="mt-6">
                <p class="text-sm font-medium uppercase tracking-wide text-[var(--color-text-muted)]">สถานะ</p>
                <p class="mt-1 inline-flex items-center gap-2 text-2xl font-semibold {{ $statusColor }}">
                    <x-icon
                        name="{{ $registration->status === 'confirmed' ? 'status-confirmed' : 'status-waitlist' }}"
                        class="h-6 w-6 shrink-0"
                    />
                    {{ $statusLabel }}
                </p>
            </div>

            <div class="mt-6 space-y-2">
                <p class="text-xl font-semibold">{{ $registration->club->name }}</p>
                <p class="text-sm text-[var(--color-text-muted)]">{{ $registration->club->round?->name }}</p>
                @if ($registration->status === 'confirmed' && $registration->receipt_number)
                    <p class="text-sm text-[var(--color-text-muted)]">อ้างอิง {{ $registration->receipt_number }}</p>
                @endif
                @if ($registration->status === 'waitlisted' && $registration->waitlistEntry?->status === 'active')
                    <p class="text-lg font-semibold tabular-nums">
                        ลำดับรอคิว #{{ $registration->waitlistEntry->position }}
                    </p>
                @endif
            </div>

            @if ($canCancel)
                <div class="sticky-cta md:static md:mt-10 md:border-0 md:bg-transparent md:p-0 md:shadow-none">
                    <button type="button" class="btn-danger inline-flex w-full items-center justify-center gap-2 md:w-auto" wire:click="openCancel">
                        <x-icon name="x-mark" />
                        ยกเลิกการสมัคร
                    </button>
                </div>
            @else
                <div class="banner banner-warning mt-8">ยังไม่สามารถยกเลิกได้ในขณะนี้</div>
            @endif
        @elseif ($intent)
            <div class="mt-6">
                <p class="text-sm font-medium uppercase tracking-wide text-[var(--color-text-muted)]">สถานะ</p>
                <p class="mt-1 inline-flex items-center gap-2 text-2xl font-semibold text-[var(--color-warning)]">
                    <x-icon name="status-queued" class="h-6 w-6 shrink-0" />
                    อยู่ในคิว
                </p>
            </div>
            <div class="mt-6 space-y-2">
                <p class="text-xl font-semibold">{{ $intent->club->name }}</p>
                <p class="text-sm text-[var(--color-text-muted)]">
                    ระบบกำลังจัดคิวให้อัตโนมัติ — ไม่ต้องอยู่ในหน้านี้
                </p>
            </div>
            @if ($canCancel)
                <div class="sticky-cta md:static md:mt-10 md:border-0 md:bg-transparent md:p-0 md:shadow-none">
                    <button type="button" class="btn-danger inline-flex w-full items-center justify-center gap-2 md:w-auto" wire:click="openCancel">
                        <x-icon name="x-mark" />
                        ยกเลิกคิวสมัคร
                    </button>
                </div>
            @endif
        @else
            <div class="mt-10 text-center">
                <p class="text-lg font-semibold">คุณยังไม่ได้สมัครในรอบนี้</p>
                <p class="mt-2 text-sm text-[var(--color-text-muted)]">เลือกชมรมเพื่อจองที่นั่ง</p>
                <a href="{{ route('clubs.index') }}" wire:navigate class="btn-primary mt-6 inline-flex">ดูชมรม</a>
            </div>
        @endif
    @endif

    @if ($confirmOpen && ($registration || $intent))
        <div class="sheet-backdrop" wire:click="closeCancel" aria-hidden="true"></div>
        <div class="sheet-panel" role="dialog" aria-modal="true" aria-labelledby="cancel-title">
            <h2 id="cancel-title" class="text-lg font-semibold">
                {{ $intent && ! $registration ? 'ยกเลิกคิวสมัคร?' : 'ยกเลิกการสมัคร?' }}
            </h2>
            <p class="mt-2 text-sm text-[var(--color-text-muted)]">
                @if ($registration)
                    การดำเนินการนี้จะคืนที่นั่ง{{ $registration->status === 'waitlisted' ? ' / ช่องรอคิว' : '' }}ของ
                    <strong class="text-[var(--color-text)]">{{ $registration->club->name }}</strong>
                @else
                    จะยกเลิกคิวสำหรับ
                    <strong class="text-[var(--color-text)]">{{ $intent->club->name }}</strong>
                @endif
            </p>
            <div class="mt-5 flex flex-col gap-2 sm:flex-row-reverse">
                <button
                    type="button"
                    class="btn-danger inline-flex w-full items-center justify-center gap-2 sm:w-auto"
                    wire:click="cancel"
                    wire:loading.attr="disabled"
                >
                    <span wire:loading.remove wire:target="cancel" class="inline-flex items-center gap-2">
                        <x-icon name="x-mark" />
                        ยืนยันการยกเลิก
                    </span>
                    <span wire:loading wire:target="cancel">กำลังยกเลิก…</span>
                </button>
                <button type="button" class="btn-secondary inline-flex w-full items-center justify-center gap-2 sm:w-auto" wire:click="closeCancel">
                    <x-icon name="check" />
                    เก็บไว้
                </button>
            </div>
        </div>
    @endif
</div>
