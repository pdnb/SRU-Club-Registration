<?php

namespace App\Livewire\Auth;

use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.auth')]
#[Title('รออนุมัติสิทธิ์')]
class PendingAccess extends Component
{
    public function mount(): void
    {
        $user = Auth::user();

        if ($user === null) {
            $this->redirect(route('login'), navigate: true);

            return;
        }

        if ($user->canAccessStaffConsole()) {
            $this->redirect(route('staff.dashboard'), navigate: true);
        }
    }

    public function render()
    {
        return view('livewire.auth.pending-access', [
            'user' => Auth::user(),
        ]);
    }
}
