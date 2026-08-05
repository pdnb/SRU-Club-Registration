<?php

namespace App\Livewire\Staff;

use App\Models\ClubInviteCode;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.console')]
#[Title('จัดการรหัสสมัครชมรม')]
class ClubInviteCodesIndex extends Component
{
    #[Url]
    public string $lookup = '';

    public function mount(): void
    {
        abort_unless(Auth::user()?->hasPermission('clubs.manage_invite_codes'), 403);
    }

    public function render()
    {
        $user = Auth::user();
        $clubs = $user->accessibleMemberClubs()
            ->with(['quota', 'round'])
            ->withCount([
                'inviteCodes',
                'inviteCodes as unused_invite_codes_count' => fn ($query) => $query
                    ->where('status', ClubInviteCode::STATUS_UNUSED),
            ])
            ->orderBy('id')
            ->get();

        $digits = preg_replace('/\D+/', '', trim($this->lookup)) ?? '';
        $lookupAttempted = strlen($digits) === 6;
        $lookupResult = null;

        if ($lookupAttempted) {
            $lookupResult = ClubInviteCode::query()
                ->with(['club', 'usedBy'])
                ->where('code', $digits)
                ->whereIn('club_id', $user->accessibleMemberClubs()->select('clubs.id'))
                ->first();
        }

        return view('livewire.staff.club-invite-codes-index', [
            'clubs' => $clubs,
            'lookupDigits' => $digits,
            'lookupAttempted' => $lookupAttempted,
            'lookupResult' => $lookupResult,
        ]);
    }
}
