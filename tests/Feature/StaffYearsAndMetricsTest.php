<?php

namespace Tests\Feature;

use App\Livewire\Staff\AcademicYears;
use App\Livewire\Staff\Dashboard;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Club;
use App\Models\ClubQuota;
use App\Models\Permission;
use App\Models\Registration;
use App\Models\RegistrationRound;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class StaffYearsAndMetricsTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_create_and_activate_academic_year(): void
    {
        $existing = AcademicYear::query()->create([
            'code' => '2568',
            'name' => 'AY 2568',
            'is_active' => true,
        ]);

        $staff = $this->makeStaff(['academic_years.manage', 'metrics.view', 'rounds.manage']);

        $this->actingAs($staff);

        Livewire::test(AcademicYears::class)
            ->set('newCode', '2569')
            ->set('newName', 'Academic Year 2569')
            ->set('newIsActive', true)
            ->call('createYear')
            ->assertHasNoErrors()
            ->assertSet('flashMessage', 'Academic Year 2569 สร้างแล้ว');

        $this->assertDatabaseHas('academic_years', [
            'code' => '2569',
            'is_active' => 1,
        ]);
        $this->assertDatabaseHas('academic_years', [
            'id' => $existing->id,
            'is_active' => 0,
        ]);
        $this->assertSame(1, AuditLog::query()->where('action', 'academic_year.created')->count());
    }

    public function test_metrics_page_shows_round_snapshot(): void
    {
        [$round, $club] = $this->makeRoundWithClub();
        Registration::query()->create([
            'user_id' => $this->makeBareUser()->id,
            'club_id' => $club->id,
            'registration_round_id' => $round->id,
            'status' => 'confirmed',
            'receipt_number' => 'RTEST1',
            'confirmed_at' => now(),
        ]);
        ClubQuota::query()->where('club_id', $club->id)->update(['registered_count' => 1]);

        $staff = $this->makeStaff(['metrics.view', 'rounds.manage']);

        $this->actingAs($staff);

        Livewire::test(Dashboard::class)
            ->assertOk()
            ->assertSee('ที่นั่งที่ยืนยันแล้ว')
            ->assertSee('1')
            ->assertSee($round->name);
    }

    public function test_student_cannot_view_metrics_or_years(): void
    {
        $student = $this->makeStaff(['clubs.view'], roleName: 'student');

        $this->actingAs($student)
            ->get(route('staff.dashboard'))
            ->assertForbidden();

        $this->actingAs($student)
            ->get(route('staff.years'))
            ->assertForbidden();
    }

    /**
     * @return array{0: RegistrationRound, 1: Club}
     */
    private function makeRoundWithClub(): array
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
            'slug' => 'metrics-club',
            'name' => 'Metrics Club',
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

        return [$round, $club];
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

    private function makeBareUser(): User
    {
        return User::query()->create([
            'name' => 'Reg User',
            'email' => 'reg'.uniqid().'@example.ac.th',
            'student_code' => 'r'.uniqid(),
            'password' => Hash::make('password'),
            'auth_provider' => 'student_code',
            'is_active' => true,
        ]);
    }
}
