<?php

namespace App\Livewire\Staff;

use App\Models\Club;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.console')]
#[Title('รายชื่อชมรม')]
class ClubRosterIndex extends Component
{
    public function mount(): void
    {
        abort_unless(Auth::user()?->canAccessOfficerTools(), 403);
    }

    public function render()
    {
        $user = Auth::user();
        $clubs = $user->accessibleMemberClubs()
            ->with(['quota', 'round'])
            ->orderBy('name')
            ->get();

        return view('livewire.staff.club-roster-index', [
            'clubs' => $clubs,
        ]);
    }
}
