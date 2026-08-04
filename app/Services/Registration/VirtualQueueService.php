<?php

namespace App\Services\Registration;

use App\Exceptions\DomainException;
use App\Models\RegistrationRound;
use App\Models\User;
use App\Models\VirtualQueueTicket;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class VirtualQueueService
{
    public const ADMISSION_TTL_SECONDS = 120;

    public function userHasValidAdmission(User $user, RegistrationRound $round): bool
    {
        if (! $round->virtual_queue_enabled) {
            return true;
        }

        $this->expireStaleForUser($user, $round);

        return VirtualQueueTicket::query()
            ->where('user_id', $user->id)
            ->where('registration_round_id', $round->id)
            ->where('status', 'admitted')
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>=', now());
            })
            ->exists();
    }

    public function activeTicket(User $user, RegistrationRound $round): ?VirtualQueueTicket
    {
        $this->expireStaleForUser($user, $round);

        return VirtualQueueTicket::query()
            ->where('user_id', $user->id)
            ->where('registration_round_id', $round->id)
            ->whereIn('status', ['waiting', 'admitted'])
            ->orderByDesc('id')
            ->first();
    }

    public function ensureTicket(User $user, RegistrationRound $round): VirtualQueueTicket
    {
        if (! $round->virtual_queue_enabled) {
            throw new DomainException('QUEUE_NOT_ENABLED', 'รอบนี้ไม่ได้เปิดคิวเสมือน', 403);
        }

        if (! $round->acceptsVirtualQueue()) {
            throw new DomainException('ROUND_NOT_OPEN', 'รอบนี้ยังไม่รับบัตรคิว', 403);
        }

        $existing = $this->activeTicket($user, $round);

        if ($existing) {
            if ($existing->status === 'waiting' || $existing->isAdmittedValid()) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($user, $round) {
            $locked = VirtualQueueTicket::query()
                ->where('user_id', $user->id)
                ->where('registration_round_id', $round->id)
                ->whereIn('status', ['waiting', 'admitted'])
                ->lockForUpdate()
                ->orderByDesc('id')
                ->first();

            if ($locked && ($locked->status === 'waiting' || $locked->isAdmittedValid())) {
                return $locked;
            }

            if ($locked && $locked->status === 'admitted' && ! $locked->isAdmittedValid()) {
                $locked->update(['status' => 'expired']);
            }

            $nextPosition = (int) VirtualQueueTicket::query()
                ->where('registration_round_id', $round->id)
                ->lockForUpdate()
                ->max('position') + 1;

            return VirtualQueueTicket::query()->create([
                'registration_round_id' => $round->id,
                'user_id' => $user->id,
                'ticket_code' => strtoupper(Str::ulid()->toBase32()),
                'position' => max(1, $nextPosition),
                'status' => 'waiting',
            ]);
        });
    }

    public function peopleAhead(VirtualQueueTicket $ticket): int
    {
        if ($ticket->status !== 'waiting') {
            return 0;
        }

        return (int) VirtualQueueTicket::query()
            ->where('registration_round_id', $ticket->registration_round_id)
            ->where('status', 'waiting')
            ->where('position', '<', $ticket->position)
            ->count();
    }

    /**
     * Admit up to admit_rate waiting tickets for the round.
     */
    public function admitBatch(RegistrationRound $round): int
    {
        if (! $round->virtual_queue_enabled) {
            return 0;
        }

        $rate = max(1, (int) ($round->virtual_queue_admit_rate ?: 30));

        return DB::transaction(function () use ($round, $rate) {
            $this->expireStaleForRound($round);

            $tickets = VirtualQueueTicket::query()
                ->where('registration_round_id', $round->id)
                ->where('status', 'waiting')
                ->orderBy('position')
                ->limit($rate)
                ->lockForUpdate()
                ->get();

            $admitted = 0;
            $expiresAt = now()->addSeconds(self::ADMISSION_TTL_SECONDS);

            foreach ($tickets as $ticket) {
                $ticket->update([
                    'status' => 'admitted',
                    'admitted_at' => now(),
                    'expires_at' => $expiresAt,
                ]);
                $admitted++;
            }

            return $admitted;
        });
    }

    public function expireStaleForUser(User $user, RegistrationRound $round): void
    {
        VirtualQueueTicket::query()
            ->where('user_id', $user->id)
            ->where('registration_round_id', $round->id)
            ->where('status', 'admitted')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->update(['status' => 'expired']);
    }

    public function expireStaleForRound(RegistrationRound $round): void
    {
        VirtualQueueTicket::query()
            ->where('registration_round_id', $round->id)
            ->where('status', 'admitted')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->update(['status' => 'expired']);
    }

    public function cancelActiveTickets(User $user, RegistrationRound $round): void
    {
        VirtualQueueTicket::query()
            ->where('user_id', $user->id)
            ->where('registration_round_id', $round->id)
            ->whereIn('status', ['waiting', 'admitted'])
            ->update(['status' => 'expired']);
    }
}
