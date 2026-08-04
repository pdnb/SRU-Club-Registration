<?php

namespace App\Services\Staff;

use App\Models\Club;
use App\Models\ClubQuota;
use App\Models\Registration;
use App\Models\RegistrationRound;
use App\Models\VirtualQueueTicket;
use App\Models\WaitlistEntry;

class MetricsSnapshot
{
    /**
     * @return array<string, mixed>
     */
    public function forRound(?RegistrationRound $round): array
    {
        if (! $round) {
            return [
                'round' => null,
                'confirmed' => 0,
                'waitlisted' => 0,
                'cancelled' => 0,
                'capacity' => 0,
                'remaining' => 0,
                'clubs_total' => 0,
                'clubs_full' => 0,
                'clubs_open' => 0,
                'regs_last_minute' => 0,
                'queue_waiting' => 0,
                'queue_admitted' => 0,
                'sampled_at' => now()->toIso8601String(),
            ];
        }

        $clubIds = Club::query()
            ->where('registration_round_id', $round->id)
            ->pluck('id');

        $confirmed = Registration::query()
            ->where('registration_round_id', $round->id)
            ->where('status', 'confirmed')
            ->count();

        $waitlisted = Registration::query()
            ->where('registration_round_id', $round->id)
            ->where('status', 'waitlisted')
            ->count();

        $cancelled = Registration::query()
            ->where('registration_round_id', $round->id)
            ->where('status', 'cancelled')
            ->count();

        $quotaAgg = ClubQuota::query()
            ->whereIn('club_id', $clubIds)
            ->selectRaw('COALESCE(SUM(capacity), 0) as capacity_sum, COALESCE(SUM(registered_count), 0) as registered_sum')
            ->first();

        $capacity = (int) ($quotaAgg->capacity_sum ?? 0);
        $registeredSeats = (int) ($quotaAgg->registered_sum ?? 0);

        $clubsTotal = $clubIds->count();
        $clubsOpen = Club::query()
            ->where('registration_round_id', $round->id)
            ->where('is_open', true)
            ->count();

        $clubsFull = ClubQuota::query()
            ->whereIn('club_id', $clubIds)
            ->whereColumn('registered_count', '>=', 'capacity')
            ->count();

        $regsLastMinute = Registration::query()
            ->where('registration_round_id', $round->id)
            ->where('status', 'confirmed')
            ->where('confirmed_at', '>=', now()->subMinute())
            ->count();

        $queueWaiting = 0;
        $queueAdmitted = 0;

        if ($round->virtual_queue_enabled) {
            $queueWaiting = VirtualQueueTicket::query()
                ->where('registration_round_id', $round->id)
                ->where('status', 'waiting')
                ->count();

            $queueAdmitted = VirtualQueueTicket::query()
                ->where('registration_round_id', $round->id)
                ->where('status', 'admitted')
                ->where(function ($q) {
                    $q->whereNull('expires_at')->orWhere('expires_at', '>=', now());
                })
                ->count();
        }

        $activeWaitlist = WaitlistEntry::query()
            ->whereIn('club_id', $clubIds)
            ->where('status', 'active')
            ->count();

        return [
            'round' => [
                'id' => $round->id,
                'name' => $round->name,
                'status' => $round->status,
                'virtual_queue_enabled' => (bool) $round->virtual_queue_enabled,
            ],
            'confirmed' => $confirmed,
            'waitlisted' => $waitlisted,
            'active_waitlist_entries' => $activeWaitlist,
            'cancelled' => $cancelled,
            'capacity' => $capacity,
            'registered_seats' => $registeredSeats,
            'remaining' => max(0, $capacity - $registeredSeats),
            'clubs_total' => $clubsTotal,
            'clubs_full' => $clubsFull,
            'clubs_open' => $clubsOpen,
            'regs_last_minute' => $regsLastMinute,
            'queue_waiting' => $queueWaiting,
            'queue_admitted' => $queueAdmitted,
            'sampled_at' => now()->toIso8601String(),
        ];
    }
}
