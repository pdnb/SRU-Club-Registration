<div>
    <div class="mb-6">
        <h1 class="text-2xl font-semibold md:text-3xl">ปีการศึกษา</h1>
        <p class="mt-1 text-sm text-[var(--color-text-muted)]">สร้างปีการศึกษาและกำหนดปีที่ใช้งานสำหรับรอบใหม่</p>
    </div>

    @if ($flashMessage)
        <div class="banner banner-info mb-4" role="status">{{ $flashMessage }}</div>
    @endif

    <section class="mb-8 space-y-4 border-b border-[var(--color-border)] pb-8">
        <h2 class="text-lg font-semibold">เพิ่มปี</h2>
        <div class="grid gap-4 sm:grid-cols-3">
            <div>
                <label for="newCode" class="field-label">รหัส</label>
                <input id="newCode" type="text" wire:model="newCode" class="field-input" placeholder="2569">
                @error('newCode') <p class="mt-1 text-sm text-[var(--color-danger)]">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="newName" class="field-label">ชื่อ</label>
                <input id="newName" type="text" wire:model="newName" class="field-input" placeholder="ปีการศึกษา 2569">
                @error('newName') <p class="mt-1 text-sm text-[var(--color-danger)]">{{ $message }}</p> @enderror
            </div>
            <div class="flex items-end">
                <label class="flex min-h-11 items-center gap-2">
                    <input type="checkbox" wire:model="newIsActive" class="h-5 w-5 rounded border-[var(--color-border)]">
                    <span class="text-sm font-medium">ตั้งเป็นปีที่ใช้งาน</span>
                </label>
            </div>
        </div>
        <button type="button" class="btn-primary" wire:click="createYear" wire:loading.attr="disabled">
            สร้างปี
        </button>
    </section>

    <section>
        <h2 class="mb-3 text-lg font-semibold">ปีที่มีอยู่</h2>
        @forelse ($years as $year)
            <div class="border-b border-[var(--color-border)] py-4" wire:key="year-{{ $year->id }}">
                <div class="grid gap-3 sm:grid-cols-[8rem_1fr_auto_auto] sm:items-end">
                    <div>
                        <label for="code-{{ $year->id }}" class="field-label">รหัส</label>
                        <input id="code-{{ $year->id }}" type="text" wire:model="edits.{{ $year->id }}.code" class="field-input">
                        @error('edits.'.$year->id.'.code')
                            <p class="mt-1 text-sm text-[var(--color-danger)]">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="name-{{ $year->id }}" class="field-label">ชื่อ</label>
                        <input id="name-{{ $year->id }}" type="text" wire:model="edits.{{ $year->id }}.name" class="field-input">
                    </div>
                    <label class="flex min-h-11 items-center gap-2 pb-1">
                        <input type="checkbox" wire:model="edits.{{ $year->id }}.is_active" class="h-5 w-5 rounded border-[var(--color-border)]">
                        <span class="text-sm font-medium">ใช้งาน</span>
                    </label>
                    <button type="button" class="btn-secondary" wire:click="saveYear({{ $year->id }})" wire:loading.attr="disabled">
                        บันทึก
                    </button>
                </div>
            </div>
        @empty
            <p class="py-6 text-sm text-[var(--color-text-muted)]">ยังไม่มีปีการศึกษา</p>
        @endforelse
    </section>
</div>
