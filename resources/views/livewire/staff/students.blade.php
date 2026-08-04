@php
    $statusLabels = [
        'eligible' => 'มีสิทธิ์',
        'ineligible' => 'ไม่มีสิทธิ์',
        'graduated' => 'สำเร็จการศึกษา',
        'suspended' => 'พักการเรียน',
    ];
@endphp

<div>
    <div class="mb-6">
        <h1 class="text-2xl font-semibold md:text-3xl">นักศึกษา</h1>
        <p class="mt-1 text-sm text-[var(--color-text-muted)]">โปรไฟล์สิทธิ์ที่ใช้ในการตรวจสอบการสมัคร</p>
    </div>

    <div class="mb-4 flex flex-wrap gap-3">
        <div class="min-w-[12rem] flex-1">
            <label for="search" class="field-label">ค้นหา</label>
            <input id="search" type="search" wire:model.live.debounce.300ms="search" class="field-input" placeholder="ชื่อ รหัส อีเมล">
        </div>
        <div class="min-w-[10rem]">
            <label for="status" class="field-label">สถานะ</label>
            <select id="status" wire:model.live="status" class="field-input">
                <option value="">ทั้งหมด</option>
                <option value="eligible">มีสิทธิ์</option>
                <option value="ineligible">ไม่มีสิทธิ์</option>
                <option value="graduated">สำเร็จการศึกษา</option>
                <option value="suspended">พักการเรียน</option>
            </select>
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full min-w-[40rem] text-left text-sm">
            <thead class="border-b border-[var(--color-border)] text-[var(--color-text-muted)]">
                <tr>
                    <th class="py-2 pr-3 font-medium">นักศึกษา</th>
                    <th class="py-2 pr-3 font-medium">รหัส</th>
                    <th class="py-2 pr-3 font-medium">สถานะ</th>
                    <th class="py-2 pr-3 font-medium">คณะ</th>
                    <th class="py-2 font-medium">ซิงก์เมื่อ</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($profiles as $profile)
                    <tr class="border-b border-[var(--color-border)]" wire:key="stu-{{ $profile->id }}">
                        <td class="py-3 pr-3">
                            {{ $profile->user?->name }}
                            <div class="text-xs text-[var(--color-text-muted)]">{{ $profile->user?->email }}</div>
                        </td>
                        <td class="py-3 pr-3 tabular-nums">{{ $profile->user?->student_code }}</td>
                        <td class="py-3 pr-3">
                            <span @class([
                                'font-medium',
                                'text-[var(--color-success)]' => $profile->status === 'eligible',
                                'text-[var(--color-danger)]' => $profile->status !== 'eligible',
                            ])>{{ $statusLabels[$profile->status] ?? $profile->status }}</span>
                        </td>
                        <td class="py-3 pr-3 text-[var(--color-text-muted)]">
                            {{ $profile->faculty_code ?? '—' }}
                            @if ($profile->major_code) / {{ $profile->major_code }} @endif
                            @if ($profile->study_year) · ปี {{ $profile->study_year }} @endif
                        </td>
                        <td class="py-3 text-[var(--color-text-muted)]">
                            {{ $profile->synced_at?->timezone(config('app.timezone'))->format('d M Y') ?? '—' }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="py-10 text-center text-[var(--color-text-muted)]">ไม่พบโปรไฟล์นักศึกษา</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">
        {{ $profiles->links() }}
    </div>
</div>
