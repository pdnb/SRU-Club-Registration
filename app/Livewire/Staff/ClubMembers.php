<?php

namespace App\Livewire\Staff;

use App\Exceptions\DomainException;
use App\Models\Club;
use App\Models\Registration;
use App\Models\Role;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Services\Audit\AuditLogger;
use App\Services\Registration\RegistrationService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

#[Layout('components.layouts.console')]
#[Title('สมาชิกชมรม')]
class ClubMembers extends Component
{
    public Club $club;

    #[Url]
    public string $tab = 'confirmed';

    public string $officerStudentCode = '';

    public string $officerTitle = 'เจ้าหน้าที่ชมรม';

    public ?string $flashMessage = null;

    public function mount(Club $club): void
    {
        abort_if($club->trashed(), 404);

        $user = Auth::user();
        abort_unless($user?->canViewClubMembers($club), 403);

        $this->club = $club->load(['quota', 'round', 'officers']);
    }

    public function cancelRegistration(int $registrationId, RegistrationService $registrations, AuditLogger $audit): void
    {
        $actor = Auth::user();
        abort_unless(
            $actor
            && $actor->canViewClubMembers($this->club)
            && $actor->hasPermission('registrations.cancel'),
            403
        );

        $registration = Registration::query()
            ->with('user')
            ->where('club_id', $this->club->id)
            ->where('id', $registrationId)
            ->whereIn('status', ['confirmed', 'waitlisted'])
            ->first();

        abort_unless($registration, 404);

        $previousStatus = $registration->status;

        try {
            $registrations->cancelByStaff($registration, (string) Str::uuid());
        } catch (DomainException $e) {
            $this->flashMessage = $e->getMessage();

            return;
        }

        $audit->log($actor, 'registration.cancelled_by_staff', $registration, [
            'user_id' => $registration->user_id,
            'student_code' => $registration->user?->student_code,
            'club_id' => $this->club->id,
            'previous_status' => $previousStatus,
        ]);

        $this->club->load('quota');
        $this->flashMessage = 'ยกเลิกการสมัครของ '.($registration->user?->name ?? 'นักศึกษา').' แล้ว';
    }

    public function assignOfficer(AuditLogger $audit): void
    {
        $actor = Auth::user();
        abort_unless($actor?->hasPermission('clubs.manage') || $actor?->hasPermission('users.manage'), 403);

        $data = $this->validate([
            'officerStudentCode' => ['required', 'string'],
            'officerTitle' => ['nullable', 'string', 'max:64'],
        ]);

        $officer = User::query()->where('student_code', $data['officerStudentCode'])->first();

        if (! $officer) {
            $this->addError('officerStudentCode', 'ไม่พบผู้ใช้ที่มีรหัสนักศึกษานี้');

            return;
        }

        $role = Role::query()->where('name', 'club_officer')->first();
        if ($role) {
            $officer->roles()->syncWithoutDetaching([$role->id]);
        }

        $this->club->officers()->syncWithoutDetaching([
            $officer->id => ['title' => $data['officerTitle'] ?: 'เจ้าหน้าที่ชมรม'],
        ]);

        $audit->log($actor, 'club.officer_assigned', $this->club, [
            'user_id' => $officer->id,
            'student_code' => $officer->student_code,
            'title' => $data['officerTitle'] ?: 'เจ้าหน้าที่ชมรม',
        ]);

        $this->officerStudentCode = '';
        $this->officerTitle = 'เจ้าหน้าที่ชมรม';
        $this->resetValidation(['officerStudentCode', 'officerTitle']);
        $this->club->load('officers');
        $this->flashMessage = $officer->name.' ได้รับการมอบหมายเป็นเจ้าหน้าที่ชมรมแล้ว';
    }

    public function removeOfficer(int $userId, AuditLogger $audit): void
    {
        $actor = Auth::user();
        abort_unless($actor?->hasPermission('clubs.manage') || $actor?->hasPermission('users.manage'), 403);

        $officer = $this->club->officers()->where('users.id', $userId)->first();
        abort_unless($officer, 404);

        $this->club->officers()->detach($userId);

        $audit->log($actor, 'club.officer_removed', $this->club, [
            'user_id' => $officer->id,
            'student_code' => $officer->student_code,
        ]);

        $this->club->load('officers');
        $this->flashMessage = $officer->name.' ถูกลบออกจากเจ้าหน้าที่ชมรมแล้ว';
    }

    public function exportExcel(): BinaryFileResponse
    {
        $user = Auth::user();
        abort_unless(
            $user
            && $user->canViewClubMembers($this->club)
            && ($user->hasPermission('reports.export_own_club') || $user->hasPermission('reports.export')),
            403
        );

        $filename = $this->club->slug.'-members-'.now()->format('Ymd-His').'.xlsx';
        $path = storage_path('app/private/exports/'.$filename);

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }

        $writer = new Writer;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName('สมาชิก');
        $writer->addRow(Row::fromValues([
            'สถานะ',
            'รหัสนักศึกษา',
            'ชื่อ-นามสกุล',
            'เบอร์โทรศัพท์',
            'เลขอ้างอิง',
            'ยืนยันเมื่อ',
            'ลำดับรอคิว',
        ]));

        $confirmed = Registration::query()
            ->with('user')
            ->where('club_id', $this->club->id)
            ->where('status', 'confirmed')
            ->orderBy('confirmed_at')
            ->get();

        foreach ($confirmed as $registration) {
            $writer->addRow(Row::fromValues([
                'ยืนยันแล้ว',
                $registration->user?->student_code,
                $registration->user?->name,
                $registration->user?->phone,
                $registration->receipt_number,
                optional($registration->confirmed_at)?->toIso8601String(),
                '',
            ]));
        }

        $waitlisted = WaitlistEntry::query()
            ->with(['user', 'registration'])
            ->where('club_id', $this->club->id)
            ->where('status', 'active')
            ->orderBy('position')
            ->get();

        foreach ($waitlisted as $entry) {
            $writer->addRow(Row::fromValues([
                'รอคิว',
                $entry->user?->student_code,
                $entry->user?->name,
                $entry->user?->email,
                $entry->registration?->receipt_number,
                '',
                $entry->position,
            ]));
        }

        $writer->close();

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    public function render()
    {
        $user = Auth::user();
        $canViewWaitlist = $user?->canViewClubWaitlist($this->club) ?? false;
        $canExport = $user
            && ($user->hasPermission('reports.export_own_club') || $user->hasPermission('reports.export'));
        $canCancel = $user?->hasPermission('registrations.cancel') ?? false;

        $tab = $this->tab;
        if ($tab === 'waitlist' && ! $canViewWaitlist) {
            $tab = 'confirmed';
        }
        if ($tab === 'officers' && ! ($user?->hasPermission('clubs.manage') || $user?->hasPermission('users.manage'))) {
            $tab = 'confirmed';
        }

        $confirmed = Registration::query()
            ->with(['user.studentProfile'])
            ->where('club_id', $this->club->id)
            ->where('status', 'confirmed')
            ->orderBy('confirmed_at')
            ->get();

        $waitlist = collect();
        if ($canViewWaitlist) {
            $waitlist = WaitlistEntry::query()
                ->with(['user.studentProfile', 'registration'])
                ->where('club_id', $this->club->id)
                ->where('status', 'active')
                ->orderBy('position')
                ->get();
        }

        return view('livewire.staff.club-members', [
            'confirmed' => $confirmed,
            'waitlist' => $waitlist,
            'canViewWaitlist' => $canViewWaitlist,
            'canExport' => $canExport,
            'canCancel' => $canCancel,
            'canManageOfficers' => $user?->hasPermission('clubs.manage') || $user?->hasPermission('users.manage'),
            'officers' => $this->club->officers,
            'activeTab' => $tab,
        ]);
    }
}
