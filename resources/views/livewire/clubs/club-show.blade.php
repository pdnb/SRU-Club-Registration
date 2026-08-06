<div id="club-show-top" wire:poll.5s="refreshSeats" class="club-show" data-presence-club-id="{{ $club->id }}">
    @php
        $cover = $club->media->first();
        $initial = trim(\Illuminate\Support\Str::substr($club->name, 0, 1));
    @endphp

    {{-- <a href="{{ route('clubs.index') }}" wire:navigate class="inline-flex min-h-11 items-center gap-2 text-sm font-medium text-(--color-primary) transition-colors hover:text-(--color-primary-muted)">
        <span aria-hidden="true">←</span>
        <span>ย้อนกลับ</span>
    </a> --}}

    <section class="club-show-identity mt-4">
        @if ($cover)
            <div class="club-show-cover-wrap">
                <img
                    src="{{ $cover->url }}"
                    alt="{{ $cover->title ?: $club->name }}"
                    class="club-show-cover"
                    width="960"
                    height="600"
                >
            </div>
        @endif

        @if ($canManageMedia ?? false)
            <div class="mt-4 rounded-(--radius-lg) border border-border bg-white/80 p-4">
                <div class="flex flex-col gap-3 md:flex-row md:items-end">
                    <div class="min-w-0 flex-1">
                        <label for="club-cover-upload" class="inline-flex items-center gap-1.5 text-sm font-medium">
                            รูปปกชมรม
                        </label>
                        <input
                            id="club-cover-upload"
                            type="file"
                            wire:model="coverUpload"
                            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                            class="field-input mt-1"
                        >
                        <p class="mt-1 text-xs text-text-muted">รองรับ JPG, PNG, WEBP ขนาดไม่เกิน 5 MB</p>
                        @error('coverUpload') <p class="mt-1 text-sm text-danger">{{ $message }}</p> @enderror
                    </div>
                    <div class="md:shrink-0">
                        <button
                            type="button"
                            class="btn-secondary inline-flex w-full items-center justify-center gap-2 md:w-auto"
                            wire:click="saveCoverUpload"
                            wire:loading.attr="disabled"
                            wire:target="coverUpload,saveCoverUpload"
                        >
                            <span wire:loading.remove wire:target="saveCoverUpload">บันทึกรูปปก</span>
                            <span wire:loading wire:target="saveCoverUpload">กำลังอัปโหลด…</span>
                        </button>
                    </div>
                </div>
            </div>
        @endif

        <div class="mt-5 min-w-0">
            <h1 class="text-2xl font-semibold tracking-tight md:text-3xl">{{ $club->name }}</h1>
            @if ($club->round)
                <p class="mt-2 text-sm text-text-muted">{{ $club->round->name }}</p>
            @endif
        </div>
    </section>

    @php
        $chipClass = $remaining === 0 ? 'seat-chip-full' : ($remaining <= 5 ? 'seat-chip-few' : 'seat-chip-open');
        $chipLabel = $remaining === 0 ? ($club->allow_waitlist ? 'เต็ม · เปิดรอคิว' : 'เต็ม') : 'เหลือ '.$remaining.' ที่';
    @endphp

    <section class="club-show-status mt-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="space-y-2">
                <span class="seat-chip {{ $chipClass }}">{{ $chipLabel }}</span>
            </div>
            @if ($club->quota)
                <div class="club-show-status-metric">
                    <div class="club-show-status-value">
                        {{ $club->quota->registered_count }}<span>/{{ $club->quota->capacity }}</span>
                    </div>
                    <p class="text-sm text-text-muted">ยืนยันแล้ว</p>
                </div>
            @endif
        </div>
    </section>

    @if ($flashMessage)
        <div class="banner {{ str_contains($flashCode ?? '', 'FULL') || str_contains($flashCode ?? '', 'ERROR') || str_contains($flashCode ?? '', 'NOT_') || str_contains($flashCode ?? '', 'ALREADY') || str_contains($flashCode ?? '', 'RATE') || str_contains($flashCode ?? '', 'LOCK') || str_contains($flashCode ?? '', 'CANCEL') || str_contains($flashCode ?? '', 'IDEMPOTENCY') || str_contains($flashCode ?? '', 'QUEUE') || str_contains($flashCode ?? '', 'ROUND') || str_contains($flashCode ?? '', 'INVITE') || str_contains($flashCode ?? '', 'UNAVAILABLE') || str_contains($flashCode ?? '', 'STUDENT') ? 'banner-danger' : 'banner-info' }} mt-4" role="alert">
            <strong class="font-semibold">{{ $flashCode }}</strong>
            <span class="ml-1">{{ $flashMessage }}</span>
        </div>
    @endif

    @if (! empty($cta['banner']))
        <div class="banner banner-warning mt-4">{{ $cta['banner'] }}</div>
    @endif

    <div class="mt-8 space-y-3 text-sm text-text-muted">
        {{-- <p>นักศึกษาสมัครได้เพียง 1 ที่นั่ง (ยืนยันแล้วหรือรอคิว) ต่อรอบ</p> --}}
        @if ($canPrintQr ?? false)
            <p class="club-show-meta-link">
                <a href="{{ route('clubs.print-qr', $club) }}" class="font-medium text-(--color-cta)">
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
        <div class="sheet-panel club-show-sheet" role="dialog" aria-modal="true" aria-labelledby="confirm-title">
            <h2 id="confirm-title" class="text-lg font-semibold tracking-tight">
                {{ $pendingAction === 'waitlist' ? 'เข้าร่วมรายชื่อรอ?' : 'ยืนยันการสมัคร' }}
            </h2>
            <p class="mt-2 text-sm text-text-muted">
                คุณกำลังจะ{{ $pendingAction === 'waitlist' ? 'เข้าร่วมรายชื่อรอของ' : 'สมัคร' }}
                <strong class="text-text">{{ $club->name }}</strong>
                กรุณากรอกข้อมูลด้านล่างให้ครบถ้วน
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
                        class="field-input mt-1"
                        autocomplete="username"
                    >
                    @error('student_code') <p class="mt-1 text-sm text-danger">{{ $message }}</p> @enderror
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
                        class="field-input mt-1"
                        autocomplete="name"
                    >
                    @error('name') <p class="mt-1 text-sm text-danger">{{ $message }}</p> @enderror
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
                            class="field-input mt-1 tracking-widest"
                            autocomplete="one-time-code"
                        >
                        @error('invite_code') <p class="mt-1 text-sm text-danger">{{ $message }}</p> @enderror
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
