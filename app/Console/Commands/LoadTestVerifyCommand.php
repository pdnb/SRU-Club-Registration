<?php

namespace App\Console\Commands;

use App\Models\Club;
use App\Models\Registration;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class LoadTestVerifyCommand extends Command
{
    protected $signature = 'loadtest:verify {--club=load-test-club : Club slug to verify}';

    protected $description = 'Verify registration integrity after a load-test run (no oversell, no double seat-rights)';

    public function handle(): int
    {
        $slug = (string) $this->option('club');
        $club = Club::query()->with(['quota', 'round'])->where('slug', $slug)->first();

        if ($club === null) {
            $this->error("Club [{$slug}] not found.");

            return self::FAILURE;
        }

        if ($club->quota === null) {
            $this->error("Club [{$slug}] has no quota row.");

            return self::FAILURE;
        }

        $failed = false;
        $quota = $club->quota;
        $confirmed = Registration::query()
            ->where('club_id', $club->id)
            ->where('status', 'confirmed')
            ->count();
        $waitlisted = Registration::query()
            ->where('club_id', $club->id)
            ->where('status', 'waitlisted')
            ->count();

        $this->info("Club: {$club->name} ({$club->slug})");
        $this->line("Capacity: {$quota->capacity}");
        $this->line("Quota registered_count: {$quota->registered_count}");
        $this->line("Confirmed rows: {$confirmed}");
        $this->line("Waitlisted rows: {$waitlisted}");

        if ($quota->registered_count > $quota->capacity) {
            $this->error('OVERSELL: registered_count exceeds capacity.');
            $failed = true;
        } else {
            $this->info('OK: registered_count <= capacity');
        }

        if ($quota->registered_count !== $confirmed) {
            $this->error("MISMATCH: registered_count ({$quota->registered_count}) != confirmed rows ({$confirmed}).");
            $failed = true;
        } else {
            $this->info('OK: registered_count matches confirmed registrations');
        }

        $roundId = $club->registration_round_id;
        $duplicates = Registration::query()
            ->select('user_id', DB::raw('COUNT(*) as active_count'))
            ->where('registration_round_id', $roundId)
            ->whereIn('status', ['confirmed', 'waitlisted'])
            ->groupBy('user_id')
            ->having('active_count', '>', 1)
            ->get();

        if ($duplicates->isNotEmpty()) {
            $this->error('DOUBLE SEAT-RIGHT: '.$duplicates->count().' user(s) have >1 active registration in this round.');
            foreach ($duplicates->take(10) as $row) {
                $this->line("  user_id={$row->user_id} active_count={$row->active_count}");
            }
            $failed = true;
        } else {
            $this->info('OK: no user has >1 active seat-right in this round');
        }

        if ($failed) {
            $this->error('loadtest:verify FAILED');

            return self::FAILURE;
        }

        $this->info('loadtest:verify PASSED');

        return self::SUCCESS;
    }
}
