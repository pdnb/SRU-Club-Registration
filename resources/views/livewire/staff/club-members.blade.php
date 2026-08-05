<div>
    <div class="mb-2">
        <a href="{{ route('staff.roster') }}" class="text-sm font-medium text-[var(--color-primary)]" wire:navigate>
            ← รายชื่อชมรม
        </a>
    </div>

    <div class="mb-6 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold md:text-3xl">{{ $club->name }}</h1>
            <p class="mt-1 text-sm text-[var(--color-text-muted)]">
                {{ $club->round?->name }}
                · {{ $club->quota?->registered_count ?? 0 }}/{{ $club->quota?->capacity ?? 0 }} ยืนยันแล้ว
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if (auth()->user()?->canPrintClubQr($club))
                <a href="{{ route('clubs.print-qr', $club) }}" class="btn-secondary">พิมพ์ QR</a>
            @endif
            @if ($canExport)
                <button type="button" class="btn-primary" wire:click="exportExcel">ส่งออก Excel</button>
            @endif
        </div>
    </div>

    @if ($flashMessage)
        <div class="banner banner-info mb-4" role="status">{{ $flashMessage }}</div>
    @endif

    <div class="mb-4 flex gap-2 overflow-x-auto pb-1">
        <button
            type="button"
            wire:click="$set('tab', 'confirmed')"
            class="chip {{ $activeTab === 'confirmed' ? 'chip-active' : '' }}"
        >
            ยืนยันแล้ว ({{ $confirmed->count() }})
        </button>
        @if ($canViewWaitlist)
            <button
                type="button"
                wire:click="$set('tab', 'waitlist')"
                class="chip {{ $activeTab === 'waitlist' ? 'chip-active' : '' }}"
            >
                รายชื่อรอ ({{ $waitlist->count() }})
            </button>
        @endif
        @if ($canManageOfficers)
            <button
                type="button"
                wire:click="$set('tab', 'officers')"
                class="chip {{ $activeTab === 'officers' ? 'chip-active' : '' }}"
            >
                เจ้าหน้าที่ชมรม ({{ $officers->count() }})
            </button>
        @endif
    </div>

    @if ($activeTab === 'officers' && $canManageOfficers)
        <section class="mb-6 space-y-4 border-b border-[var(--color-border)] pb-6">
            <h2 class="text-lg font-semibold">มอบหมายเจ้าหน้าที่ชมรม</h2>
            <div class="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                <div>
                    <label for="officerStudentCode" class="field-label">รหัสนักศึกษา</label>
                    <input id="officerStudentCode" type="text" wire:model="officerStudentCode" class="field-input" placeholder="officer01">
                    @error('officerStudentCode') <p class="mt-1 text-sm text-[var(--color-danger)]">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="officerTitle" class="field-label">ตำแหน่ง</label>
                    <input id="officerTitle" type="text" wire:model="officerTitle" class="field-input" placeholder="ประธาน">
                </div>
                <button type="button" class="btn-primary" wire:click="assignOfficer" wire:loading.attr="disabled">
                    มอบหมาย
                </button>
            </div>
        </section>

        <div class="space-y-0">
            @forelse ($officers as $officer)
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[var(--color-border)] py-3" wire:key="off-{{ $officer->id }}">
                    <div>
                        <p class="font-semibold">{{ $officer->name }}</p>
                        <p class="text-sm text-[var(--color-text-muted)]">
                            {{ $officer->student_code }}
                            · {{ $officer->pivot->title ?: 'เจ้าหน้าที่ชมรม' }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="btn-danger"
                        wire:click="removeOfficer({{ $officer->id }})"
                        wire:confirm="ลบ {{ $officer->name }} ออกจากชมรมนี้?"
                    >
                        ลบ
                    </button>
                </div>
            @empty
                <p class="py-8 text-center text-sm text-[var(--color-text-muted)]">ยังไม่มีเจ้าหน้าที่ชมรม</p>
            @endforelse
        </div>
    @elseif ($activeTab === 'waitlist' && $canViewWaitlist)
        <div class="overflow-x-auto">
            <table class="w-full min-w-[36rem] text-left text-sm">
                <thead class="border-b border-[var(--color-border)] text-[var(--color-text-muted)]">
                    <tr>
                        <th class="py-2 pr-3 font-medium">#</th>
                        <th class="py-2 pr-3 font-medium">รหัสนักศึกษา</th>
                        <th class="py-2 pr-3 font-medium">ชื่อ-นามสกุล</th>
                        <th class="py-2 font-medium">เข้าร่วมเมื่อ</th>
                        @if ($canCancel)
                            <th class="py-2 pl-3 font-medium"></th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($waitlist as $entry)
                        <tr class="border-b border-[var(--color-border)]" wire:key="wl-{{ $entry->id }}">
                            <td class="py-3 pr-3 tabular-nums font-semibold">{{ $entry->position }}</td>
                            <td class="py-3 pr-3 tabular-nums">{{ $entry->user?->student_code }}</td>
                            <td class="py-3 pr-3">{{ $entry->user?->name }}</td>
                            <td class="py-3 text-[var(--color-text-muted)]">
                                {{ $entry->created_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}
                            </td>
                            @if ($canCancel)
                                <td class="py-3 pl-3 text-right">
                                    @if ($entry->registration_id)
                                        <button
                                            type="button"
                                            class="btn-danger"
                                            wire:click="cancelRegistration({{ $entry->registration_id }})"
                                            wire:confirm="ยกเลิกการสมัครรอคิวของ {{ $entry->user?->name }}?"
                                        >
                                            ยกเลิก
                                        </button>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $canCancel ? 5 : 4 }}" class="py-8 text-center text-[var(--color-text-muted)]">รายชื่อรอว่าง</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @else
        <div class="overflow-x-auto">
            <table class="w-full min-w-[36rem] text-left text-sm">
                <thead class="border-b border-[var(--color-border)] text-[var(--color-text-muted)]">
                    <tr>
                        <th class="py-2 pr-3 font-medium">รหัสนักศึกษา</th>
                        <th class="py-2 pr-3 font-medium">ชื่อ-นามสกุล</th>
                        <th class="py-2 pr-3 font-medium">อ้างอิง</th>
                        <th class="py-2 font-medium">ยืนยันเมื่อ</th>
                        @if ($canCancel)
                            <th class="py-2 pl-3 font-medium"></th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($confirmed as $registration)
                        <tr class="border-b border-[var(--color-border)]" wire:key="reg-{{ $registration->id }}">
                            <td class="py-3 pr-3 tabular-nums">{{ $registration->user?->student_code }}</td>
                            <td class="py-3 pr-3">{{ $registration->user?->name }}</td>
                            <td class="py-3 pr-3 font-mono text-xs">{{ $registration->receipt_number }}</td>
                            <td class="py-3 text-[var(--color-text-muted)]">
                                {{ $registration->confirmed_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}
                            </td>
                            @if ($canCancel)
                                <td class="py-3 pl-3 text-right">
                                    <button
                                        type="button"
                                        class="btn-danger"
                                        wire:click="cancelRegistration({{ $registration->id }})"
                                        wire:confirm="ยกเลิกการสมัครของ {{ $registration->user?->name }}?"
                                    >
                                        ยกเลิก
                                    </button>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $canCancel ? 5 : 4 }}" class="py-8 text-center text-[var(--color-text-muted)]">ยังไม่มีสมาชิกที่ยืนยัน</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
</div>
