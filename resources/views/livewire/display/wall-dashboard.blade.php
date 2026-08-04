<div class="wall-dashboard" wire:poll.8s>
    <header class="wall-header">
        <div class="wall-header-row">
            <div class="wall-header-copy">
                <p class="wall-brand">{{ config('app.name', 'ระบบสมัครชมรม') }}</p>
                <h1 class="wall-title">{{ $round?->name ?? 'สถานะที่นั่งชมรม' }}</h1>
                @if ($round && $allClubCount > 0)
                    <p class="wall-meta">
                        อัปเดตอัตโนมัติ
                        @if ($pageCount > 1)
                            · หน้า {{ $pageIndex + 1 }}/{{ $pageCount }}
                        @endif
                    </p>
                @endif
            </div>

            <div
                class="wall-theme-switch"
                x-data="{
                    dark: document.documentElement.classList.contains('wall-dark'),
                    toggle() {
                        this.dark = ! this.dark;
                        document.documentElement.classList.toggle('wall-dark', this.dark);
                        try {
                            localStorage.setItem('wall-theme', this.dark ? 'dark' : 'light');
                        } catch (e) {}
                    },
                }"
            >
                <button
                    type="button"
                    class="wall-theme-btn"
                    @click="toggle()"
                    :aria-pressed="dark.toString()"
                    :aria-label="dark ? 'สลับเป็นโหมดสว่าง' : 'สลับเป็นโหมดมืด'"
                    title="สลับโหมดสี"
                >
                    <svg x-show="! dark" x-cloak class="wall-theme-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z" />
                    </svg>
                    <svg x-show="dark" x-cloak class="wall-theme-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                        <circle cx="12" cy="12" r="4" />
                        <path stroke-linecap="round" d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41" />
                    </svg>
                </button>
            </div>
        </div>
    </header>

    @if (! $round || $allClubCount === 0)
        <div class="wall-empty">
            <p class="wall-empty-title">ยังไม่มีรอบสมัครที่แสดงได้</p>
            <p class="wall-empty-sub">เมื่อเปิดรอบสมัคร สถานะที่นั่งจะแสดงที่นี่</p>
        </div>
    @else
        <ul class="wall-grid" role="list">
            @foreach ($statusRows as $row)
                <li class="wall-club">
                    <div class="wall-club-top">
                        <span class="wall-club-name">{{ $row['name'] }}</span>
                        <div class="wall-club-status">
                            <span class="seat-chip wall-seat-chip {{ $row['chip_class'] }}">{{ $row['chip_label'] }}</span>
                            @if ($row['waitlist_label'])
                                <span class="wall-waitlist">{{ $row['waitlist_label'] }}</span>
                            @endif
                        </div>
                    </div>
                    <div
                        class="wall-progress wall-progress-{{ str_replace('seat-chip-', '', $row['chip_class']) }}"
                        role="progressbar"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        aria-valuenow="{{ $row['fill_percent'] }}"
                        aria-label="ที่นั่ง {{ $row['name'] }} {{ $row['registered'] }} จาก {{ $row['capacity'] }}"
                    >
                        <div class="wall-progress-fill" style="width: {{ $row['fill_percent'] }}%"></div>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</div>
