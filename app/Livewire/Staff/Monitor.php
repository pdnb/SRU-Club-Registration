<?php

namespace App\Livewire\Staff;

use App\Services\Presence\PresenceTracker;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.console')]
#[Title('Concurrent Users')]
class Monitor extends Component
{
    public function mount(): void
    {
        abort_unless(Auth::user()?->hasPermission('metrics.view'), 403);
    }

    public function refreshPresence(): void
    {
        // Poll hook — snapshot recomputed in render().
    }

    public function render(PresenceTracker $presence)
    {
        return view('livewire.staff.monitor', [
            'snapshot' => $presence->snapshot(),
        ]);
    }
}
