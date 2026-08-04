<?php

namespace App\Livewire\Auth;

use App\Support\StaffPostLoginRedirect;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.auth')]
#[Title('เข้าสู่ระบบเจ้าหน้าที่')]
class Login extends Component
{
    public string $student_code = '';

    public string $password = '';

    public function login(): void
    {
        if (! config('services.auth.local_login_enabled')) {
            $this->addError('student_code', 'ปิดการเข้าสู่ระบบด้วยรหัสผ่านแล้ว — ใช้ SSO มหาวิทยาลัย');

            return;
        }

        $credentials = $this->validate([
            'student_code' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt([
            'student_code' => $credentials['student_code'],
            'password' => $credentials['password'],
            'is_active' => true,
        ], remember: true)) {
            $this->addError('student_code', 'รหัสหรือรหัสผ่านไม่ถูกต้อง');

            return;
        }

        session()->regenerate();

        $user = Auth::user();

        if (! $user?->canAccessStaffConsole()) {
            Auth::logout();
            $this->addError(
                'student_code',
                'นักศึกษาไม่ต้องเข้าสู่ระบบ — สมัครชมรมได้โดยกรอกรหัสนักศึกษา ชื่อ และเบอร์โทร'
            );

            return;
        }

        $user->forceFill(['last_login_at' => now()])->save();

        $this->redirectIntended(StaffPostLoginRedirect::destination($user), navigate: true);
    }

    public function render()
    {
        return view('livewire.auth.login', [
            'localLoginEnabled' => (bool) config('services.auth.local_login_enabled'),
            'ssoConfigured' => filled(config('services.oidc.client_id'))
                && filled(config('services.oidc.client_secret'))
                && filled(config('services.oidc.authorize_url'))
                && filled(config('services.oidc.token_url'))
                && filled(config('services.oidc.userinfo_url')),
        ]);
    }
}
