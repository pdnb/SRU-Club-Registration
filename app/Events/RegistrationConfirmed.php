<?php

namespace App\Events;

use App\Models\Registration;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class RegistrationConfirmed implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public Registration $registration,
        public string $source = 'register',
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
        return 'RegistrationConfirmed';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'registration_id' => $this->registration->id,
            'club_id' => $this->registration->club_id,
            'club_name' => $this->registration->club?->name,
            'status' => 'confirmed',
            'receipt_number' => $this->registration->receipt_number,
            'confirmed_at' => $this->registration->confirmed_at?->toIso8601String(),
            'source' => $this->source,
        ];
    }
}
