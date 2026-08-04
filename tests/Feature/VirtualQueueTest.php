<?php

namespace Tests\Feature;

use App\Exceptions\DomainException;
use App\Jobs\AdmitVirtualQueueTicketsJob;
use App\Livewire\Rounds\WaitingRoom;
use App\Models\AcademicYear;
use App\Models\Club;
use App\Models\ClubQuota;
use App\Models\Permission;
use App\Models\Registration;
use App\Models\RegistrationRound;
use App\Models\Role;
use App\Models\StudentProfile;
use App\Models\User;
use App\Models\VirtualQueueTicket;
use App\Services\Registration\RegistrationService;
use App\Services\Registration\VirtualQueueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class VirtualQueueTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_requires_admitted_ticket_when_queue_enabled(): void
    {
        [$round, $club, $user] = $this->makeQueuedOpenRound();
        $service = app(RegistrationService::class);

        try {
            $service->register($user, $club, (string) Str::uuid());
            $this->fail('Expected QUEUE_REQUIRED');
        } catch (DomainException $e) {
            $this->assertSame('QUEUE_REQUIRED', $e->errorCode);
        }

        $this->assertDatabaseCount('registrations', 0);
    }

    public function test_admitted_ticket_allows_register(): void
    {
        [$round, $club, $user] = $this->makeQueuedOpenRound();
        $queue = app(VirtualQueueService::class);
        $service = app(RegistrationService::class);

        $ticket = $queue->ensureTicket($user, $round);
        $this->assertSame('waiting', $ticket->status);

        $admitted = $queue->admitBatch($round);
        $this->assertSame(1, $admitted);
        $this->assertTrue($queue->userHasValidAdmission($user, $round->fresh()));

        $result = $service->register($user, $club->fresh(['quota', 'round']), (string) Str::uuid());

        $this->assertSame('REGISTERED', $result['code']);
        $this->assertDatabaseHas('registrations', [
            'user_id' => $user->id,
            'club_id' => $club->id,
            'status' => 'confirmed',
        ]);
    }

    public function test_ensure_ticket_is_idempotent_per_user(): void
    {
        [$round, $club, $user] = $this->makeQueuedOpenRound();
        $queue = app(VirtualQueueService::class);

        $first = $queue->ensureTicket($user, $round);
        $second = $queue->ensureTicket($user, $round);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, VirtualQueueTicket::query()->where('user_id', $user->id)->count());
    }

    public function test_admit_job_releases_waiting_tickets(): void
    {
        [$round, $club, $user] = $this->makeQueuedOpenRound(admitRate: 2);
        $other = $this->makeEligibleStudent('u2');
        $queue = app(VirtualQueueService::class);

        $queue->ensureTicket($user, $round);
        $queue->ensureTicket($other, $round);

        (new AdmitVirtualQueueTicketsJob)->handle($queue);

        $this->assertSame(2, VirtualQueueTicket::query()->where('status', 'admitted')->count());
    }

    public function test_waiting_room_page_shows_countdown_and_join_queue(): void
    {
        [$round] = $this->makeQueuedWaitingRound();
        $user = $this->makeEligibleStudent('wait');

        $this->actingAs($user);

        Livewire::test(WaitingRoom::class)
            ->assertOk()
            ->assertSee($round->name)
            ->assertSee('เข้าคิว')
            ->call('joinQueue')
            ->assertSee('คุณอยู่ในคิวแล้ว');

        $this->assertDatabaseHas('virtual_queue_tickets', [
            'user_id' => $user->id,
            'registration_round_id' => $round->id,
            'status' => 'waiting',
        ]);
    }

    public function test_expired_admission_blocks_register_again(): void
    {
        [$round, $club, $user] = $this->makeQueuedOpenRound();
        $queue = app(VirtualQueueService::class);
        $service = app(RegistrationService::class);

        $ticket = $queue->ensureTicket($user, $round);
        $queue->admitBatch($round);

        VirtualQueueTicket::query()->whereKey($ticket->id)->update([
            'expires_at' => now()->subMinute(),
        ]);

        RateLimiter::clear('registration-mutate:'.$user->id);

        try {
            $service->register($user, $club->fresh(['quota', 'round']), (string) Str::uuid());
            $this->fail('Expected QUEUE_REQUIRED');
        } catch (DomainException $e) {
            $this->assertSame('QUEUE_REQUIRED', $e->errorCode);
        }

        $this->assertSame(0, Registration::query()->count());
    }

    /**
     * @return array{0: RegistrationRound, 1: Club, 2: User}
     */
    private function makeQueuedOpenRound(int $admitRate = 30): array
    {
        $this->seedStudentRole();

        $year = AcademicYear::query()->create([
            'code' => '2568',
            'name' => 'AY 2568',
            'is_active' => true,
        ]);

        $round = RegistrationRound::query()->create([
            'academic_year_id' => $year->id,
            'name' => 'Queued Round',
            'status' => 'open',
            'waiting_room_opens_at' => now()->subHour(),
            'opens_at' => now()->subMinutes(5),
            'closes_at' => now()->addDay(),
            'allow_cancel' => true,
            'virtual_queue_enabled' => true,
            'virtual_queue_admit_rate' => $admitRate,
        ]);

        $club = Club::query()->create([
            'registration_round_id' => $round->id,
            'slug' => 'queued-club',
            'name' => 'Queued Club',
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

        $user = $this->makeEligibleStudent('queued');

        return [$round, $club->fresh(['quota', 'round']), $user];
    }

    /**
     * @return array{0: RegistrationRound}
     */
    private function makeQueuedWaitingRound(): array
    {
        $this->seedStudentRole();

        $year = AcademicYear::query()->create([
            'code' => '2568',
            'name' => 'AY 2568',
            'is_active' => true,
        ]);

        $round = RegistrationRound::query()->create([
            'academic_year_id' => $year->id,
            'name' => 'Pre-open Round',
            'status' => 'waiting_room',
            'waiting_room_opens_at' => now()->subHour(),
            'opens_at' => now()->addMinutes(10),
            'closes_at' => now()->addDay(),
            'allow_cancel' => true,
            'virtual_queue_enabled' => true,
            'virtual_queue_admit_rate' => 30,
        ]);

        return [$round];
    }

    private function seedStudentRole(): void
    {
        if (Role::query()->where('name', 'student')->exists()) {
            return;
        }

        $role = Role::query()->create(['name' => 'student', 'label' => 'Student']);
        foreach ([
            'clubs.view',
            'registrations.create',
            'registrations.view_own',
            'registrations.cancel_own',
            'waitlist.join',
            'queue.ticket',
            'rounds.waiting_room',
        ] as $name) {
            $permission = Permission::query()->create(['name' => $name, 'label' => $name]);
            $role->permissions()->attach($permission);
        }
    }

    private function makeEligibleStudent(string $code): User
    {
        $this->seedStudentRole();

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
}
