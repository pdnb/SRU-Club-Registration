<?php

namespace App\Events;

use App\Models\Registration;
use App\Models\WaitlistEntry;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class WaitlistPromoted implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public WaitlistEntry $entry,
        public Registration $registration,
        public int $previousPosition,
    ) {
        $this->registration->loadMissing('club');
    }

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('user.'.$this->registration->user_id),
        ];
    }

    public function broadcastAs(): string
    {
        return 'WaitlistPromoted';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'waitlist_id' => $this->entry->id,
            'registration_id' => $this->registration->id,
            'club_id' => $this->registration->club_id,
            'club_name' => $this->registration->club?->name,
            'previous_position' => $this->previousPosition,
            'promoted_at' => $this->entry->promoted_at?->toIso8601String(),
        ];
    }
}
