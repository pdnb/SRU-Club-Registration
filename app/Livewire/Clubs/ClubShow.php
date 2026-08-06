<?php

namespace App\Livewire\Clubs;

use App\Exceptions\DomainException;
use App\Models\Club;
use App\Models\Registration;
use App\Models\User;
use App\Services\Registration\GuestRegistrationService;
use App\Services\Registration\VirtualQueueService;
use App\Services\Students\StudentDirectoryJsonFallback;
use App\Services\Students\StudentIdentityService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.app')]
class ClubShow extends Component
{
    public Club $club;

    public bool $confirmOpen = false;

    public string $pendingAction = '';

    public string $idempotencyKey = '';

    public string $student_code = '';

    public string $name = '';

    public string $invite_code = '';

    public ?string $flashCode = null;

    public ?string $flashMessage = null;

    public ?int $seatVersion = null;

    public function mount(Club $club): void
    {
        abort_if($club->trashed(), 404);

        $round = $club->round;
        if ($round && in_array($round->status, ['draft', 'cancelled'], true) && ! Auth::check()) {
            abort(404);
        }

        $this->club = $club->load(['quota', 'round', 'media']);
        $this->seatVersion = $this->club->quota?->version;

        $identity = session('guest_identity');
        if (is_array($identity)) {
            $this->student_code = (string) ($identity['student_code'] ?? '');
            $this->name = (string) ($identity['name'] ?? '');
        }
    }

    public function getListeners(): array
    {
        return [
            "echo-private:club.{$this->club->id}.seats,.SeatsUpdated" => 'onSeatsUpdated',
        ];
    }

    public function onSeatsUpdated(array $event = []): void
    {
        $version = isset($event['version']) ? (int) $event['version'] : null;

        if ($version !== null && $this->seatVersion !== null && $version < $this->seatVersion) {
            return;
        }

        $this->refreshSeats();
        $this->seatVersion = $this->club->quota?->version ?? $version;
    }

    public function openConfirm(string $action): void
    {
        $this->pendingAction = $action;
        $this->idempotencyKey = (string) Str::uuid();
        $this->confirmOpen = true;
        $this->flashCode = null;
        $this->flashMessage = null;
        $this->invite_code = '';
        $this->resetValidation();
    }

    public function closeConfirm(): void
    {
        $this->confirmOpen = false;
        $this->pendingAction = '';
    }

    public function confirm(GuestRegistrationService $guest, StudentIdentityService $identity): void
    {
        $rules = [
            'student_code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:255'],
        ];

        if ($this->club->require_invite_code) {
            $rules['invite_code'] = ['required', 'digits:6'];
        }

        $this->validate($rules, [], [
            'student_code' => 'รหัสนักศึกษา',
            'name' => 'ชื่อ-นามสกุล',
            'invite_code' => 'รหัสสมัคร',
        ]);

        try {
            $user = $identity->resolve($this->student_code, $this->name);
            $result = $guest->submit(
                $user,
                $this->club,
                $this->pendingAction,
                $this->idempotencyKey,
                $this->club->require_invite_code ? $this->invite_code : null,
            );

            $this->rememberGuestIdentity($user);
            $this->confirmOpen = false;
            $this->flashCode = $result['code'] ?? 'OK';
            $this->flashMessage = match ($result['code'] ?? '') {
                'REGISTERED' => 'ยืนยันแล้ว ที่นั่งของคุณได้รับการจองแล้ว',
                'WAITLISTED' => 'คุณอยู่ในรายชื่อรอแล้ว',
                'QUEUED' => 'คุณอยู่ในคิวแล้ว ระบบจะสมัครให้อัตโนมัติเมื่อถึงคิว',
                default => 'เสร็จสิ้น',
            };

            $this->redirect(route('my-registration'), navigate: true);
        } catch (DomainException $e) {
            $this->flashCode = $e->errorCode;
            $this->flashMessage = $e->getMessage();
            $this->confirmOpen = false;
        }
    }

    public function refreshSeats(): void
    {
        $this->club->load(['quota', 'round', 'media']);
    }

    public function render()
    {
        $this->club->loadMissing(['quota', 'round', 'media']);

        $viewer = $this->resolvedViewer();
        $own = null;

        if ($viewer) {
            $own = Registration::query()
                ->where('user_id', $viewer->id)
                ->where('registration_round_id', $this->club->registration_round_id)
                ->whereIn('status', ['confirmed', 'waitlisted'])
                ->first();
        }

        $remaining = $this->club->remainingSeats();
        $roundOpen = $this->club->round?->isRegistrationOpen() && $this->club->is_open;
        $queueBlocked = false;

        // Queue gate for already-identified viewers only; guests enter via confirm + intent (slice 4).
        if ($viewer && $roundOpen && $this->club->round?->virtual_queue_enabled) {
            $queueBlocked = ! app(VirtualQueueService::class)->userHasValidAdmission($viewer, $this->club->round);
        }

        $cta = $this->resolveCta($viewer, $own, $remaining, $roundOpen, $queueBlocked);
        $canPrintQr = Auth::user()?->canPrintClubQr($this->club) ?? false;

        return view('livewire.clubs.club-show', [
            'remaining' => $remaining,
            'own' => $own,
            'cta' => $cta,
            'roundOpen' => $roundOpen,
            'canPrintQr' => $canPrintQr,
            'jsonFallbackEnabled' => app(StudentDirectoryJsonFallback::class)->isEnabled(),
        ])->title($this->club->name);
    }

    private function resolvedViewer(): ?User
    {
        if (Auth::check()) {
            return Auth::user();
        }

        $identity = session('guest_identity');
        if (! is_array($identity)) {
            return null;
        }

        $code = (string) ($identity['student_code'] ?? '');

        if ($code === '') {
            return null;
        }

        return app(StudentIdentityService::class)->findByStudentCode($code);
    }

    private function rememberGuestIdentity(User $user): void
    {
        session([
            'guest_identity' => [
                'student_code' => $user->student_code,
                'name' => $user->name,
            ],
        ]);
    }

    private function resolveCta(?User $user, $own, int $remaining, bool $roundOpen, bool $queueBlocked = false): array
    {
        if ($own) {
            return [
                'type' => 'link',
                'label' => 'ดูการสมัครของฉัน',
                'href' => route('my-registration'),
                'style' => 'secondary',
            ];
        }

        if ($user && ! $user->isEligibleStudent()) {
            return [
                'type' => 'none',
                'banner' => 'คุณไม่มีสิทธิ์สมัครในรอบนี้',
            ];
        }

        if (! $roundOpen) {
            return [
                'type' => 'disabled',
                'label' => 'ปิดรับสมัครแล้ว',
                'banner' => 'ชมรมนี้ยังไม่เปิดรับสมัครในขณะนี้',
            ];
        }

        // Identified viewer still waiting for queue admission — show register anyway;
        // confirm path / intent (slice 4) handles queue. Avoid waiting-room CTA.
        if ($queueBlocked && $user) {
            // Fall through to register/waitlist actions; backend will create intent.
        }

        if ($remaining > 0) {
            return [
                'type' => 'action',
                'action' => 'register',
                'label' => 'สมัคร',
                'style' => 'primary',
            ];
        }

        if ($this->club->allow_waitlist) {
            return [
                'type' => 'action',
                'action' => 'waitlist',
                'label' => 'เข้าร่วมรายชื่อรอ',
                'style' => 'primary',
            ];
        }

        return [
            'type' => 'none',
            'banner' => 'ชมรมนี้เต็มแล้ว และไม่เปิดรายชื่อรอ',
        ];
    }
}
