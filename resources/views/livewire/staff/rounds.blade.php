@php
    $statusLabels = [
        'draft' => 'แบบร่าง',
        'scheduled' => 'กำหนดเวลาแล้ว',
        'waiting_room' => 'ห้องรอคิว',
        'open' => 'เปิดแล้ว',
        'closed' => 'ปิดแล้ว',
        'cancelled' => 'ยกเลิกแล้ว',
    ];
    $statusChipClass = [
        'draft' => 'status-chip-muted',
        'scheduled' => 'status-chip-info',
        'waiting_room' => 'status-chip-warning',
        'open' => 'status-chip-success',
        'closed' => 'status-chip-muted',
        'cancelled' => 'status-chip-danger',
    ];
    $createRoundHasErrors = $errors->hasAny([
        'newRoundAcademicYearId',
        'newRoundName',
        'newRoundOpensAt',
        'newRoundClosesAt',
    ]);
    $createClubHasErrors = $errors->hasAny([
        'newName',
        'newSlug',
        'newCapacity',
    ]);
    $clubCount = $clubs->count();
    $confirmedTotal = $clubs->sum(fn ($c) => $c->quota?->registered_count ?? 0);
    $remainingTotal = $clubs->sum(fn ($c) => $c->quota?->remaining() ?? 0);
@endphp

<div>
    <div class="mb-6">
        <h1 class="text-2xl font-semibold md:text-3xl">รอบและชมรม</h1>
        <p class="mt-1 text-sm text-[var(--color-text-muted)]">
            จัดการกำหนดการรอบ สถานะ ชมรม และโควตา
        </p>
    </div>

    @if ($flashMessage)
        <div class="banner banner-info mb-4" role="status">{{ $flashMessage }}</div>
    @endif

    {{-- Create round disclosure --}}
    @if ($canManageRounds)
        <div
            x-data="{ open: {{ $createRoundHasErrors ? 'true' : 'false' }} }"
            class="mb-6"
        >
            <button
                type="button"
                class="flex w-full min-h-11 cursor-pointer items-center justify-between gap-3 rounded-[var(--radius-md)] border border-[var(--color-border)] bg-[var(--color-surface)] px-4 text-left transition-colors duration-200 hover:bg-[#f1f5f9]"
                @click="open = !open"
                :aria-expanded="open.toString()"
                aria-controls="create-round-panel"
            >
                <span class="font-semibold">สร้างรอบ</span>
                <svg
                    class="h-5 w-5 shrink-0 text-[var(--color-text-muted)] transition-transform duration-200"
                    :class="open && 'rotate-180'"
                    fill="none"
                    viewBox="0 0 24 24"
                    stroke="currentColor"
                    stroke-width="2"
                    aria-hidden="true"
                >
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                </svg>
            </button>

            <div
                id="create-round-panel"
                x-cloak
                x-show="open"
                x-collapse
                class="panel mt-2 space-y-4"
            >
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="newRoundAcademicYearId" class="field-label">ปีการศึกษา</label>
                        <select id="newRoundAcademicYearId" wire:model="newRoundAcademicYearId" class="field-input">
                            @forelse ($academicYears as $year)
                                <option value="{{ $year->id }}">{{ $year->name }} ({{ $year->code }})</option>
                            @empty
                                <option value="">ไม่มีปีการศึกษา</option>
                            @endforelse
                        </select>
                        @error('newRoundAcademicYearId')
                            <p class="mt-1 text-sm text-[var(--color-danger)]" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="newRoundName" class="field-label">ชื่อรอบ</label>
                        <input id="newRoundName" type="text" wire:model="newRoundName" class="field-input" placeholder="รอบที่ 2 2568">
                        @error('newRoundName')
                            <p class="mt-1 text-sm text-[var(--color-danger)]" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="newRoundStatus" class="field-label">สถานะเริ่มต้น</label>
                        <select id="newRoundStatus" wire:model="newRoundStatus" class="field-input">
                            @foreach (\App\Livewire\Staff\Rounds::STATUSES as $statusOption)
                                <option value="{{ $statusOption }}">{{ $statusLabels[$statusOption] ?? $statusOption }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="newRoundWaitingRoomOpensAt" class="field-label">เปิดห้องรอคิว</label>
                        <input id="newRoundWaitingRoomOpensAt" type="datetime-local" wire:model="newRoundWaitingRoomOpensAt" class="field-input">
                    </div>
                    <div>
                        <label for="newRoundOpensAt" class="field-label">เปิดสมัคร</label>
                        <input id="newRoundOpensAt" type="datetime-local" wire:model="newRoundOpensAt" class="field-input">
                        @error('newRoundOpensAt')
                            <p class="mt-1 text-sm text-[var(--color-danger)]" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="newRoundClosesAt" class="field-label">ปิดสมัคร</label>
                        <input id="newRoundClosesAt" type="datetime-local" wire:model="newRoundClosesAt" class="field-input">
                        @error('newRoundClosesAt')
                            <p class="mt-1 text-sm text-[var(--color-danger)]" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="flex flex-wrap gap-4">
                    <label class="flex min-h-11 cursor-pointer items-center gap-2">
                        <input type="checkbox" wire:model="newRoundAllowCancel" class="h-5 w-5 rounded border-[var(--color-border)]">
                        <span class="text-sm font-medium">อนุญาตให้ยกเลิก</span>
                    </label>
                    <label class="flex min-h-11 cursor-pointer items-center gap-2">
                        <input type="checkbox" wire:model.live="newRoundVirtualQueueEnabled" class="h-5 w-5 rounded border-[var(--color-border)]">
                        <span class="text-sm font-medium">คิวเสมือน</span>
                    </label>
                </div>

                @if ($newRoundVirtualQueueEnabled)
                    <div class="max-w-xs">
                        <label for="newRoundAdmitRate" class="field-label">อัตราการเรียกเข้า (ต่อนาที)</label>
                        <input id="newRoundAdmitRate" type="number" min="1" wire:model="newRoundAdmitRate" class="field-input">
                    </div>
                @endif

                <button type="button" class="btn-primary cursor-pointer" wire:click="createRound" wire:loading.attr="disabled" wire:target="createRound">
                    <span wire:loading.remove wire:target="createRound">สร้างรอบ</span>
                    <span wire:loading wire:target="createRound">กำลังสร้าง…</span>
                </button>
            </div>
        </div>
    @endif

    @if ($rounds->isEmpty())
        <div class="banner banner-warning">ยังไม่มีรอบสมัคร@if ($canManageRounds) สร้างด้านบน@endif</div>
    @else
        {{-- Round toolbar --}}
        <div class="panel mb-6 space-y-4">
            <div class="grid gap-4 lg:grid-cols-[1fr_auto] lg:items-end">
                <div>
                    <label for="roundId" class="field-label">รอบ</label>
                    <select id="roundId" wire:model.live="roundId" class="field-input">
                        @foreach ($rounds as $option)
                            <option value="{{ $option->id }}">
                                {{ $option->name }} ({{ $statusLabels[$option->status] ?? $option->status }})
                            </option>
                        @endforeach
                    </select>
                </div>

                @if ($round)
                    <div class="flex flex-wrap items-center gap-2 pb-0.5">
                        <span class="status-chip {{ $statusChipClass[$round->status] ?? 'status-chip-muted' }}">
                            {{ $statusLabels[$round->status] ?? $round->status }}
                        </span>
                        @if ($round->virtual_queue_enabled)
                            <span class="status-chip status-chip-info">คิวเสมือน</span>
                        @endif
                    </div>
                @endif
            </div>

            @if ($round)
                <div class="flex flex-wrap gap-x-6 gap-y-1 text-sm text-[var(--color-text-muted)]">
                    @if ($round->opens_at)
                        <p>
                            <span class="font-medium text-[var(--color-text)]">เปิด</span>
                            <span class="tabular-nums">{{ $round->opens_at->timezone(config('app.timezone'))->format('d M Y H:i') }}</span>
                        </p>
                    @endif
                    @if ($round->closes_at)
                        <p>
                            <span class="font-medium text-[var(--color-text)]">ปิด</span>
                            <span class="tabular-nums">{{ $round->closes_at->timezone(config('app.timezone'))->format('d M Y H:i') }}</span>
                        </p>
                    @endif
                    @if ($canManageQuotas)
                        <p class="tabular-nums">
                            {{ $clubCount }} ชมรม
                            · {{ $confirmedTotal }} ยืนยันแล้ว
                            · เหลือ {{ $remainingTotal }} ที่
                        </p>
                    @endif
                </div>
            @endif
        </div>

        @if ($round && $canManageRounds)
            <section class="panel mb-6 space-y-4" aria-labelledby="round-controls-heading">
                <h2 id="round-controls-heading" class="text-lg font-semibold">ควบคุมรอบ</h2>

                <div>
                    <label for="status" class="field-label">สถานะ</label>
                    <select id="status" wire:model="status" class="field-input max-w-xs">
                        @foreach (\App\Livewire\Staff\Rounds::STATUSES as $statusOption)
                            <option value="{{ $statusOption }}">{{ $statusLabels[$statusOption] ?? $statusOption }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="grid gap-4 sm:grid-cols-3">
                    <div>
                        <label for="waitingRoomOpensAt" class="field-label">เปิดห้องรอคิว</label>
                        <input id="waitingRoomOpensAt" type="datetime-local" wire:model="waitingRoomOpensAt" class="field-input">
                    </div>
                    <div>
                        <label for="opensAt" class="field-label">เปิดสมัคร</label>
                        <input id="opensAt" type="datetime-local" wire:model="opensAt" class="field-input">
                        @error('opensAt')
                            <p class="mt-1 text-sm text-[var(--color-danger)]" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="closesAt" class="field-label">ปิดสมัคร</label>
                        <input id="closesAt" type="datetime-local" wire:model="closesAt" class="field-input">
                        @error('closesAt')
                            <p class="mt-1 text-sm text-[var(--color-danger)]" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="flex flex-wrap gap-4">
                    <label class="flex min-h-11 cursor-pointer items-center gap-3">
                        <input type="checkbox" wire:model="allowCancel" class="h-5 w-5 rounded border-[var(--color-border)]">
                        <span class="text-sm font-medium">อนุญาตให้นักศึกษายกเลิก</span>
                    </label>
                    <label class="flex min-h-11 cursor-pointer items-center gap-3">
                        <input type="checkbox" wire:model.live="virtualQueueEnabled" class="h-5 w-5 rounded border-[var(--color-border)]">
                        <span class="text-sm font-medium">เปิดคิวเสมือน</span>
                    </label>
                </div>

                @if ($virtualQueueEnabled)
                    <div class="max-w-xs">
                        <label for="virtualQueueAdmitRate" class="field-label">อัตราการเรียกเข้า (ต่อนาที)</label>
                        <input id="virtualQueueAdmitRate" type="number" min="1" wire:model="virtualQueueAdmitRate" class="field-input">
                    </div>
                @endif

                <button type="button" class="btn-primary cursor-pointer" wire:click="saveRound" wire:loading.attr="disabled" wire:target="saveRound">
                    <span wire:loading.remove wire:target="saveRound">บันทึกรอบ</span>
                    <span wire:loading wire:target="saveRound">กำลังบันทึก…</span>
                </button>
            </section>
        @endif

        {{-- Add club disclosure --}}
        @if ($round && $canManageClubs)
            <div
                x-data="{ open: {{ $createClubHasErrors ? 'true' : 'false' }} }"
                class="mb-6"
            >
                <button
                    type="button"
                    class="flex w-full min-h-11 cursor-pointer items-center justify-between gap-3 rounded-[var(--radius-md)] border border-[var(--color-border)] bg-[var(--color-surface)] px-4 text-left transition-colors duration-200 hover:bg-[#f1f5f9]"
                    @click="open = !open"
                    :aria-expanded="open.toString()"
                    aria-controls="create-club-panel"
                >
                    <span class="font-semibold">เพิ่มชมรม</span>
                    <svg
                        class="h-5 w-5 shrink-0 text-[var(--color-text-muted)] transition-transform duration-200"
                        :class="open && 'rotate-180'"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke="currentColor"
                        stroke-width="2"
                        aria-hidden="true"
                    >
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>

                <div
                    id="create-club-panel"
                    x-cloak
                    x-show="open"
                    x-collapse
                    class="panel mt-2 space-y-4"
                >
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="newName" class="field-label">ชื่อ</label>
                            <input id="newName" type="text" wire:model.live="newName" class="field-input" autocomplete="off">
                            @error('newName')
                                <p class="mt-1 text-sm text-[var(--color-danger)]" role="alert">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="newSlug" class="field-label">Slug</label>
                            <input id="newSlug" type="text" wire:model="newSlug" class="field-input" autocomplete="off">
                            @error('newSlug')
                                <p class="mt-1 text-sm text-[var(--color-danger)]" role="alert">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label for="newCapacity" class="field-label">จำนวนที่นั่ง</label>
                            <input id="newCapacity" type="number" min="0" wire:model="newCapacity" class="field-input">
                            @error('newCapacity')
                                <p class="mt-1 text-sm text-[var(--color-danger)]" role="alert">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-4">
                        <label class="flex min-h-11 cursor-pointer items-center gap-2">
                            <input type="checkbox" wire:model="newIsOpen" class="h-5 w-5 rounded border-[var(--color-border)]">
                            <span class="text-sm font-medium">เปิดรับ</span>
                        </label>
                        <label class="flex min-h-11 cursor-pointer items-center gap-2">
                            <input type="checkbox" wire:model="newAllowWaitlist" class="h-5 w-5 rounded border-[var(--color-border)]">
                            <span class="text-sm font-medium">รายชื่อรอ</span>
                        </label>
                        <label class="flex min-h-11 cursor-pointer items-center gap-2">
                            <input type="checkbox" wire:model="newAllowCancel" class="h-5 w-5 rounded border-[var(--color-border)]">
                            <span class="text-sm font-medium">อนุญาตให้ยกเลิก</span>
                        </label>
                    </div>

                    <button type="button" class="btn-primary cursor-pointer" wire:click="createClub" wire:loading.attr="disabled" wire:target="createClub">
                        <span wire:loading.remove wire:target="createClub">สร้างชมรม</span>
                        <span wire:loading wire:target="createClub">กำลังสร้าง…</span>
                    </button>
                </div>
            </div>
        @endif

        @if ($round && $canManageQuotas)
            <section aria-labelledby="clubs-heading">
                <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                    <h2 id="clubs-heading" class="text-lg font-semibold">ชมรม</h2>
                    <p class="text-sm text-[var(--color-text-muted)] tabular-nums">ทั้งหมด {{ $clubCount }}</p>
                </div>

                <div class="space-y-0">
                    @forelse ($clubs as $club)
                        @php
                            $quota = $club->quota;
                            $cover = $club->media->first();
                            $remaining = $quota?->remaining() ?? 0;
                            $confirmed = $quota?->registered_count ?? 0;
                            $seatChipClass = $remaining === 0
                                ? 'seat-chip-full'
                                : ($remaining <= 5 ? 'seat-chip-few' : 'seat-chip-open');
                            $seatChipLabel = $remaining === 0
                                ? ($club->allow_waitlist ? 'เต็ม · รอคิว' : 'เต็ม')
                                : 'เหลือ '.$remaining;
                            $clubEditHasErrors = $errors->has('clubEdits.'.$club->id.'.capacity')
                                || $errors->has('clubEdits.'.$club->id.'.name')
                                || $errors->has('clubMediaUploads.'.$club->id);
                        @endphp

                        <div
                            class="border-b border-[var(--color-border)]"
                            wire:key="club-{{ $club->id }}"
                            x-data="{ open: {{ $clubEditHasErrors ? 'true' : 'false' }} }"
                        >
                            <div class="flex flex-wrap items-center gap-3 py-3">
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="font-semibold">{{ $club->name }}</p>
                                        @if ($club->is_open)
                                            <span class="status-chip status-chip-success">เปิดรับ</span>
                                        @else
                                            <span class="status-chip status-chip-muted">ปิดรับ</span>
                                        @endif
                                    </div>
                                    <p class="mt-0.5 text-sm text-[var(--color-text-muted)]">
                                        <span class="tabular-nums">/{{ $club->slug }}</span>
                                        <span aria-hidden="true"> · </span>
                                        <span class="tabular-nums">{{ $confirmed }} ยืนยันแล้ว</span>
                                    </p>
                                </div>

                                <span class="seat-chip {{ $seatChipClass }}" aria-label="ที่นั่ง {{ $seatChipLabel }}">
                                    {{ $seatChipLabel }}
                                </span>

                                <div class="flex flex-wrap items-center gap-3">
                                    <a href="{{ route('clubs.show', $club) }}" class="cursor-pointer text-sm font-medium text-[var(--color-cta)] transition-colors duration-200 hover:text-[var(--color-cta-pressed)]" wire:navigate>
                                        ดู
                                    </a>
                                    <a href="{{ route('staff.club-members', $club) }}" class="cursor-pointer text-sm font-medium text-[var(--color-cta)] transition-colors duration-200 hover:text-[var(--color-cta-pressed)]" wire:navigate>
                                        สมาชิก
                                    </a>
                                    <a href="{{ route('clubs.print-qr', $club) }}" class="cursor-pointer text-sm font-medium text-[var(--color-cta)] transition-colors duration-200 hover:text-[var(--color-cta-pressed)]">
                                        พิมพ์ QR
                                    </a>
                                    <button
                                        type="button"
                                        class="inline-flex min-h-11 cursor-pointer items-center gap-1 rounded-[var(--radius-md)] px-2 text-sm font-medium text-[var(--color-secondary)] transition-colors duration-200 hover:bg-[#f1f5f9]"
                                        @click="open = !open"
                                        :aria-expanded="open.toString()"
                                        :aria-controls="'club-edit-{{ $club->id }}'"
                                    >
                                        <span x-text="open ? 'เสร็จ' : 'แก้ไข'"></span>
                                        <svg
                                            class="h-4 w-4 transition-transform duration-200"
                                            :class="open && 'rotate-180'"
                                            fill="none"
                                            viewBox="0 0 24 24"
                                            stroke="currentColor"
                                            stroke-width="2"
                                            aria-hidden="true"
                                        >
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                                        </svg>
                                    </button>
                                </div>
                            </div>

                            <div
                                id="club-edit-{{ $club->id }}"
                                x-cloak
                                x-show="open"
                                x-collapse
                                class="pb-4"
                            >
                                @if ($canManageClubs)
                                    <div class="mb-4 grid gap-3 sm:grid-cols-2">
                                        <div>
                                            <label for="name-{{ $club->id }}" class="field-label">ชื่อ</label>
                                            <input id="name-{{ $club->id }}" type="text" wire:model="clubEdits.{{ $club->id }}.name" class="field-input">
                                        </div>
                                        <div>
                                            <label for="capacity-{{ $club->id }}" class="field-label">จำนวนที่นั่ง</label>
                                            <input id="capacity-{{ $club->id }}" type="number" min="0" wire:model="clubEdits.{{ $club->id }}.capacity" class="field-input">
                                            @error('clubEdits.'.$club->id.'.capacity')
                                                <p class="mt-1 text-sm text-[var(--color-danger)]" role="alert">{{ $message }}</p>
                                            @enderror
                                        </div>
                                    </div>

                                    <div class="grid gap-4 rounded-md border border-border bg-surface p-4 md:grid-cols-[12rem_1fr]">
                                        <div>
                                            @if ($cover)
                                                <img
                                                    src="{{ $cover->url }}"
                                                    alt="{{ $cover->title ?: $club->name }}"
                                                    class="aspect-4/3 w-full rounded-md object-cover"
                                                >
                                            @else
                                                <div class="flex aspect-4/3 w-full items-center justify-center rounded-md border border-dashed border-border bg-(--color-surface-muted,#f8fafc) text-sm text-text-muted">
                                                    ยังไม่มีรูปปก
                                                </div>
                                            @endif
                                        </div>

                                        <div class="space-y-3">
                                            <div>
                                                <p class="text-sm font-medium">รูปปกชมรม</p>
                                                <p class="mt-1 text-sm text-text-muted">
                                                    รองรับ jpg, png, webp ขนาดไม่เกิน 5 MB
                                                </p>
                                            </div>

                                            <div x-data="{ drag: false }">
                                                <label for="cover-{{ $club->id }}" class="field-label">อัปโหลดรูปใหม่</label>
                                                <div
                                                    class="relative mt-1 rounded-md border-2 border-dashed border-border bg-surface-muted/40 transition"
                                                    :class="drag ? 'border-(--color-cta) bg-(--color-cta-soft,rgba(59,130,246,0.08))' : ''"
                                                    @dragenter.prevent="drag = true"
                                                    @dragover.prevent="drag = true"
                                                    @dragleave.prevent="drag = false"
                                                    @drop.prevent="drag = false"
                                                >
                                                    <input
                                                        id="cover-{{ $club->id }}"
                                                        type="file"
                                                        wire:model="clubMediaUploads.{{ $club->id }}"
                                                        accept="image/jpeg,image/png,image/webp"
                                                        class="absolute inset-0 z-10 h-full w-full cursor-pointer opacity-0"
                                                    >

                                                    <div class="flex min-h-32 flex-col items-center justify-center gap-2 px-4 py-6 text-center">
                                                        <p class="text-sm font-medium text-text">
                                                            ลากรูปมาวางที่นี่ หรือกดเพื่อเลือกไฟล์
                                                        </p>
                                                        <p class="text-xs text-text-muted">
                                                            รองรับ jpg, png, webp ขนาดไม่เกิน 5 MB
                                                        </p>
                                                    </div>
                                                </div>

                                                @error('clubMediaUploads.'.$club->id)
                                                    <p class="mt-1 text-sm text-danger" role="alert">{{ $message }}</p>
                                                @enderror
                                            </div>

                                            <div class="flex flex-wrap items-center gap-2">
                                                <button
                                                    type="button"
                                                    class="btn-secondary cursor-pointer"
                                                    wire:click="uploadClubCover({{ $club->id }})"
                                                    wire:loading.attr="disabled"
                                                    wire:target="clubMediaUploads.{{ $club->id }},uploadClubCover({{ $club->id }})"
                                                >
                                                    <span wire:loading.remove wire:target="clubMediaUploads.{{ $club->id }},uploadClubCover({{ $club->id }})">
                                                        {{ $cover ? 'แทนที่รูปปก' : 'อัปโหลดรูปปก' }}
                                                    </span>
                                                    <span wire:loading wire:target="clubMediaUploads.{{ $club->id }},uploadClubCover({{ $club->id }})">
                                                        กำลังอัปโหลด…
                                                    </span>
                                                </button>

                                                @if (! empty($clubMediaUploads[$club->id] ?? null))
                                                    <span class="text-sm text-text-muted">
                                                        เลือกไฟล์แล้ว: {{ $clubMediaUploads[$club->id]->getClientOriginalName() }}
                                                    </span>
                                                @endif
                                            </div>
                                        </div>
                                    </div>

                                    <div class="mt-3 flex flex-wrap gap-4">
                                        <label class="flex min-h-11 cursor-pointer items-center gap-2">
                                            <input type="checkbox" wire:model="clubEdits.{{ $club->id }}.is_open" class="h-5 w-5 rounded border-[var(--color-border)]">
                                            <span class="text-sm font-medium">เปิดรับ</span>
                                        </label>
                                        <label class="flex min-h-11 cursor-pointer items-center gap-2">
                                            <input type="checkbox" wire:model="clubEdits.{{ $club->id }}.allow_waitlist" class="h-5 w-5 rounded border-[var(--color-border)]">
                                            <span class="text-sm font-medium">รายชื่อรอ</span>
                                        </label>
                                        <label class="flex min-h-11 cursor-pointer items-center gap-2">
                                            <input type="checkbox" wire:model="clubEdits.{{ $club->id }}.allow_cancel" class="h-5 w-5 rounded border-[var(--color-border)]">
                                            <span class="text-sm font-medium">อนุญาตให้ยกเลิก</span>
                                        </label>
                                    </div>
                                @else
                                    <div class="grid gap-3 sm:grid-cols-[1fr_auto] sm:items-end">
                                        <div>
                                            <label for="capacity-{{ $club->id }}" class="field-label">จำนวนที่นั่ง</label>
                                            <input id="capacity-{{ $club->id }}" type="number" min="0" wire:model="clubEdits.{{ $club->id }}.capacity" class="field-input">
                                            @error('clubEdits.'.$club->id.'.capacity')
                                                <p class="mt-1 text-sm text-[var(--color-danger)]" role="alert">{{ $message }}</p>
                                            @enderror
                                        </div>
                                        <label class="flex min-h-11 cursor-pointer items-center gap-2 pb-1">
                                            <input type="checkbox" wire:model="clubEdits.{{ $club->id }}.is_open" class="h-5 w-5 rounded border-[var(--color-border)]">
                                            <span class="text-sm font-medium">เปิดรับ</span>
                                        </label>
                                    </div>
                                @endif

                                <div class="mt-3 flex flex-wrap gap-2">
                                    <button
                                        type="button"
                                        class="btn-secondary cursor-pointer"
                                        wire:click="saveClub({{ $club->id }})"
                                        wire:loading.attr="disabled"
                                        wire:target="saveClub({{ $club->id }})"
                                    >
                                        <span wire:loading.remove wire:target="saveClub({{ $club->id }})">บันทึก</span>
                                        <span wire:loading wire:target="saveClub({{ $club->id }})">กำลังบันทึก…</span>
                                    </button>
                                    @if ($canManageClubs)
                                        <button
                                            type="button"
                                            class="btn-danger cursor-pointer"
                                            wire:click="deleteClub({{ $club->id }})"
                                            wire:confirm="ลบ {{ $club->name }} ออกจากรอบนี้? นักศึกษาจะไม่เห็นชมรมนี้อีก"
                                            wire:loading.attr="disabled"
                                            wire:target="deleteClub({{ $club->id }})"
                                        >
                                            ลบ
                                        </button>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @empty
                        <p class="py-6 text-sm text-[var(--color-text-muted)]">ยังไม่มีชมรมในรอบนี้</p>
                    @endforelse
                </div>
            </section>
        @endif
    @endif
</div>
