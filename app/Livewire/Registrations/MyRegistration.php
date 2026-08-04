<?php

namespace App\Livewire\Registrations;

use App\Exceptions\DomainException;
use App\Models\Registration;
use App\Models\RegistrationIntent;
use App\Models\User;
use App\Services\Registration\RegistrationService;
use App\Services\Registration\VirtualQueueService;
use App\Services\Students\StudentIdentityService;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('การสมัครของฉัน')]
class MyRegistration extends Component
{
    public string $student_code = '';

    public string $phone = '';

    public bool $lookedUp = false;

    public bool $confirmOpen = false;

    public string $idempotencyKey = '';

    public ?string $flashCode = null;

    public ?string $flashMessage = null;

    public function mount(): void
    {
        $identity = session('guest_identity');
        if (is_array($identity)) {
            $this->student_code = (string) ($identity['student_code'] ?? '');
            $this->phone = (string) ($identity['phone'] ?? '');

            if ($this->student_code !== '' && $this->phone !== '') {
                $this->lookedUp = true;
            }
        }
    }

    public function lookup(): void
    {
        $this->validate([
            'student_code' => ['required', 'string', 'max:32'],
            'phone' => ['required', 'string', 'max:32'],
        ], [], [
            'student_code' => 'รหัสนักศึกษา',
            'phone' => 'เบอร์โทรศัพท์',
        ]);

        $user = app(StudentIdentityService::class)
            ->findByStudentCodeAndPhone($this->student_code, $this->phone);

        if ($user === null) {
            $this->lookedUp = true;
            $this->flashCode = 'NOT_FOUND';
            $this->flashMessage = 'ไม่พบข้อมูลที่ตรงกับรหัสนักศึกษาและเบอร์โทรศัพท์';

            return;
        }

        session([
            'guest_identity' => [
                'student_code' => $user->student_code,
                'phone' => $user->phone,
                'name' => $user->name,
            ],
        ]);

        $this->lookedUp = true;
        $this->flashCode = null;
        $this->flashMessage = null;
    }

    public function clearLookup(): void
    {
        session()->forget('guest_identity');
        $this->lookedUp = false;
        $this->student_code = '';
        $this->phone = '';
        $this->confirmOpen = false;
        $this->flashCode = null;
        $this->flashMessage = null;
    }

    public function openCancel(): void
    {
        $this->idempotencyKey = (string) Str::uuid();
        $this->confirmOpen = true;
        $this->flashCode = null;
        $this->flashMessage = null;
    }

    public function closeCancel(): void
    {
        $this->confirmOpen = false;
    }

    public function cancel(RegistrationService $service, VirtualQueueService $queue): void
    {
        $user = $this->resolvedUser();
        abort_unless($user, 403);

        try {
            $intent = $this->pendingIntentFor($user);
            if ($intent) {
                $intent->update(['status' => RegistrationIntent::STATUS_CANCELLED]);
                if ($intent->round) {
                    $queue->cancelActiveTickets($user, $intent->round);
                }
                $this->confirmOpen = false;
                $this->flashCode = 'CANCELLED';
                $this->flashMessage = 'ยกเลิกคิวสมัครแล้ว';

                return;
            }

            $result = $service->cancel($user, $this->idempotencyKey);
            $this->confirmOpen = false;
            $this->flashCode = $result['code'] ?? 'CANCELLED';
            $this->flashMessage = 'การสมัครของคุณถูกยกเลิกแล้ว';
        } catch (DomainException $e) {
            $this->flashCode = $e->errorCode;
            $this->flashMessage = $e->getMessage();
            $this->confirmOpen = false;
        }
    }

    public function render()
    {
        $user = $this->lookedUp ? $this->resolvedUser() : null;
        $registration = null;
        $intent = null;
        $canCancel = false;

        if ($user) {
            $registration = Registration::query()
                ->with(['club.quota', 'club.round', 'waitlistEntry'])
                ->where('user_id', $user->id)
                ->whereIn('status', ['confirmed', 'waitlisted'])
                ->latest('id')
                ->first();

            $intent = $registration ? null : $this->pendingIntentFor($user);

            if ($registration) {
                $canCancel = $registration->club->round?->allowsCancel()
                    && $registration->club->allow_cancel;
            } elseif ($intent) {
                $canCancel = true;
            }
        }

        return view('livewire.registrations.my-registration', [
            'user' => $user,
            'registration' => $registration,
            'intent' => $intent,
            'canCancel' => $canCancel,
        ]);
    }

    private function resolvedUser(): ?User
    {
        if ($this->student_code === '' || $this->phone === '') {
            return null;
        }

        return app(StudentIdentityService::class)
            ->findByStudentCodeAndPhone($this->student_code, $this->phone);
    }

    private function pendingIntentFor(User $user): ?RegistrationIntent
    {
        return RegistrationIntent::query()
            ->with(['club.round'])
            ->where('user_id', $user->id)
            ->where('status', RegistrationIntent::STATUS_PENDING)
            ->latest('id')
            ->first();
    }
}
