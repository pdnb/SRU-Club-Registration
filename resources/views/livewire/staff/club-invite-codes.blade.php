<div>
    <div class="mb-2">
        <a href="{{ route('staff.invite-codes') }}" class="text-sm font-medium text-[var(--color-primary)]" wire:navigate>
            ← รหัสสมัครชมรม
        </a>
    </div>

    <div class="mb-6 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold md:text-3xl">รหัสสมัคร — {{ $club->name }}</h1>
            <p class="mt-1 text-sm text-[var(--color-text-muted)]">
                {{ $club->round?->name }}
                · ว่าง {{ $unusedCount }} ใบ
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($canPrint)
                <a href="{{ route('staff.club-invite-codes.print', $club) }}" class="btn-secondary">
                    ดาวน์โหลด PDF
                </a>
            @endif
        </div>
    </div>

    @if ($flashMessage)
        <div
            class="banner {{ ($flashCode ?? '') === 'OK' ? 'banner-info' : 'banner-danger' }} mb-4"
            role="status"
        >
            {{ $flashMessage }}
        </div>
    @endif

    <section class="mb-8 space-y-4 border-b border-[var(--color-border)] pb-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-lg font-semibold">บังคับใช้รหัสสมัคร</h2>
                <p class="mt-1 text-sm text-[var(--color-text-muted)]">
                    เมื่อเปิด นักศึกษาต้องกรอกรหัส 6 หลักว่างถึงจะสมัครชมรมนี้ได้
                </p>
            </div>
            <button type="button" class="btn-secondary" wire:click="toggleRequireInviteCode" wire:loading.attr="disabled">
                {{ $club->require_invite_code ? 'เปิดอยู่ — คลิกเพื่อปิด' : 'ปิดอยู่ — คลิกเพื่อเปิด' }}
            </button>
        </div>
    </section>

    <section class="mb-8 space-y-4 border-b border-[var(--color-border)] pb-6">
        <h2 class="text-lg font-semibold">สร้างรหัส</h2>
        <div class="flex flex-wrap items-end gap-3">
            <div>
                <label for="generateCount" class="field-label">จำนวน</label>
                <input
                    id="generateCount"
                    type="number"
                    min="1"
                    max="200"
                    wire:model="generateCount"
                    class="field-input w-32"
                >
                @error('generateCount') <p class="mt-1 text-sm text-[var(--color-danger)]">{{ $message }}</p> @enderror
            </div>
            <button type="button" class="btn-primary" wire:click="generate" wire:loading.attr="disabled">
                สร้างรหัส
            </button>
        </div>
        <p class="text-sm text-[var(--color-text-muted)]">สุ่มตัวเลข 6 หลัก ไม่ซ้ำทั้งระบบ สร้างได้ครั้งละไม่เกิน 200 ใบ</p>
    </section>

    <div class="mb-4">
        <label for="invite-code-search" class="field-label">ค้นหา</label>
        <input
            id="invite-code-search"
            type="search"
            wire:model.live.debounce.300ms="search"
            class="field-input max-w-sm"
            placeholder="รหัส หรือรหัสนักศึกษา"
        >
    </div>

    <div class="mb-4 flex gap-2 overflow-x-auto pb-1">
        <button
            type="button"
            wire:click="$set('tab', 'unused')"
            class="chip {{ $activeTab === 'unused' ? 'chip-active' : '' }}"
        >
            รหัสว่าง ({{ $unusedCount }})
        </button>
        <button
            type="button"
            wire:click="$set('tab', 'used')"
            class="chip {{ $activeTab === 'used' ? 'chip-active' : '' }}"
        >
            ใช้แล้ว ({{ $usedCount }})
        </button>
    </div>

    @if ($activeTab === 'unused')
        <section>
            @if ($unused->isEmpty())
                <p class="text-sm text-[var(--color-text-muted)]">
                    {{ $isSearching ? 'ไม่พบรหัสที่ตรงกับคำค้น' : 'ยังไม่มีรหัสว่าง — สร้างชุดใหม่ด้านบน' }}
                </p>
            @else
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4 md:grid-cols-6">
                    @foreach ($unused as $invite)
                        <div
                            class="rounded-[var(--radius-sm)] border border-[var(--color-border)] px-3 py-2 text-center font-mono text-lg tabular-nums"
                            wire:key="unused-{{ $invite->id }}"
                        >
                            {{ $invite->code }}
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    @else
        <section>
            @if ($used->isEmpty())
                <p class="text-sm text-[var(--color-text-muted)]">
                    {{ $isSearching ? 'ไม่พบรหัสที่ตรงกับคำค้น' : 'ยังไม่มีรหัสที่ถูกใช้' }}
                </p>
            @else
                @if (! $isSearching && $usedCount > 100)
                    <p class="mb-3 text-sm text-[var(--color-text-muted)]">แสดงล่าสุด 100 รายการ</p>
                @endif
                <div class="space-y-0">
                    @foreach ($used as $invite)
                        <div
                            class="flex flex-wrap items-center justify-between gap-2 border-b border-[var(--color-border)] py-3"
                            wire:key="used-{{ $invite->id }}"
                        >
                            <span class="font-mono text-base tabular-nums">{{ $invite->code }}</span>
                            <span class="text-sm text-[var(--color-text-muted)]">
                                {{ $invite->usedBy?->student_code ?? '—' }}
                                @if ($invite->used_at)
                                    · {{ $invite->used_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}
                                @endif
                            </span>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    @endif
</div>
