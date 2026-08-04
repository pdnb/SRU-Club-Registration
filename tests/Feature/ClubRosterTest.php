<?php

namespace Tests\Feature;

use App\Livewire\Staff\ClubMembers;
use App\Livewire\Staff\ClubRosterIndex;
use App\Models\AcademicYear;
use App\Models\Club;
use App\Models\ClubQuota;
use App\Models\Permission;
use App\Models\Registration;
use App\Models\RegistrationRound;
use App\Models\Role;
use App\Models\StudentProfile;
use App\Models\User;
use App\Models\WaitlistEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class ClubRosterTest extends TestCase
{
    use RefreshDatabase;

    public function test_officer_sees_only_assigned_club_on_roster(): void
    {
        [$assigned, $other] = $this->makeTwoClubs();
        $officer = $this->makeUser('club_officer', [
            'clubs.view',
            'clubs.view_members',
            'waitlist.view_own_club',
            'clubs.print_qr',
            'reports.export_own_club',
        ]);
        $assigned->officers()->attach($officer->id, ['title' => 'President']);

        $this->actingAs($officer);

        Livewire::test(ClubRosterIndex::class)
            ->assertOk()
            ->assertSee($assigned->name)
            ->assertDontSee($other->name);
    }

    public function test_officer_can_view_members_and_waitlist_for_assigned_club(): void
    {
        [$club] = $this->makeTwoClubs();
        $officer = $this->makeUser('club_officer', [
            'clubs.view_members',
            'waitlist.view_own_club',
            'reports.export_own_club',
            'clubs.print_qr',
        ]);
        $club->officers()->attach($officer->id);

        $member = $this->makeStudent('mem001');
        Registration::query()->create([
            'user_id' => $member->id,
            'club_id' => $club->id,
            'registration_round_id' => $club->registration_round_id,
            'status' => 'confirmed',
            'receipt_number' => 'RMEM1',
            'confirmed_at' => now(),
        ]);

        $waiter = $this->makeStudent('wait001');
        $waitReg = Registration::query()->create([
            'user_id' => $waiter->id,
            'club_id' => $club->id,
            'registration_round_id' => $club->registration_round_id,
            'status' => 'waitlisted',
        ]);
        WaitlistEntry::query()->create([
            'club_id' => $club->id,
            'user_id' => $waiter->id,
            'registration_id' => $waitReg->id,
            'position' => 1,
            'status' => 'active',
        ]);

        $this->actingAs($officer);

        Livewire::test(ClubMembers::class, ['club' => $club])
            ->assertOk()
            ->assertSee($member->name)
            ->assertSee('RMEM1')
            ->set('tab', 'waitlist')
            ->assertSee($waiter->name)
            ->assertSee('1');
    }

    public function test_officer_cannot_view_unassigned_club_members(): void
    {
        [$assigned, $other] = $this->makeTwoClubs();
        $officer = $this->makeUser('club_officer', ['clubs.view_members', 'waitlist.view_own_club']);
        $assigned->officers()->attach($officer->id);

        $this->actingAs($officer)
            ->get(route('staff.club-members', $other))
            ->assertForbidden();
    }

    public function test_staff_can_export_members_excel(): void
    {
        [$club] = $this->makeTwoClubs();
        $staff = $this->makeUser('staff', [
            'clubs.view_members',
            'waitlist.view_own_club',
            'reports.export',
            'clubs.manage',
        ]);

        $member = $this->makeStudent('xlsx001');
        Registration::query()->create([
            'user_id' => $member->id,
            'club_id' => $club->id,
            'registration_round_id' => $club->registration_round_id,
            'status' => 'confirmed',
            'receipt_number' => 'RXLS1',
            'confirmed_at' => now(),
        ]);

        $this->actingAs($staff);

        $this->travelTo(now()->startOfSecond());

        Livewire::test(ClubMembers::class, ['club' => $club])
            ->call('exportExcel')
            ->assertFileDownloaded(
                $club->slug.'-members-'.now()->format('Ymd-His').'.xlsx',
                contentType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            );
    }

    /**
     * @return array{0: Club, 1: Club}
     */
    private function makeTwoClubs(): array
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

        $make = function (string $slug) use ($round) {
            $club = Club::query()->create([
                'registration_round_id' => $round->id,
                'slug' => $slug,
                'name' => ucfirst(str_replace('-', ' ', $slug)),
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

            return $club->fresh(['quota', 'round']);
        };

        return [$make('photo-club'), $make('debate')];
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
            'name' => $roleName,
            'email' => $roleName.uniqid().'@example.ac.th',
            'student_code' => substr($roleName, 0, 6).uniqid(),
            'password' => Hash::make('password'),
            'auth_provider' => 'student_code',
            'is_active' => true,
        ]);

        $user->roles()->attach($role);

        return $user->fresh(['roles.permissions']);
    }

    private function makeStudent(string $code): User
    {
        $user = User::query()->create([
            'name' => 'Student '.$code,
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

        return $user;
    }
}
