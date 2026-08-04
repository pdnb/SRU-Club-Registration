<?php

namespace App\Jobs;

use App\Models\RegistrationRound;
use App\Services\Registration\VirtualQueueService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class AdmitVirtualQueueTicketsJob implements ShouldQueue
{
    use Queueable;

    public function handle(VirtualQueueService $queue): void
    {
        $rounds = RegistrationRound::query()
            ->where('virtual_queue_enabled', true)
            ->whereIn('status', ['waiting_room', 'open'])
            ->get();

        foreach ($rounds as $round) {
            $admitted = $queue->admitBatch($round);

            if ($admitted > 0) {
                ProcessRegistrationIntentsJob::dispatch($round->id);
            }
        }
    }
}
