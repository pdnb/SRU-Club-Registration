<?php

namespace App\Events;

use App\Models\ClubQuota;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SeatsUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public ClubQuota $quota) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('club.'.$this->quota->club_id.'.seats'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'SeatsUpdated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'club_id' => $this->quota->club_id,
            'capacity' => (int) $this->quota->capacity,
            'registered_count' => (int) $this->quota->registered_count,
            'remaining' => $this->quota->remaining(),
            'version' => (int) $this->quota->version,
            'updated_at' => $this->quota->updated_at?->toIso8601String(),
        ];
    }
}
