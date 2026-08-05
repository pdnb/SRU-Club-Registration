<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Club;
use App\Models\ClubQuota;
use App\Models\Registration;
use App\Models\RegistrationRound;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoadTestVerifyCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_verify_passes_when_quota_matches_confirmed(): void
    {
        $club = $this->makeClub(capacity: 2, registered: 1);
        $user = User::query()->create([
            'name' => 'Load Test Student',
            'student_code' => 'LT000001',
            'password' => null,
            'auth_provider' => 'student_code',
            'is_active' => true,
        ]);

        Registration::query()->create([
            'user_id' => $user->id,
            'club_id' => $club->id,
            'registration_round_id' => $club->registration_round_id,
            'status' => 'confirmed',
            'receipt_number' => 'R-1',
            'confirmed_at' => now(),
        ]);

        $this->artisan('loadtest:verify', ['--club' => $club->slug])
            ->assertSuccessful();
    }

    public function test_verify_fails_on_oversell(): void
    {
        $club = $this->makeClub(capacity: 1, registered: 2);

        $this->artisan('loadtest:verify', ['--club' => $club->slug])
            ->assertFailed();
    }

    private function makeClub(int $capacity, int $registered): Club
    {
        $year = AcademicYear::query()->create([
            'code' => 'LT',
            'name' => 'Load Test',
            'is_active' => true,
        ]);

        $round = RegistrationRound::query()->create([
            'academic_year_id' => $year->id,
            'name' => 'Load Test Round',
            'status' => 'open',
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addDay(),
            'allow_cancel' => true,
            'virtual_queue_enabled' => false,
        ]);

        $club = Club::query()->create([
            'registration_round_id' => $round->id,
            'slug' => 'load-test-club',
            'name' => 'Load Test Club',
            'is_open' => true,
            'allow_cancel' => true,
            'allow_waitlist' => true,
            'require_invite_code' => false,
            'sort_order' => 0,
        ]);

        ClubQuota::query()->create([
            'club_id' => $club->id,
            'capacity' => $capacity,
            'registered_count' => $registered,
            'version' => 0,
            'updated_at' => now(),
        ]);

        return $club;
    }
}
