<?php

namespace App\Livewire\Auth;

use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app', ['padBottom' => false])]
#[Title('เข้าสู่ระบบเจ้าหน้าที่')]
class Login extends Component
{
    public string $student_code = '';

    public string $password = '';

    public function login(): void
    {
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

        if ($user->hasPermission('metrics.view')) {
            $this->redirectIntended(route('staff.dashboard'), navigate: true);

            return;
        }

        if ($user->hasPermission('rounds.manage')
            || $user->hasPermission('clubs.manage')
            || $user->hasPermission('quotas.manage')
        ) {
            $this->redirectIntended(route('staff.rounds'), navigate: true);

            return;
        }

        if ($user->canAccessOfficerTools()) {
            $this->redirectIntended(route('staff.roster'), navigate: true);

            return;
        }

        $this->redirectIntended(route('staff.dashboard'), navigate: true);
    }

    public function render()
    {
        return view('livewire.auth.login');
    }
}
