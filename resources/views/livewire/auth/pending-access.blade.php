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
            <p class="auth-mobile-mark">{{ config('app.name', 'ระบบสมัครชมรม มรส.') }}</p>

            <h1 class="auth-title">รออนุมัติสิทธิ์</h1>
            <p class="auth-subtitle">
                บัญชีของคุณเข้าสู่ระบบแล้ว แต่ยังไม่ได้รับสิทธิ์ใช้งานคอนโซล<br />
                ติดต่อผู้ดูแลระบบเพื่ออนุมัติสิทธิ์ให้คุณ
            </p>

            @if ($user)
                <div class="auth-pending-meta" role="status">
                    <p class="auth-pending-name">{{ $user->name }}</p>
                    @if ($user->email)
                        <p class="auth-pending-email">{{ $user->email }}</p>
                    @endif
                </div>
            @endif

            <form method="POST" action="{{ route('logout') }}" class="auth-form">
                @csrf
                <button type="submit" class="btn-secondary auth-submit w-full cursor-pointer">
                    ออกจากระบบ
                </button>
            </form>

            <p class="auth-footnote">
                <a href="{{ route('clubs.index') }}" wire:navigate class="auth-footnote-link cursor-pointer">
                    กลับไปหน้าหลัก
                </a>
            </p>
        </div>
    </section>
</div>
