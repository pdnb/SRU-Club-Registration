<?php

namespace Tests\Feature;

use App\Livewire\Staff\AuditLogs;
use App\Livewire\Staff\ClubMembers;
use App\Livewire\Staff\Students;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Club;
use App\Models\ClubQuota;
use App\Models\Permission;
use App\Models\RegistrationRound;
use App\Models\Role;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class StaffOpsCompleteTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_assign_and_remove_officer(): void
    {
        [$club] = $this->makeClub();
        $staff = $this->makeUser('staff', ['clubs.manage', 'clubs.view_members', 'users.manage']);
        $candidate = $this->makeUser('student', ['clubs.view']);
        Role::query()->firstOrCreate(['name' => 'club_officer'], ['label' => 'Club Officer']);

        $this->actingAs($staff);

        Livewire::test(ClubMembers::class, ['club' => $club])
            ->set('tab', 'officers')
            ->set('officerStudentCode', $candidate->student_code)
            ->set('officerTitle', 'Advisor')
            ->call('assignOfficer')
            ->assertHasNoErrors()
            ->assertSee($candidate->name);

        $this->assertTrue($club->officers()->where('users.id', $candidate->id)->exists());
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'club.officer_assigned',
            'auditable_id' => $club->id,
        ]);

        Livewire::test(ClubMembers::class, ['club' => $club->fresh()])
            ->call('removeOfficer', $candidate->id)
            ->assertHasNoErrors();

        $this->assertFalse($club->officers()->where('users.id', $candidate->id)->exists());
    }

    public function test_audit_and_students_pages_require_permissions(): void
    {
        $staff = $this->makeUser('staff', ['audit.view', 'students.view']);
        $student = $this->makeUser('student', ['clubs.view']);
        StudentProfile::query()->create([
            'user_id' => $student->id,
            'status' => 'eligible',
            'faculty_code' => 'ENG',
            'synced_at' => now(),
        ]);

        AuditLog::query()->create([
            'actor_id' => $staff->id,
            'action' => 'round.updated',
            'auditable_type' => RegistrationRound::class,
            'auditable_id' => 1,
            'properties' => ['ok' => true],
            'created_at' => now(),
        ]);

        $this->actingAs($staff);
        Livewire::test(AuditLogs::class)->assertOk()->assertSee('round.updated');
        Livewire::test(Students::class)->assertOk()->assertSee($student->name);

        $blocked = $this->makeUser('club_officer', ['clubs.view_members']);
        $this->actingAs($blocked)->get(route('staff.audit'))->assertForbidden();
        $this->actingAs($blocked)->get(route('staff.students'))->assertForbidden();
    }

    /**
     * @return array{0: Club}
     */
    private function makeClub(): array
    {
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
            'slug' => 'ops-club',
            'name' => 'Ops Club',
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

        return [$club->fresh(['quota', 'round'])];
    }

    /**
     * @param  list<string>  $permissions
     */
    private function makeUser(string $roleName, array $permissions): User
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
            'name' => ucfirst($roleName).' '.uniqid(),
            'email' => $roleName.uniqid().'@example.ac.th',
            'student_code' => substr($roleName, 0, 4).uniqid(),
            'password' => Hash::make('password'),
            'auth_provider' => 'student_code',
            'is_active' => true,
        ]);

        $user->roles()->attach($role);

        return $user->fresh(['roles.permissions']);
    }
}
