<div class="wall-dashboard" wire:poll.8s>
    <header class="wall-header">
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
