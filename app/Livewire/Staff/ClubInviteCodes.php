<?php

namespace App\Livewire\Staff;

use App\Exceptions\DomainException;
use App\Models\Club;
use App\Models\ClubInviteCode;
use App\Services\Audit\AuditLogger;
use App\Services\Clubs\ClubInviteCodeService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.console')]
#[Title('จัดการรหัสสมัครชมรม')]
class ClubInviteCodes extends Component
{
    public Club $club;

    public string $tab = 'unused';

    #[Url]
    public string $search = '';

    public int $generateCount = 20;

    public ?string $flashMessage = null;

    public ?string $flashCode = null;

    public function mount(Club $club): void
    {
        abort_if($club->trashed(), 404);

        $user = Auth::user();
        abort_unless($user?->canManageClubInviteCodes($club), 403);

        $this->club = $club->load(['quota', 'round']);

        if (session()->has('invite_codes_flash')) {
            $this->flashMessage = session('invite_codes_flash');
            $this->flashCode = session('invite_codes_flash_code', 'EMPTY');
        }
    }

    public function toggleRequireInviteCode(ClubInviteCodeService $codes, AuditLogger $audit): void
    {
        $actor = Auth::user();
        abort_unless($actor?->canManageClubInviteCodes($this->club), 403);

        $required = ! $this->club->require_invite_code;
        $this->club = $codes->setRequireInviteCode($this->club, $required);

        $audit->log($actor, $required ? 'club.invite_code_required_on' : 'club.invite_code_required_off', $this->club);

        $this->flashCode = 'OK';
        $this->flashMessage = $required
            ? 'เปิดใช้รหัสสมัครแล้ว — นักศึกษาต้องกรอกรหัสก่อนสมัคร'
            : 'ปิดใช้รหัสสมัครแล้ว — สมัครได้โดยไม่ต้องกรอกรหัส';
    }

    public function generate(ClubInviteCodeService $codes, AuditLogger $audit): void
    {
        $actor = Auth::user();
        abort_unless($actor?->canManageClubInviteCodes($this->club), 403);

        $this->validate([
            'generateCount' => ['required', 'integer', 'min:1', 'max:'.ClubInviteCodeService::MAX_BATCH],
        ], [], [
            'generateCount' => 'จำนวนรหัส',
        ]);

        try {
            $created = $codes->generate($this->club, $actor, $this->generateCount);
        } catch (DomainException $e) {
            $this->flashCode = $e->errorCode;
            $this->flashMessage = $e->getMessage();

            return;
        }

        $audit->log($actor, 'club.invite_codes_generated', $this->club, [
            'count' => count($created),
        ]);

        $this->flashCode = 'OK';
        $this->flashMessage = 'สร้างรหัสแล้ว '.count($created).' ใบ';
    }

    public function render()
    {
        $term = trim($this->search);

        $unusedQuery = ClubInviteCode::query()
            ->where('club_id', $this->club->id)
            ->where('status', ClubInviteCode::STATUS_UNUSED)
            ->orderByDesc('id');

        if ($term !== '') {
            $unusedQuery->where('code', 'like', '%'.$term.'%');
        }

        $unused = $unusedQuery->get();

        $usedQuery = ClubInviteCode::query()
            ->with('usedBy')
            ->where('club_id', $this->club->id)
            ->where('status', ClubInviteCode::STATUS_USED)
            ->orderByDesc('used_at');

        if ($term !== '') {
            $usedQuery->where(function ($query) use ($term) {
                $query->where('code', 'like', '%'.$term.'%')
                    ->orWhereHas('usedBy', fn ($q) => $q->where('student_code', 'like', '%'.$term.'%'));
            });
        }

        $used = $usedQuery->limit(100)->get();

        $unusedCount = ClubInviteCode::query()
            ->where('club_id', $this->club->id)
            ->where('status', ClubInviteCode::STATUS_UNUSED)
            ->count();

        $usedCount = ClubInviteCode::query()
            ->where('club_id', $this->club->id)
            ->where('status', ClubInviteCode::STATUS_USED)
            ->count();

        $activeTab = in_array($this->tab, ['unused', 'used'], true) ? $this->tab : 'unused';

        return view('livewire.staff.club-invite-codes', [
            'unused' => $unused,
            'used' => $used,
            'unusedCount' => $unusedCount,
            'usedCount' => $usedCount,
            'activeTab' => $activeTab,
            'canPrint' => $unusedCount > 0,
            'isSearching' => $term !== '',
        ]);
    }
}
