<?php

namespace App\Livewire\Staff;

use App\Models\RegistrationRound;
use App\Services\Staff\MetricsSnapshot;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.console')]
#[Title('Dashboard')]
class Dashboard extends Component
{
    public ?int $roundId = null;

    public function mount(): void
    {
        abort_unless(Auth::user()?->hasPermission('metrics.view'), 403);

        $round = RegistrationRound::query()
            ->where('status', 'open')
            ->orderByDesc('opens_at')
            ->first()
            ?? RegistrationRound::query()->orderByDesc('opens_at')->first();

        $this->roundId = $round?->id;
    }

    public function refreshMetrics(): void
    {
        // Poll hook — metrics recomputed in render().
    }

    public function render(MetricsSnapshot $metrics)
    {
        $rounds = RegistrationRound::query()->orderByDesc('opens_at')->get();
        $round = $this->roundId
            ? RegistrationRound::query()->find($this->roundId)
            : null;

        return view('livewire.staff.dashboard', [
            'rounds' => $rounds,
            'snapshot' => $metrics->forRound($round),
        ]);
    }
}
