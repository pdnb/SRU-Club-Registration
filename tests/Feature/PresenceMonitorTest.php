<?php

namespace Tests\Feature;

use App\Livewire\Staff\Monitor;
use App\Models\AcademicYear;
use App\Models\Club;
use App\Models\ClubQuota;
use App\Models\Permission;
use App\Models\RegistrationRound;
use App\Models\Role;
use App\Models\User;
use App\Services\Presence\PresenceTracker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class PresenceMonitorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['presence.driver' => 'array']);
        app(PresenceTracker::class)->resetMemory();
    }

    public function test_heartbeat_increments_global_and_club_counts(): void
    {
        $club = $this->makeClub();

        $this->postJson(route('presence.heartbeat'), ['club_id' => $club->id])
            ->assertNoContent();

        $snapshot = app(PresenceTracker::class)->snapshot();

        $this->assertSame(1, $snapshot['total']);
        $this->assertCount(1, $snapshot['by_club']);
        $this->assertSame($club->id, $snapshot['by_club'][0]['club_id']);
        $this->assertSame(1, $snapshot['by_club'][0]['count']);
        $this->assertSame($club->name, $snapshot['by_club'][0]['name']);
    }

    public function test_heartbeat_without_club_counts_global_only(): void
    {
        $this->makeClub();

        $this->postJson(route('presence.heartbeat'), [])
            ->assertNoContent();

        $snapshot = app(PresenceTracker::class)->snapshot();

        $this->assertSame(1, $snapshot['total']);
        $this->assertSame([], $snapshot['by_club']);
    }

    public function test_stale_heartbeats_are_excluded_after_active_window(): void
    {
        $club = $this->makeClub();

        $this->postJson(route('presence.heartbeat'), ['club_id' => $club->id])
            ->assertNoContent();

        $this->assertSame(1, app(PresenceTracker::class)->snapshot()['total']);

        $this->travel(61)->seconds();

        $snapshot = app(PresenceTracker::class)->snapshot();

        $this->assertSame(0, $snapshot['total']);
        $this->assertSame([], $snapshot['by_club']);
    }

    public function test_staff_with_metrics_view_can_open_monitor(): void
    {
        $staff = $this->makeStaff(['metrics.view']);

        $this->actingAs($staff)
            ->get(route('staff.monitor'))
            ->assertOk()
            ->assertSee('Concurrent Users');

        Livewire::actingAs($staff)
            ->test(Monitor::class)
            ->assertOk()
            ->assertSee('ผู้ใช้ออนไลน์โดยประมาณ');
    }

    public function test_user_without_metrics_view_cannot_open_monitor(): void
    {
        $student = $this->makeStaff(['clubs.view'], roleName: 'student');

        $this->actingAs($student)
            ->get(route('staff.monitor'))
            ->assertForbidden();
    }

    private function makeClub(): Club
    {
        $year = AcademicYear::query()->create([
            'code' => '2568',
            'name' => 'AY 2568',
            'is_active' => true,
        ]);

        $round = RegistrationRound::query()->create([
            'academic_year_id' => $year->id,
            'name' => 'First Round',
            'status' => 'open',
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addDay(),
            'allow_cancel' => true,
            'virtual_queue_enabled' => false,
        ]);

        $club = Club::query()->create([
            'registration_round_id' => $round->id,
            'slug' => 'presence-club',
            'name' => 'Presence Club',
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

        return $club;
    }

    /**
     * @param  list<string>  $permissions
     */
    private function makeStaff(array $permissions, string $roleName = 'staff'): User
    {
        $role = Role::query()->firstOrCreate(
            ['name' => $roleName],
            ['label' => ucfirst($roleName)]
        );

        foreach ($permissions as $name) {
            $permission = Permission::query()->firstOrCreate(['name' => $name], ['label' => $name]);
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }

        $user = User::query()->create([
            'name' => $roleName,
            'email' => $roleName.uniqid().'@example.ac.th',
            'student_code' => 'u'.uniqid(),
            'password' => Hash::make('password'),
            'auth_provider' => 'student_code',
            'is_active' => true,
        ]);

        $user->roles()->attach($role);

        return $user->fresh(['roles.permissions']);
    }
}
