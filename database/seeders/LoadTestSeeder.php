<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\Club;
use App\Models\ClubQuota;
use App\Models\Registration;
use App\Models\RegistrationRound;
use App\Models\WaitlistEntry;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class LoadTestSeeder extends Seeder
{
    public const CLUB_SLUG = 'load-test-club';

    public function run(): void
    {
        $studentCount = max(1, (int) env('LOADTEST_STUDENTS', 2000));
        $capacity = max(1, (int) env('LOADTEST_CAPACITY', 50));

        $year = AcademicYear::query()->firstOrCreate(
            ['code' => 'LT'],
            ['name' => 'Load Test Year', 'is_active' => true]
        );

        $round = RegistrationRound::query()->updateOrCreate(
            ['academic_year_id' => $year->id, 'name' => 'Load Test Round'],
            [
                'status' => 'open',
                'waiting_room_opens_at' => now()->subHour(),
                'opens_at' => now()->subMinutes(5),
                'closes_at' => now()->addDays(7),
                'allow_cancel' => true,
                'virtual_queue_enabled' => false,
            ]
        );

        $club = Club::query()->updateOrCreate(
            [
                'registration_round_id' => $round->id,
                'slug' => self::CLUB_SLUG,
            ],
            [
                'name' => 'Load Test Club',
                'is_open' => true,
                'allow_cancel' => true,
                'allow_waitlist' => true,
                'require_invite_code' => false,
                'sort_order' => 0,
            ]
        );

        WaitlistEntry::query()->where('club_id', $club->id)->delete();
        Registration::query()->where('club_id', $club->id)->delete();

        ClubQuota::query()->updateOrCreate(
            ['club_id' => $club->id],
            [
                'capacity' => $capacity,
                'registered_count' => 0,
                'version' => 0,
                'updated_at' => now(),
            ]
        );

        $csvPath = base_path('loadtest/students.csv');
        File::ensureDirectoryExists(dirname($csvPath));

        $handle = fopen($csvPath, 'w');
        fputcsv($handle, ['student_code', 'name']);

        for ($i = 1; $i <= $studentCount; $i++) {
            $code = sprintf('LT%06d', $i);
            fputcsv($handle, [$code, 'Load Test '.$code]);
        }

        fclose($handle);

        $this->command?->info("Load-test club: /clubs/{$club->slug}");
        $this->command?->info("Capacity: {$capacity} | Students CSV: {$studentCount} rows → {$csvPath}");
        $this->command?->warn('Set STUDENT_DIRECTORY_DRIVER=loadtest on staging (never production).');
    }
}
