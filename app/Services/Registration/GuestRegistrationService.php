<?php

namespace App\Services\Registration;

use App\Exceptions\DomainException;
use App\Models\Club;
use App\Models\Registration;
use App\Models\RegistrationIntent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GuestRegistrationService
{
    public function __construct(
        private readonly RegistrationService $registrations,
        private readonly VirtualQueueService $virtualQueue,
    ) {}

    /**
     * @return array{code: string, status?: string, registration_id?: int, club_id?: int, intent_id?: int}
     */
    public function submit(User $user, Club $club, string $action, string $idempotencyKey): array
    {
        $club = Club::query()->with(['quota', 'round'])->findOrFail($club->id);
        $round = $club->round;

        if (! $round) {
            throw new DomainException('ROUND_NOT_OPEN', 'รอบนี้ยังไม่เปิดรับสมัคร', 403);
        }

        $activeRegistration = Registration::query()
            ->where('user_id', $user->id)
            ->where('registration_round_id', $round->id)
            ->whereIn('status', ['confirmed', 'waitlisted'])
            ->exists();

        if ($activeRegistration) {
            throw new DomainException('ALREADY_REGISTERED', 'คุณมีการสมัครที่ใช้งานอยู่ในรอบนี้อยู่แล้ว', 409);
        }

        $pendingIntent = RegistrationIntent::query()
            ->where('user_id', $user->id)
            ->where('registration_round_id', $round->id)
            ->where('status', RegistrationIntent::STATUS_PENDING)
            ->first();

        if ($pendingIntent) {
            return [
                'code' => 'QUEUED',
                'intent_id' => $pendingIntent->id,
                'club_id' => $pendingIntent->club_id,
                'status' => 'pending',
            ];
        }

        if (
            $round->virtual_queue_enabled
            && ! $this->virtualQueue->userHasValidAdmission($user, $round)
        ) {
            return $this->enqueueIntent($user, $club, $action, $idempotencyKey);
        }

        return match ($action) {
            'register' => $this->registrations->register($user, $club, $idempotencyKey),
            'waitlist' => $this->registrations->joinWaitlist($user, $club, $idempotencyKey),
            default => throw new DomainException('INVALID_ACTION', 'การดำเนินการไม่ถูกต้อง', 400),
        };
    }

    /**
     * @return array{code: string, intent_id: int, club_id: int, status: string}
     */
    private function enqueueIntent(User $user, Club $club, string $action, string $idempotencyKey): array
    {
        $desired = $action === 'waitlist' ? 'waitlist' : 'register';

        return DB::transaction(function () use ($user, $club, $desired, $idempotencyKey) {
            $this->virtualQueue->ensureTicket($user, $club->round);

            $intent = RegistrationIntent::query()->create([
                'user_id' => $user->id,
                'club_id' => $club->id,
                'registration_round_id' => $club->registration_round_id,
                'status' => RegistrationIntent::STATUS_PENDING,
                'desired_action' => $desired,
                'idempotency_key' => $idempotencyKey ?: (string) Str::uuid(),
            ]);

            return [
                'code' => 'QUEUED',
                'intent_id' => $intent->id,
                'club_id' => $club->id,
                'status' => 'pending',
            ];
        });
    }
}
