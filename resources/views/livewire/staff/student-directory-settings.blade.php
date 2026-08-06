<div>
    <div class="mb-6">
        <h1 class="text-2xl font-semibold md:text-3xl">Student Directory สำรอง</h1>
        <p class="mt-1 text-sm text-[var(--color-text-muted)]">
            อัปโหลดไฟล์ JSON รายชื่อนักศึกษา แล้วเปิด fallback เมื่อ SIS ไม่พร้อม — รหัสที่ไม่มีในไฟล์จะไม่ผ่าน
        </p>
    </div>

    @if ($flashMessage)
        <div class="banner {{ $flashTone === 'danger' ? 'banner-danger' : 'banner-info' }} mb-4" role="status">
            {{ $flashMessage }}
        </div>
    @endif

    <section class="mb-8 space-y-3 border-b border-[var(--color-border)] pb-8">
        <h2 class="text-lg font-semibold">สถานะ</h2>
        <dl class="grid gap-2 text-sm sm:grid-cols-2">
            <div>
                <dt class="text-[var(--color-text-muted)]">JSON fallback</dt>
                <dd class="font-medium">{{ $status['enabled'] ? 'เปิดอยู่' : 'ปิดอยู่' }}</dd>
            </div>
            <div>
                <dt class="text-[var(--color-text-muted)]">ไฟล์</dt>
                <dd class="font-medium">{{ $status['has_file'] ? 'มีไฟล์อัปโหลดแล้ว' : 'ยังไม่มีไฟล์' }}</dd>
            </div>
            <div>
                <dt class="text-[var(--color-text-muted)]">จำนวนรายชื่อ</dt>
                <dd class="font-medium tabular-nums">{{ $status['record_count'] ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-[var(--color-text-muted)]">อัปโหลดล่าสุด</dt>
                <dd class="font-medium">{{ $status['uploaded_at'] ?? '—' }}</dd>
            </div>
        </dl>

        <div class="flex flex-wrap gap-2 pt-2">
            @if ($status['enabled'])
                <button type="button" class="btn-secondary" wire:click="disableFallback" wire:loading.attr="disabled">
                    ปิด fallback
                </button>
            @else
                <button
                    type="button"
                    class="btn-primary"
                    wire:click="enableFallback"
                    wire:loading.attr="disabled"
                    @disabled(! $status['has_file'])
                >
                    เปิด JSON fallback
                </button>
            @endif
        </div>
    </section>

    <section class="space-y-4">
        <h2 class="text-lg font-semibold">อัปโหลดไฟล์ JSON</h2>
        <p class="text-sm text-[var(--color-text-muted)]">
            รูปแบบ: อาเรย์ของออบเจ็กต์ที่มี <code class="text-xs">student_code</code>,
            <code class="text-xs">eligible</code>, <code class="text-xs">name</code>,
            <code class="text-xs">faculty_code</code>, <code class="text-xs">major_code</code>,
            <code class="text-xs">study_year</code>
        </p>

        <div>
            <label for="directory-upload" class="field-label">ไฟล์</label>
            <input
                id="directory-upload"
                type="file"
                accept=".json,application/json"
                wire:model="upload"
                class="field-input"
            >
            @error('upload')
                <p class="mt-1 text-sm text-[var(--color-danger)]" role="alert">{{ $message }}</p>
            @enderror
            <div wire:loading wire:target="upload" class="mt-1 text-sm text-[var(--color-text-muted)]">
                กำลังอัปโหลด…
            </div>
        </div>

        <button
            type="button"
            class="btn-primary"
            wire:click="saveUpload"
            wire:loading.attr="disabled"
            wire:target="saveUpload,upload"
        >
            บันทึกไฟล์
        </button>
    </section>
</div>
