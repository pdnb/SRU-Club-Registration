<?php

namespace Tests\Feature;

use App\Events\RegistrationConfirmed;
use App\Events\SeatsUpdated;
use App\Models\AcademicYear;
use App\Models\Club;
use App\Models\ClubQuota;
use App\Models\Permission;
use App\Models\RegistrationRound;
use App\Models\Role;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\Registration\RegistrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;

class SeatsUpdatedBroadcastTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_dispatches_registration_confirmed(): void
    {
        Event::fake([SeatsUpdated::class, RegistrationConfirmed::class]);

        [$club, $user] = $this->makeClubAndStudent();

        app(RegistrationService::class)->register($user, $club, (string) Str::uuid());

        Event::assertDispatched(RegistrationConfirmed::class, function (RegistrationConfirmed $event) use ($user, $club) {
            return $event->registration->user_id === $user->id
                && $event->registration->club_id === $club->id
                && $event->source === 'register'
                && $event->broadcastWith()['status'] === 'confirmed';
        });
    }

    public function test_register_dispatches_seats_updated(): void
    {
        Event::fake([SeatsUpdated::class]);

        [$club, $user] = $this->makeClubAndStudent();

        app(RegistrationService::class)->register($user, $club, (string) Str::uuid());

        Event::assertDispatched(SeatsUpdated::class, function (SeatsUpdated $event) use ($club) {
            return $event->quota->club_id === $club->id
                && $event->broadcastWith()['remaining'] === 9
                && $event->broadcastWith()['registered_count'] === 1;
        });
    }

    public function test_cancel_confirmed_dispatches_seats_updated(): void
    {
        Event::fake([SeatsUpdated::class]);

        [$club, $user] = $this->makeClubAndStudent();
        $service = app(RegistrationService::class);

        $service->register($user, $club, (string) Str::uuid());
        RateLimiter::clear('registration-mutate:'.$user->id);
        Event::fake([SeatsUpdated::class]);

        $service->cancel($user, (string) Str::uuid());

        Event::assertDispatched(SeatsUpdated::class, function (SeatsUpdated $event) use ($club) {
            return $event->quota->club_id === $club->id
                && $event->broadcastWith()['registered_count'] === 0;
        });
    }

    public function test_authenticated_user_can_authorize_seats_channel(): void
    {
        [$club, $user] = $this->makeClubAndStudent();

        $this->actingAs($user)
            ->post('/broadcasting/auth', [
                'channel_name' => 'private-club.'.$club->id.'.seats',
                'socket_id' => '1234.5678',
            ])
            ->assertOk();
    }

    /**
     * @return array{0: Club, 1: User}
     */
    private function makeClubAndStudent(): array
    {
        $role = Role::query()->create(['name' => 'student', 'label' => 'Student']);
        foreach (['clubs.view', 'registrations.create', 'registrations.cancel_own', 'waitlist.join'] as $name) {
            $permission = Permission::query()->create(['name' => $name, 'label' => $name]);
            $role->permissions()->attach($permission);
        }

        $year = AcademicYear::query()->create([
            'code' => '2568',
            'name' => 'AY 2568',
            'is_active' => true,
        ]);

        $round = RegistrationRound::query()->create([
            'academic_year_id' => $year->id,
            'name' => 'Round 1',
            'status' => 'open',
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addDay(),
            'allow_cancel' => true,
            'virtual_queue_enabled' => false,
        ]);

        $club = Club::query()->create([
            'registration_round_id' => $round->id,
            'slug' => 'live-seats',
            'name' => 'Live Seats Club',
            'is_open' => true,
            'allow_cancel' => true,
            'allow_waitlist' => true,
            'sort_order' => 1,
        ]);

        ClubQuota::query()->create([
            'club_id' => $club->id,
            'capacity' => 10,
            'registered_count' => 0,
            'version' => 0,
            'updated_at' => now(),
        ]);

        $user = User::query()->create([
            'name' => 'Student',
            'email' => 'live@example.ac.th',
            'student_code' => 'live001',
            'password' => Hash::make('password'),
            'auth_provider' => 'student_code',
            'is_active' => true,
        ]);

        StudentProfile::query()->create([
            'user_id' => $user->id,
            'status' => 'eligible',
        ]);

        $user->roles()->attach($role);
        RateLimiter::clear('registration-mutate:'.$user->id);

        return [$club->fresh(['quota', 'round']), $user->fresh(['roles.permissions', 'studentProfile'])];
    }
}
