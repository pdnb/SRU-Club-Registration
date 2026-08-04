<?php

namespace Tests\Feature;

use App\Contracts\StudentDirectory;
use App\Livewire\Auth\Login;
use App\Livewire\Clubs\ClubShow;
use App\Livewire\Registrations\MyRegistration;
use App\Models\AcademicYear;
use App\Models\Club;
use App\Models\ClubQuota;
use App\Models\Permission;
use App\Models\RegistrationRound;
use App\Models\Role;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\Students\FakeStudentDirectory;
use App\Services\Students\StudentRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class StudentFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(StudentDirectory::class, new FakeStudentDirectory([
            new StudentRecord(studentCode: '65010001', eligible: true),
        ]));
    }

    public function test_guest_can_register_from_club_show(): void
    {
        $club = $this->makeOpenClub();

        Livewire::test(ClubShow::class, ['club' => $club])
            ->call('openConfirm', 'register')
            ->set('student_code', '65010001')
            ->set('name', 'Demo Student')
            ->set('phone', '0812345678')
            ->call('confirm')
            ->assertRedirect(route('my-registration'));

        $user = User::query()->where('student_code', '65010001')->firstOrFail();

        $this->assertDatabaseHas('registrations', [
            'user_id' => $user->id,
            'club_id' => $club->id,
            'status' => 'confirmed',
        ]);
    }

    public function test_my_registration_empty_state_when_not_registered(): void
    {
        Livewire::test(MyRegistration::class)
            ->set('student_code', '65010001')
            ->set('phone', '0812345678')
            ->call('lookup')
            ->assertOk()
            ->assertSee('คุณยังไม่ได้สมัครในรอบนี้')
            ->assertDontSee('ยกเลิกการสมัคร?');
    }

    public function test_my_registration_cancel_sheet_when_registered(): void
    {
        $club = $this->makeOpenClub();

        Livewire::test(ClubShow::class, ['club' => $club])
            ->call('openConfirm', 'register')
            ->set('student_code', '65010001')
            ->set('name', 'Demo Student')
            ->set('phone', '0812345678')
            ->call('confirm');

        Livewire::test(MyRegistration::class)
            ->call('openCancel')
            ->assertSee('ยกเลิกการสมัคร?')
            ->assertSee($club->name)
            ->assertSee('การดำเนินการนี้จะคืนที่นั่ง');
    }

    public function test_student_only_password_login_is_rejected(): void
    {
        $role = Role::query()->create(['name' => 'student', 'label' => 'Student']);
        $user = User::query()->create([
            'name' => 'Demo Student',
            'student_code' => '65010001',
            'password' => Hash::make('password'),
            'auth_provider' => 'student_code',
            'is_active' => true,
        ]);
        $user->roles()->attach($role);

        Livewire::test(Login::class)
            ->set('student_code', '65010001')
            ->set('password', 'password')
            ->call('login')
            ->assertHasErrors('student_code')
            ->assertSee('นักศึกษาไม่ต้องเข้าสู่ระบบ');

        $this->assertGuest();
    }

    public function test_staff_can_still_log_in_with_student_code(): void
    {
        $this->seedStaff();

        Livewire::test(Login::class)
            ->set('student_code', '65019999')
            ->set('password', 'password')
            ->call('login')
            ->assertHasNoErrors()
            ->assertRedirect(route('staff.dashboard'));

        $this->assertAuthenticated();
    }

    private function seedStaff(): User
    {
        $role = Role::query()->create(['name' => 'staff', 'label' => 'Staff']);
        foreach (['rounds.manage', 'clubs.manage', 'metrics.view', 'quotas.manage'] as $name) {
            $permission = Permission::query()->create(['name' => $name, 'label' => $name]);
            $role->permissions()->attach($permission);
        }

        $user = User::query()->create([
            'name' => 'Staff',
            'email' => 'staff@example.ac.th',
            'student_code' => '65019999',
            'password' => Hash::make('password'),
            'auth_provider' => 'local',
            'is_active' => true,
        ]);

        $user->roles()->attach($role);

        return $user;
    }

    private function makeOpenClub(): Club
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
            'virtual_queue_enabled' => false,
        ]);

        $club = Club::query()->create([
            'registration_round_id' => $round->id,
            'name' => 'Robotics Club',
            'slug' => 'robotics',
            'is_open' => true,
            'allow_waitlist' => true,
            'allow_cancel' => true,
        ]);

        ClubQuota::query()->create([
            'club_id' => $club->id,
            'capacity' => 30,
            'registered_count' => 0,
            'version' => 1,
        ]);

        return $club->fresh(['quota', 'round']);
    }
}
