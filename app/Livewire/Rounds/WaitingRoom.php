<?php

namespace App\Livewire\Rounds;

use App\Exceptions\DomainException;
use App\Models\RegistrationRound;
use App\Services\Registration\VirtualQueueService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('ห้องรอคิว')]
class WaitingRoom extends Component
{
    public ?int $roundId = null;

    public ?string $flashCode = null;

    public ?string $flashMessage = null;

    public function mount(): void
    {
        abort_unless(Auth::check(), 403);

        $round = RegistrationRound::currentForWaitingRoom()
            ?? RegistrationRound::currentVisible();

        abort_unless($round, 404);

        $this->roundId = $round->id;
    }

    public function joinQueue(VirtualQueueService $queue): void
    {
        $user = Auth::user();
        abort_unless($user, 403);

        $round = $this->round();
        abort_unless($round, 404);

        try {
            $queue->ensureTicket($user, $round);
            $this->flashCode = null;
            $this->flashMessage = null;
        } catch (DomainException $e) {
            $this->flashCode = $e->errorCode;
            $this->flashMessage = $e->getMessage();
        }
    }

    public function refreshState(): void
    {
        // Livewire poll hook — state recomputed in render().
    }

    public function render(VirtualQueueService $queue)
    {
        $user = Auth::user();
        $round = $this->round();

        abort_unless($round && $user, 404);

        $secondsRemaining = $round->secondsUntilOpen();
        $registrationOpen = $round->isRegistrationOpen();
        $ticket = null;
        $peopleAhead = 0;
        $admitted = false;

        if ($round->virtual_queue_enabled && $round->acceptsVirtualQueue()) {
            $ticket = $queue->activeTicket($user, $round);
            if ($ticket) {
                $peopleAhead = $queue->peopleAhead($ticket);
                $admitted = $ticket->isAdmittedValid();
            }
        }

        $canContinue = $registrationOpen && (! $round->virtual_queue_enabled || $admitted);

        return view('livewire.rounds.waiting-room', [
            'round' => $round,
            'secondsRemaining' => $secondsRemaining,
            'registrationOpen' => $registrationOpen,
            'ticket' => $ticket,
            'peopleAhead' => $peopleAhead,
            'admitted' => $admitted,
            'canContinue' => $canContinue,
            'queueEnabled' => (bool) $round->virtual_queue_enabled,
        ]);
    }

    private function round(): ?RegistrationRound
    {
        if (! $this->roundId) {
            return null;
        }

        return RegistrationRound::query()->find($this->roundId);
    }
}
