<?php

namespace App\Services\Clubs;

use App\Events\SeatsUpdated;
use App\Models\ClubQuota;
use Illuminate\Support\Facades\DB;

class SeatBroadcaster
{
    public function dispatchForClub(int $clubId): void
    {
        $quota = ClubQuota::query()->where('club_id', $clubId)->first();

        if (! $quota) {
            return;
        }

        event(new SeatsUpdated($quota));
    }

    public function dispatchAfterCommit(int $clubId): void
    {
        DB::afterCommit(function () use ($clubId) {
            $this->dispatchForClub($clubId);
        });
    }
}
