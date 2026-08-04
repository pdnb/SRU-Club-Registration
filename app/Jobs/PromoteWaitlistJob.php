<?php

namespace App\Jobs;

use App\Events\RegistrationConfirmed;
use App\Events\WaitlistPromoted;
use App\Models\Club;
use App\Models\ClubQuota;
use App\Models\NotificationOutbox;
use App\Models\Registration;
use App\Models\WaitlistEntry;
use App\Services\Clubs\SeatBroadcaster;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PromoteWaitlistJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $clubId) {}

    public function handle(SeatBroadcaster $seats): void
    {
        $promotedRegistration = null;
        $promotedEntry = null;
        $previousPosition = null;

        DB::transaction(function () use (&$promotedRegistration, &$promotedEntry, &$previousPosition) {
            $club = Club::query()->with('round')->find($this->clubId);

            if (! $club) {
                return;
            }

            $quota = ClubQuota::query()
                ->where('club_id', $club->id)
                ->lockForUpdate()
                ->first();

            if (! $quota || $quota->registered_count >= $quota->capacity) {
                return;
            }

            while ($quota->registered_count < $quota->capacity) {
                $entry = WaitlistEntry::query()
                    ->where('club_id', $club->id)
                    ->where('status', 'active')
                    ->orderBy('position')
                    ->lockForUpdate()
                    ->first();

                if (! $entry) {
                    return;
                }

                $user = $entry->user()->with('studentProfile')->first();
                $registration = Registration::query()->lockForUpdate()->find($entry->registration_id);

                if (! $user || ! $registration) {
                    $entry->update(['status' => 'expired']);

                    continue;
                }

                if ($user->studentProfile?->status !== 'eligible') {
                    $entry->update(['status' => 'expired']);
                    $registration->update([
                        'status' => 'cancelled',
                        'cancelled_at' => now(),
                        'cancel_reason' => 'ineligible_on_promote',
                    ]);

                    continue;
                }

                $otherActive = Registration::query()
                    ->where('user_id', $user->id)
                    ->where('registration_round_id', $club->registration_round_id)
                    ->where('id', '!=', $registration->id)
                    ->whereIn('status', ['confirmed', 'waitlisted'])
                    ->exists();

                if ($otherActive) {
                    $entry->update(['status' => 'withdrawn']);
                    $registration->update([
                        'status' => 'cancelled',
                        'cancelled_at' => now(),
                        'cancel_reason' => 'other_active_registration',
                    ]);

                    continue;
                }

                $updated = ClubQuota::query()
                    ->where('club_id', $club->id)
                    ->whereColumn('registered_count', '<', 'capacity')
                    ->update([
                        'registered_count' => DB::raw('registered_count + 1'),
                        'version' => DB::raw('version + 1'),
                        'updated_at' => now(),
                    ]);

                if ($updated === 0) {
                    return;
                }

                $previousPosition = (int) $entry->position;

                $entry->update([
                    'status' => 'promoted',
                    'promoted_at' => now(),
                ]);

                $registration->update([
                    'status' => 'confirmed',
                    'confirmed_at' => now(),
                    'receipt_number' => $registration->receipt_number ?: strtoupper(Str::ulid()->toBase32()),
                ]);

                NotificationOutbox::query()->create([
                    'user_id' => $user->id,
                    'channel' => 'email',
                    'template' => 'waitlist_promoted',
                    'payload' => [
                        'registration_id' => $registration->id,
                        'club_id' => $club->id,
                    ],
                    'status' => 'pending',
                    'available_at' => now(),
                ]);

                $quota->refresh();
                $promotedRegistration = $registration->fresh(['club']);
                $promotedEntry = $entry->fresh();

                // Promote at most one seat per cancel-driven job.
                return;
            }
        });

        if ($promotedRegistration && $promotedEntry) {
            $seats->dispatchForClub($this->clubId);
            event(new RegistrationConfirmed($promotedRegistration, 'waitlist_promotion'));
            event(new WaitlistPromoted($promotedEntry, $promotedRegistration, (int) $previousPosition));
        }
    }
}
