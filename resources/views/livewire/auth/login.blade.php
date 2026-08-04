<div class="auth-page">
    <aside class="auth-brand" aria-label="แบรนด์ระบบ">
        <div class="auth-brand-inner">
            <p class="auth-brand-mark">{{ config('app.name', 'ระบบสมัครชมรม มรส.') }}</p>
            <p class="auth-brand-lead">
                คอนโซลเจ้าหน้าที่ — จัดการรอบ โควตา และรายชื่อในที่เดียว
            </p>
        </div>
        <div class="auth-brand-wash" aria-hidden="true"></div>
    </aside>

    <section class="auth-panel">
        <div class="auth-panel-inner">
            <a
                href="{{ route('clubs.index') }}"
                wire:navigate
                class="auth-back cursor-pointer"
            >
                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                </svg>
                ย้อนกลับหน้าหลัก
            </a>

            <p class="auth-mobile-mark">{{ config('app.name', 'ระบบสมัครชมรม มรส.') }}</p>

            <h1 class="auth-title">เข้าสู่ระบบเจ้าหน้าที่</h1>
            <p class="auth-subtitle">
                สำหรับเจ้าหน้าที่เท่านั้น — นักศึกษาสมัครชมรมได้โดยไม่ต้องเข้าสู่ระบบ
            </p>

            @error('sso')
                <p class="auth-error mb-4" role="alert">{{ $message }}</p>
            @enderror

            @if ($ssoConfigured)
                <a
                    href="{{ route('auth.sso.redirect') }}"
                    class="btn-primary auth-submit mt-6 mb-6 flex w-full cursor-pointer items-center justify-center"
                >
                    เข้าสู่ระบบด้วยบัญชีมหาวิทยาลัย
                </a>
            @else
                <p class="auth-hint mb-6" role="status">
                    ยังไม่ได้ตั้งค่า OIDC
                </p>
            @endif

            @if ($localLoginEnabled)
                @if ($ssoConfigured)
                    <p class="auth-divider" aria-hidden="true">หรือใช้รหัสผ่าน (ฉุกเฉิน)</p>
                @endif

                <form wire:submit="login" class="auth-form" novalidate>
                    <div>
                        <label for="student_code" class="field-label">รหัสผู้ใช้</label>
                        <input
                            id="student_code"
                            type="text"
                            wire:model="student_code"
                            autocomplete="username"
                            inputmode="text"
                            class="field-input"
                            required
                            aria-invalid="{{ $errors->has('student_code') ? 'true' : 'false' }}"
                            aria-describedby="{{ $errors->has('student_code') ? 'student_code_error' : 'student_code_hint' }}"
                        >
                        @error('student_code')
                            <p id="student_code_error" class="auth-error" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <div x-data="{ show: false }">
                        <label for="password" class="field-label">รหัสผ่าน</label>
                        <div class="auth-password">
                            <input
                                id="password"
                                :type="show ? 'text' : 'password'"
                                wire:model="password"
                                autocomplete="current-password"
                                class="field-input auth-password-input"
                                required
                                aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}"
                                @if ($errors->has('password')) aria-describedby="password_error" @endif
                            >
                            <button
                                type="button"
                                class="auth-password-toggle cursor-pointer"
                                @click="show = !show"
                                :aria-pressed="show.toString()"
                                :aria-label="show ? 'ซ่อนรหัสผ่าน' : 'แสดงรหัสผ่าน'"
                            >
                                <svg x-show="!show" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                                <svg x-cloak x-show="show" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
                                </svg>
                            </button>
                        </div>
                        @error('password')
                            <p id="password_error" class="auth-error" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    <button
                        type="submit"
                        class="btn-primary auth-submit w-full cursor-pointer"
                        wire:loading.attr="disabled"
                        wire:target="login"
                    >
                        <span wire:loading.remove wire:target="login">เข้าสู่ระบบ</span>
                        <span wire:loading wire:target="login" class="inline-flex items-center gap-2">
                            <svg class="auth-spinner h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity="0.25" stroke-width="3" />
                                <path d="M21 12a9 9 0 00-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round" />
                            </svg>
                            กำลังเข้าสู่ระบบ…
                        </span>
                    </button>
                </form>
            @endif

            <p class="auth-footnote">
                นักศึกษา?
                <a href="{{ route('clubs.index') }}" wire:navigate class="auth-footnote-link cursor-pointer">
                    สมัครชมรมได้ทันทีโดยไม่ต้องล็อกอิน
                </a>
            </p>
        </div>
    </section>
</div>
