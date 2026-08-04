<div class="mx-auto max-w-lg">
    <h1 class="text-2xl font-semibold md:text-3xl">เข้าสู่ระบบเจ้าหน้าที่</h1>
    <p class="mt-2 text-[var(--color-text-muted)]">
        สำหรับเจ้าหน้าที่และกรรมการชมรมเท่านั้น — นักศึกษาสมัครชมรมได้โดยไม่ต้องเข้าสู่ระบบ
    </p>

    <form wire:submit="login" class="mt-8 space-y-4">
        <div>
            <label for="student_code" class="field-label">รหัสผู้ใช้</label>
            <input
                id="student_code"
                type="text"
                wire:model="student_code"
                autocomplete="username"
                class="field-input"
                required
            >
            @error('student_code')
                <p class="mt-1 text-sm text-[var(--color-danger)]">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="password" class="field-label">รหัสผ่าน</label>
            <input
                id="password"
                type="password"
                wire:model="password"
                autocomplete="current-password"
                class="field-input"
                required
            >
            @error('password')
                <p class="mt-1 text-sm text-[var(--color-danger)]">{{ $message }}</p>
            @enderror
        </div>

        <button type="submit" class="btn-primary w-full" wire:loading.attr="disabled">
            <span wire:loading.remove wire:target="login">เข้าสู่ระบบ</span>
            <span wire:loading wire:target="login">กำลังเข้าสู่ระบบ…</span>
        </button>
    </form>

    <p class="mt-6 text-sm text-[var(--color-text-muted)]">
        <a href="{{ route('clubs.index') }}" wire:navigate class="font-medium text-[var(--color-cta)]">กลับไปเลือกชมรม</a>
        ·
        <a href="{{ route('my-registration') }}" wire:navigate class="font-medium text-[var(--color-cta)]">ดูสถานะการสมัคร</a>
    </p>
</div>
