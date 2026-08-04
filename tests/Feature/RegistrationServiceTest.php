<?php

namespace Tests\Feature;

use App\Exceptions\DomainException;
use App\Models\AcademicYear;
use App\Models\Club;
use App\Models\ClubQuota;
use App\Models\Permission;
use App\Models\Registration;
use App\Models\RegistrationRound;
use App\Models\Role;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\Registration\RegistrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\TestCase;

class RegistrationServiceTest extends TestCase
{
    use RefreshDatabase;

    private RegistrationService $service;

    private RegistrationRound $round;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(RegistrationService::class);
        $this->seedRoles();
        $this->round = $this->makeOpenRound();
    }

    public function test_register_does_not_oversell_capacity(): void
    {
        $club = $this->makeClub(capacity: 3);
        $users = collect(range(1, 4))->map(fn ($i) => $this->makeEligibleStudent("u{$i}"));

        $confirmed = 0;
        $full = 0;

        foreach ($users as $user) {
            try {
                $this->service->register($user, $club, (string) Str::uuid());
                $confirmed++;
            } catch (DomainException $e) {
                $this->assertSame('CLUB_FULL', $e->errorCode);
                $full++;
            }
        }

        $this->assertSame(3, $confirmed);
        $this->assertSame(1, $full);
        $this->assertSame(3, ClubQuota::query()->where('club_id', $club->id)->value('registered_count'));
        $this->assertSame(3, Registration::query()->where('club_id', $club->id)->where('status', 'confirmed')->count());
    }

    public function test_one_active_registration_per_student_per_round(): void
    {
        $clubA = $this->makeClub(capacity: 10, slug: 'club-a');
        $clubB = $this->makeClub(capacity: 10, slug: 'club-b');
        $user = $this->makeEligibleStudent('solo');

        $this->service->register($user, $clubA, (string) Str::uuid());

        $this->clearRateLimit($user);

        try {
            $this->service->register($user, $clubB, (string) Str::uuid());
            $this->fail('Expected ALREADY_REGISTERED');
        } catch (DomainException $e) {
            $this->assertSame('ALREADY_REGISTERED', $e->errorCode);
        }

        $this->assertSame(1, Registration::query()->where('user_id', $user->id)->whereIn('status', ['confirmed', 'waitlisted'])->count());
    }

    public function test_idempotent_register_replays_same_outcome(): void
    {
        $club = $this->makeClub(capacity: 5);
        $user = $this->makeEligibleStudent('idem');
        $key = (string) Str::uuid();

        $first = $this->service->register($user, $club, $key);
        $second = $this->service->register($user, $club, $key);

        $this->assertSame($first, $second);
        $this->assertSame(1, Registration::query()->where('user_id', $user->id)->count());
        $this->assertSame(1, ClubQuota::query()->where('club_id', $club->id)->value('registered_count'));
    }

    public function test_idempotency_key_reuse_with_different_body_fails(): void
    {
        $clubA = $this->makeClub(capacity: 5, slug: 'a');
        $clubB = $this->makeClub(capacity: 5, slug: 'b');
        $user = $this->makeEligibleStudent('reuse');
        $key = (string) Str::uuid();

        $this->service->register($user, $clubA, $key);

        $this->clearRateLimit($user);

        try {
            $this->service->register($user, $clubB, $key);
            $this->fail('Expected IDEMPOTENCY_KEY_REUSE');
        } catch (DomainException $e) {
            $this->assertSame('IDEMPOTENCY_KEY_REUSE', $e->errorCode);
        }
    }

    public function test_waitlist_when_full_and_cancel_promotes(): void
    {
        $club = $this->makeClub(capacity: 1, slug: 'tiny');
        $holder = $this->makeEligibleStudent('holder');
        $waiter = $this->makeEligibleStudent('waiter');

        $this->service->register($holder, $club, (string) Str::uuid());
        $this->service->joinWaitlist($waiter, $club, (string) Str::uuid());

        $this->assertDatabaseHas('registrations', [
            'user_id' => $waiter->id,
            'status' => 'waitlisted',
        ]);
        $this->assertDatabaseHas('waitlist_entries', [
            'user_id' => $waiter->id,
            'status' => 'active',
            'position' => 1,
        ]);

        $this->clearRateLimit($holder);
        $this->service->cancel($holder, (string) Str::uuid());

        $this->assertDatabaseHas('registrations', [
            'user_id' => $waiter->id,
            'status' => 'confirmed',
        ]);
        $this->assertDatabaseHas('waitlist_entries', [
            'user_id' => $waiter->id,
            'status' => 'promoted',
        ]);
        $this->assertSame(1, ClubQuota::query()->where('club_id', $club->id)->value('registered_count'));
    }

    public function test_public_club_detail_shows_register_cta_without_auth(): void
    {
        $club = $this->makeClub(capacity: 5, slug: 'public-club');

        $this->get(route('clubs.show', $club))
            ->assertOk()
            ->assertSee($club->name)
            ->assertSee('สมัคร')
            ->assertDontSee('เข้าสู่ระบบเพื่อสมัคร');
    }

    public function test_my_registration_is_public_lookup_page(): void
    {
        $this->get(route('my-registration'))
            ->assertOk()
            ->assertSee('รหัสนักศึกษา');
    }

    private function seedRoles(): void
    {
        $role = Role::query()->create(['name' => 'student', 'label' => 'Student']);
        foreach ([
            'clubs.view',
            'registrations.create',
            'registrations.view_own',
            'registrations.cancel_own',
            'waitlist.join',
        ] as $name) {
            $permission = Permission::query()->create(['name' => $name, 'label' => $name]);
            $role->permissions()->attach($permission);
        }
    }

    private function makeOpenRound(): RegistrationRound
    {
        $year = AcademicYear::query()->create([
            'code' => '2568',
            'name' => 'AY 2568',
            'is_active' => true,
        ]);

        return RegistrationRound::query()->create([
            'academic_year_id' => $year->id,
            'name' => 'Round 1',
            'status' => 'open',
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addDay(),
            'allow_cancel' => true,
            'virtual_queue_enabled' => false,
        ]);
    }

    private function makeClub(int $capacity, string $slug = 'club'): Club
    {
        $club = Club::query()->create([
            'registration_round_id' => $this->round->id,
            'slug' => $slug,
            'name' => ucfirst($slug),
            'is_open' => true,
            'allow_cancel' => true,
            'allow_waitlist' => true,
            'sort_order' => 1,
        ]);

        ClubQuota::query()->create([
            'club_id' => $club->id,
            'capacity' => $capacity,
            'registered_count' => 0,
            'version' => 0,
            'updated_at' => now(),
        ]);

        return $club->fresh(['quota', 'round']);
    }

    private function makeEligibleStudent(string $code): User
    {
        $user = User::query()->create([
            'name' => $code,
            'email' => $code.'@example.ac.th',
            'student_code' => $code,
            'password' => Hash::make('password'),
            'auth_provider' => 'student_code',
            'is_active' => true,
        ]);

        StudentProfile::query()->create([
            'user_id' => $user->id,
            'status' => 'eligible',
        ]);

        $user->roles()->attach(Role::query()->where('name', 'student')->first());

        RateLimiter::clear('registration-mutate:'.$user->id);

        return $user->fresh(['studentProfile', 'roles']);
    }

    private function clearRateLimit(User $user): void
    {
        RateLimiter::clear('registration-mutate:'.$user->id);
    }
}
