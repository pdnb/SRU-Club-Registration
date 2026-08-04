<?php

namespace App\Livewire\Display;

use App\Models\Club;
use App\Models\RegistrationRound;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.wall')]
#[Title('ติดตามการสมัครชมรม')]
class WallDashboard extends Component
{
    public const PAGE_SIZE = 10;

    public const ROTATE_SECONDS = 10;

    public function render()
    {
        $round = RegistrationRound::currentVisible();

        $clubs = collect();

        if ($round) {
            $clubs = Club::query()
                ->with('quota')
                ->withCount([
                    'waitlistEntries as active_waitlist_count' => fn ($query) => $query->where('status', 'active'),
                ])
                ->where('registration_round_id', $round->id)
                ->where('is_open', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get();
        }

        $pageCount = max(1, (int) ceil($clubs->count() / self::PAGE_SIZE));
        $pageIndex = $this->currentPageIndex($pageCount);
        $pageClubs = $clubs->slice($pageIndex * self::PAGE_SIZE, self::PAGE_SIZE)->values();

        return view('livewire.display.wall-dashboard', [
            'round' => $round,
            'clubs' => $pageClubs,
            'allClubCount' => $clubs->count(),
            'pageIndex' => $pageIndex,
            'pageCount' => $pageCount,
            'statusRows' => $this->statusRows($pageClubs),
        ]);
    }

    /**
     * @param  Collection<int, Club>  $clubs
     * @return Collection<int, array{name: string, remaining: int, capacity: int, registered: int, fill_percent: int, chip_class: string, chip_label: string, waitlist_label: string|null}>
     */
    private function statusRows(Collection $clubs): Collection
    {
        return $clubs->map(function (Club $club) {
            $capacity = (int) ($club->quota?->capacity ?? 0);
            $registered = (int) ($club->quota?->registered_count ?? 0);
            $remaining = $club->remainingSeats();
            $fillPercent = $capacity > 0
                ? (int) min(100, round(($registered / $capacity) * 100))
                : 0;
            $chipClass = $remaining === 0
                ? 'seat-chip-full'
                : ($remaining <= 5 ? 'seat-chip-few' : 'seat-chip-open');
            $chipLabel = $remaining === 0 ? 'เต็ม' : 'เหลือ '.$remaining;
            $waitlistLabel = null;

            if ($remaining === 0 && $club->allow_waitlist) {
                $waitlistLabel = 'รอคิว '.(int) $club->active_waitlist_count;
            }

            return [
                'name' => $club->name,
                'remaining' => $remaining,
                'capacity' => $capacity,
                'registered' => $registered,
                'fill_percent' => $fillPercent,
                'chip_class' => $chipClass,
                'chip_label' => $chipLabel,
                'waitlist_label' => $waitlistLabel,
            ];
        });
    }

    private function currentPageIndex(int $pageCount): int
    {
        if ($pageCount <= 1) {
            return 0;
        }

        return (int) (floor(now()->timestamp / self::ROTATE_SECONDS) % $pageCount);
    }
}
