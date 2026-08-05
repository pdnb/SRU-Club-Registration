<div>
    <div class="mb-6">
        <h1 class="text-2xl font-semibold md:text-3xl">รหัสสมัครชมรม</h1>
        <p class="mt-1 text-sm text-[var(--color-text-muted)]">เปิดชมรมเพื่อสร้าง ดู และดาวน์โหลด PDF รหัสสมัคร</p>
    </div>

    <section class="mb-8 space-y-3 border-b border-[var(--color-border)] pb-6">
        <div>
            <label for="invite-code-lookup" class="field-label">ค้นหารหัส</label>
            <input
                id="invite-code-lookup"
                type="search"
                inputmode="numeric"
                maxlength="6"
                wire:model.live.debounce.300ms="lookup"
                class="field-input max-w-xs font-mono tabular-nums"
                placeholder="รหัส 6 หลัก"
                autocomplete="off"
            >
        </div>

        @if ($lookupAttempted)
            @if ($lookupResult)
                <a
                    href="{{ route('staff.club-invite-codes', $lookupResult->club) }}"
                    class="list-row"
                    wire:navigate
                >
                    <div class="min-w-0 flex-1">
                        <div class="font-mono text-lg tabular-nums">{{ $lookupResult->code }}</div>
                        <div class="text-sm text-[var(--color-text-muted)]">
                            {{ $lookupResult->club?->name }}
                            · {{ $lookupResult->status === \App\Models\ClubInviteCode::STATUS_UNUSED ? 'ว่าง' : 'ใช้แล้ว' }}
                            @if ($lookupResult->status === \App\Models\ClubInviteCode::STATUS_USED)
                                · {{ $lookupResult->usedBy?->student_code ?? '—' }}
                                @if ($lookupResult->used_at)
                                    · {{ $lookupResult->used_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}
                                @endif
                            @endif
                        </div>
                    </div>
                    <span class="text-sm font-medium text-[var(--color-primary)]">เปิดชมรม</span>
                </a>
            @else
                <p class="text-sm text-[var(--color-text-muted)]">ไม่พบรหัส {{ $lookupDigits }}</p>
            @endif
        @elseif ($lookupDigits !== '')
            <p class="text-sm text-[var(--color-text-muted)]">กรอกรหัสให้ครบ 6 หลัก</p>
        @endif
    </section>

    @forelse ($clubs as $club)
        <a
            href="{{ route('staff.club-invite-codes', $club) }}"
            class="list-row"
            wire:navigate
            wire:key="invite-codes-{{ $club->id }}"
        >
            <div class="min-w-0 flex-1">
                <div class="truncate font-semibold">{{ $club->name }}</div>
                <div class="text-sm text-[var(--color-text-muted)]">
                    {{ $club->round?->name }}
                    · {{ $club->require_invite_code ? 'บังคับรหัส' : 'ไม่บังคับรหัส' }}
                </div>
            </div>
            <span class="seat-chip seat-chip-open tabular-nums">
                ว่าง {{ $club->unused_invite_codes_count }}/{{ $club->invite_codes_count }}
            </span>
        </a>
    @empty
        <div class="banner banner-info">ยังไม่มีชมรมที่มอบหมายให้คุณ</div>
    @endforelse
</div>
