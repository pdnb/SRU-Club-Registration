<?php

namespace App\Jobs;

use App\Exceptions\DomainException;
use App\Models\RegistrationIntent;
use App\Services\Registration\RegistrationService;
use App\Services\Registration\VirtualQueueService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class ProcessRegistrationIntentsJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly ?int $roundId = null,
    ) {}

    public function handle(RegistrationService $registrations, VirtualQueueService $queue): void
    {
        $query = RegistrationIntent::query()
            ->with(['user.studentProfile', 'club.quota', 'club.round', 'round'])
            ->where('status', RegistrationIntent::STATUS_PENDING)
            ->orderBy('id');

        if ($this->roundId !== null) {
            $query->where('registration_round_id', $this->roundId);
        }

        foreach ($query->get() as $intent) {
            $this->processOne($intent, $registrations, $queue);
        }
    }

    private function processOne(
        RegistrationIntent $intent,
        RegistrationService $registrations,
        VirtualQueueService $queue,
    ): void {
        $user = $intent->user;
        $club = $intent->club;
        $round = $intent->round ?? $club?->round;

        if (! $user || ! $club || ! $round) {
            $intent->update([
                'status' => RegistrationIntent::STATUS_FAILED,
                'failure_reason' => 'Missing user, club, or round',
            ]);

            return;
        }

        if (! $queue->userHasValidAdmission($user, $round)) {
            return;
        }

        $intent->update(['status' => RegistrationIntent::STATUS_PROCESSING]);

        RateLimiter::clear('registration-mutate:'.$user->id);

        try {
            $key = $intent->idempotency_key ?: (string) Str::uuid();

            if ($intent->desired_action === 'waitlist') {
                $registrations->joinWaitlist($user, $club, $key);
            } else {
                try {
                    $registrations->register($user, $club, $key);
                } catch (DomainException $e) {
                    if ($e->errorCode === 'CLUB_FULL' && $club->allow_waitlist) {
                        RateLimiter::clear('registration-mutate:'.$user->id);
                        $registrations->joinWaitlist($user, $club, (string) Str::uuid());
                    } else {
                        throw $e;
                    }
                }
            }

            $intent->update([
                'status' => RegistrationIntent::STATUS_FULFILLED,
                'failure_reason' => null,
            ]);
        } catch (DomainException $e) {
            $intent->update([
                'status' => RegistrationIntent::STATUS_FAILED,
                'failure_reason' => $e->errorCode.': '.$e->getMessage(),
            ]);
        } catch (\Throwable $e) {
            $intent->update([
                'status' => RegistrationIntent::STATUS_FAILED,
                'failure_reason' => $e->getMessage(),
            ]);
        }
    }
}
