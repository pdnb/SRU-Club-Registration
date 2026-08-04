<?php

namespace App\Livewire\Clubs;

use App\Models\Club;
use App\Models\RegistrationRound;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.app', ['padBottom' => false])]
#[Title('เลือกชมรม')]
class ClubIndex extends Component
{
    #[Url]
    public string $search = '';

    public function mount(): void
    {
        // Guests no longer wait in a waiting-room page; queue runs in the background.
    }

    public function render()
    {
        $round = RegistrationRound::currentVisible();

        $clubs = collect();

        if ($round) {
            $query = Club::query()
                ->with('quota')
                ->where('registration_round_id', $round->id)
                ->orderBy('sort_order')
                ->orderBy('name');

            if ($this->search !== '') {
                $term = '%'.$this->search.'%';
                $query->where('name', 'like', $term);
            }

            $clubs = $query->get();
        }

        return view('livewire.clubs.club-index', [
            'round' => $round,
            'clubs' => $clubs,
            'showWaitingBanner' => false,
        ]);
    }
}
