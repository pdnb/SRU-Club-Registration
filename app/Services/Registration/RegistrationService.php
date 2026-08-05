<?php

namespace App\Services\Registration;

use App\Events\RegistrationConfirmed;
use App\Exceptions\DomainException;
use App\Jobs\PromoteWaitlistJob;
use App\Models\Club;
use App\Models\ClubQuota;
use App\Models\IdempotencyKey;
use App\Models\NotificationOutbox;
use App\Models\Registration;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Services\Clubs\SeatBroadcaster;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class RegistrationService
{
    public function __construct(
        private readonly VirtualQueueService $virtualQueue,
        private readonly SeatBroadcaster $seats,
    ) {}

    public function register(User $user, Club $club, string $idempotencyKey): array
    {
        return $this->mutate($user, 'register', $idempotencyKey, [
            'club_id' => $club->id,
            'action' => 'register',
        ], function () use ($user, $club) {
            return $this->performRegister($user, $club);
        });
    }

    public function joinWaitlist(User $user, Club $club, string $idempotencyKey): array
    {
        return $this->mutate($user, 'waitlist', $idempotencyKey, [
            'club_id' => $club->id,
            'action' => 'waitlist',
        ], function () use ($user, $club) {
            return $this->performWaitlist($user, $club);
        });
    }

    public function cancel(User $user, string $idempotencyKey, ?string $reason = null): array
    {
        return $this->mutate($user, 'cancel', $idempotencyKey, [
            'action' => 'cancel',
            'reason' => $reason,
        ], function () use ($user, $reason) {
            return $this->performCancel($user, $reason, overridePolicy: false, notify: true);
        });
    }

    /**
     * Staff override: cancel a specific active registration regardless of allow_cancel /
     * round status. Does not enqueue a student notification.
     */
    public function cancelByStaff(Registration $registration, string $idempotencyKey): array
    {
        $student = User::query()->findOrFail($registration->user_id);

        return $this->mutate($student, 'cancel', $idempotencyKey, [
            'action' => 'cancel_by_staff',
            'registration_id' => $registration->id,
            'reason' => 'staff_override',
        ], function () use ($student, $registration) {
            return $this->performCancel(
                $student,
                'staff_override',
                overridePolicy: true,
                notify: false,
                registrationId: $registration->id,
            );
        }, skipRateLimit: true);
    }

    /**
     * @param  callable(): array{code:int,body:array}  $callback
     */
    private function mutate(
        User $user,
        string $route,
        string $idempotencyKey,
        array $payload,
        callable $callback,
        bool $skipRateLimit = false,
    ): array {
        $requestHash = hash('sha256', json_encode($this->normalizePayload($payload)));

        $existing = IdempotencyKey::query()
            ->where('user_id', $user->id)
            ->where('key', $idempotencyKey)
            ->first();

        if ($existing) {
            if (! hash_equals($existing->request_hash, $requestHash)) {
                throw new DomainException('IDEMPOTENCY_KEY_REUSE', 'คีย์กันการส่งซ้ำถูกใช้กับข้อมูลอื่นแล้ว', 409);
            }

            return $existing->response_body;
        }

        if (! $skipRateLimit) {
            $this->assertRateLimit($user);
        }

        $lock = Cache::lock("register:user:{$user->id}", 5);

        if (! $lock->get()) {
            throw new DomainException('LOCK_BUSY', 'มีการสมัครอื่นกำลังดำเนินการอยู่', 429);
        }

        try {
            $result = DB::transaction(function () use ($callback, $user, $route, $idempotencyKey, $requestHash) {
                $outcome = $callback();

                IdempotencyKey::query()->create([
                    'user_id' => $user->id,
                    'key' => $idempotencyKey,
                    'route' => $route,
                    'request_hash' => $requestHash,
                    'response_code' => $outcome['code'],
                    'response_body' => $outcome['body'],
                    'created_at' => now(),
                ]);

                return $outcome['body'];
            });

            if (! $skipRateLimit) {
                RateLimiter::hit($this->rateLimitKey($user), 10);
            }

            return $result;
        } catch (QueryException $e) {
            if ($this->isUniqueViolation($e)) {
                throw new DomainException('ALREADY_REGISTERED', 'คุณมีการสมัครที่ใช้งานอยู่ในรอบนี้อยู่แล้ว', 409, previous: $e);
            }

            throw $e;
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array{code:int,body:array}
     */
    private function performRegister(User $user, Club $club): array
    {
        $club = Club::query()->with(['quota', 'round'])->findOrFail($club->id);

        $this->assertCanMutateRegistration($user, $club);

        if ($club->isFull()) {
            throw new DomainException('CLUB_FULL', 'ชมรมนี้ไม่มีที่นั่งเหลือแล้ว', 409, [
                'allow_waitlist' => (bool) $club->allow_waitlist,
            ]);
        }

        $quota = ClubQuota::query()
            ->where('club_id', $club->id)
            ->lockForUpdate()
            ->firstOrFail();

        if ($quota->registered_count >= $quota->capacity) {
            throw new DomainException('CLUB_FULL', 'ชมรมนี้ไม่มีที่นั่งเหลือแล้ว', 409, [
                'allow_waitlist' => (bool) $club->allow_waitlist,
            ]);
        }

        $updated = ClubQuota::query()
            ->where('club_id', $club->id)
            ->whereColumn('registered_count', '<', 'capacity')
            ->update([
                'registered_count' => DB::raw('registered_count + 1'),
                'version' => DB::raw('version + 1'),
                'updated_at' => now(),
            ]);

        if ($updated === 0) {
            throw new DomainException('CLUB_FULL', 'ชมรมนี้ไม่มีที่นั่งเหลือแล้ว', 409, [
                'allow_waitlist' => (bool) $club->allow_waitlist,
            ]);
        }

        $registration = Registration::query()->create([
            'user_id' => $user->id,
            'club_id' => $club->id,
            'registration_round_id' => $club->registration_round_id,
            'status' => 'confirmed',
            'receipt_number' => $this->receiptNumber(),
            'confirmed_at' => now(),
        ]);

        NotificationOutbox::query()->create([
            'user_id' => $user->id,
            'channel' => 'email',
            'template' => 'registration_success',
            'payload' => [
                'registration_id' => $registration->id,
                'club_id' => $club->id,
            ],
            'status' => 'pending',
            'available_at' => now(),
        ]);

        $quota->refresh();

        DB::afterCommit(function () use ($club, $registration) {
            $this->seats->dispatchForClub($club->id);
            event(new RegistrationConfirmed($registration->fresh(['club']), 'register'));
        });

        return [
            'code' => 200,
            'body' => [
                'code' => 'REGISTERED',
                'registration_id' => $registration->id,
                'status' => 'confirmed',
                'receipt_number' => $registration->receipt_number,
                'club_id' => $club->id,
                'remaining' => $quota->remaining(),
            ],
        ];
    }

    /**
     * @return array{code:int,body:array}
     */
    private function performWaitlist(User $user, Club $club): array
    {
        $club = Club::query()->with(['quota', 'round'])->findOrFail($club->id);

        $this->assertCanMutateRegistration($user, $club);

        if (! $club->allow_waitlist) {
            throw new DomainException('CLUB_FULL', 'ชมรมนี้เต็มแล้ว และไม่เปิดรายชื่อรอ', 409);
        }

        // Serialize waitlist position assignment on the quota row.
        $quota = ClubQuota::query()->where('club_id', $club->id)->lockForUpdate()->firstOrFail();

        if ($quota->registered_count < $quota->capacity) {
            throw new DomainException('CLUB_NOT_FULL', 'ยังมีที่นั่งว่าง โปรดสมัครแทนการเข้าคิวรอ', 409);
        }

        $nextPosition = (int) WaitlistEntry::query()
            ->where('club_id', $club->id)
            ->where('status', 'active')
            ->lockForUpdate()
            ->max('position');

        $registration = Registration::query()->create([
            'user_id' => $user->id,
            'club_id' => $club->id,
            'registration_round_id' => $club->registration_round_id,
            'status' => 'waitlisted',
        ]);

        $entry = WaitlistEntry::query()->create([
            'club_id' => $club->id,
            'user_id' => $user->id,
            'registration_id' => $registration->id,
            'position' => $nextPosition + 1,
            'status' => 'active',
        ]);

        return [
            'code' => 200,
            'body' => [
                'code' => 'WAITLISTED',
                'registration_id' => $registration->id,
                'status' => 'waitlisted',
                'waitlist_position' => $entry->position,
                'club_id' => $club->id,
            ],
        ];
    }

    /**
     * @return array{code:int,body:array}
     */
    private function performCancel(
        User $user,
        ?string $reason,
        bool $overridePolicy = false,
        bool $notify = true,
        ?int $registrationId = null,
    ): array {
        $query = Registration::query()
            ->with(['club.round', 'waitlistEntry'])
            ->where('user_id', $user->id)
            ->whereIn('status', ['confirmed', 'waitlisted'])
            ->lockForUpdate();

        if ($registrationId !== null) {
            $query->where('id', $registrationId);
        }

        $registration = $query->first();

        if (! $registration) {
            throw new DomainException('NOT_REGISTERED', 'ไม่มีการสมัครที่ใช้งานอยู่ให้ยกเลิก', 404);
        }

        $club = $registration->club;
        $round = $club->round;

        if (! $overridePolicy && (! $round->allowsCancel() || ! $club->allow_cancel)) {
            throw new DomainException('CANCEL_NOT_ALLOWED', 'ไม่อนุญาตให้ยกเลิกการสมัครนี้', 403);
        }

        $wasConfirmed = $registration->status === 'confirmed';

        $registration->update([
            'status' => 'cancelled',
            'cancelled_at' => now(),
            'cancel_reason' => $reason,
        ]);

        if ($registration->waitlistEntry && $registration->waitlistEntry->status === 'active') {
            $registration->waitlistEntry->update([
                'status' => 'withdrawn',
            ]);
        }

        if ($wasConfirmed) {
            ClubQuota::query()
                ->where('club_id', $club->id)
                ->where('registered_count', '>', 0)
                ->update([
                    'registered_count' => DB::raw('registered_count - 1'),
                    'version' => DB::raw('version + 1'),
                    'updated_at' => now(),
                ]);
        }

        if ($notify) {
            NotificationOutbox::query()->create([
                'user_id' => $user->id,
                'channel' => 'email',
                'template' => 'registration_cancelled',
                'payload' => [
                    'registration_id' => $registration->id,
                    'club_id' => $club->id,
                ],
                'status' => 'pending',
                'available_at' => now(),
            ]);
        }

        $body = [
            'code' => 'CANCELLED',
            'registration_id' => $registration->id,
            'club_id' => $club->id,
            'status' => 'cancelled',
        ];

        // Dispatch after successful commit via DB::afterCommit when available.
        DB::afterCommit(function () use ($club, $wasConfirmed) {
            if ($wasConfirmed) {
                $this->seats->dispatchForClub($club->id);
                PromoteWaitlistJob::dispatch($club->id);
            }
        });

        return [
            'code' => 200,
            'body' => $body,
        ];
    }

    private function assertCanMutateRegistration(User $user, Club $club): void
    {
        if (! $user->isEligibleStudent()) {
            throw new DomainException('NOT_ELIGIBLE', 'โปรไฟล์นักศึกษาของคุณไม่มีสิทธิ์สมัคร', 403);
        }

        $round = $club->round;

        if (! $round || ! $round->isRegistrationOpen()) {
            throw new DomainException('ROUND_NOT_OPEN', 'รอบนี้ยังไม่เปิดรับสมัคร', 403);
        }

        if (! $club->is_open) {
            throw new DomainException('ROUND_NOT_OPEN', 'ชมรมนี้ยังไม่เปิดรับสมัคร', 403);
        }

        if ($round->virtual_queue_enabled && ! $this->virtualQueue->userHasValidAdmission($user, $round)) {
            throw new DomainException('QUEUE_REQUIRED', 'ต้องมีบัตรคิวเสมือน', 403);
        }

        $active = Registration::query()
            ->where('user_id', $user->id)
            ->where('registration_round_id', $round->id)
            ->whereIn('status', ['confirmed', 'waitlisted'])
            ->exists();

        if ($active) {
            throw new DomainException('ALREADY_REGISTERED', 'คุณมีการสมัครที่ใช้งานอยู่ในรอบนี้อยู่แล้ว', 409);
        }
    }

    private function assertRateLimit(User $user): void
    {
        if (RateLimiter::tooManyAttempts($this->rateLimitKey($user), 1)) {
            throw new DomainException('RATE_LIMITED', 'มีการทำรายการบ่อยเกินไป โปรดลองใหม่ในอีกสักครู่', 429);
        }
    }

    private function rateLimitKey(User $user): string
    {
        return 'registration-mutate:'.$user->id;
    }

    private function normalizePayload(array $payload): array
    {
        ksort($payload);

        return $payload;
    }

    private function receiptNumber(): string
    {
        return strtoupper(Str::ulid()->toBase32());
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        $sqlState = $e->errorInfo[0] ?? '';
        $message = $e->getMessage();

        return $sqlState === '23000'
            || str_contains($message, 'UNIQUE constraint failed')
            || str_contains($message, 'registrations_user_round_active_unique');
    }
}
