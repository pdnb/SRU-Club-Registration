<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Club;
use App\Models\ClubMedia;
use App\Models\ClubQuota;
use App\Models\Permission;
use App\Models\RegistrationRound;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ClubPrintQrTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_print_qr(): void
    {
        $club = $this->makeClub();

        $this->get(route('clubs.print-qr', $club))
            ->assertRedirect(route('login'));
    }

    public function test_student_cannot_print_qr(): void
    {
        $club = $this->makeClub();
        $student = $this->makeUserWithRole('student', ['clubs.view']);

        $this->actingAs($student)
            ->get(route('clubs.print-qr', $club))
            ->assertForbidden();
    }

    public function test_staff_can_print_any_club_qr(): void
    {
        $club = $this->makeClub();
        $staff = $this->makeUserWithRole('staff', ['clubs.print_qr', 'clubs.view']);

        $response = $this->actingAs($staff)
            ->get(route('clubs.print-qr', $club));

        $response->assertOk()
            ->assertSee($club->name)
            ->assertSee('พิมพ์แผ่น')
            ->assertSee(route('clubs.show', $club, absolute: true), false);
        $this->assertStringContainsString('<svg', $response->getContent());
    }

    public function test_officer_can_print_only_assigned_club(): void
    {
        $assigned = $this->makeClub(slug: 'assigned');
        $other = $this->makeClub(slug: 'other');
        $officer = $this->makeUserWithRole('club_officer', ['clubs.print_qr', 'clubs.view']);
        $assigned->officers()->attach($officer->id, ['title' => 'President']);

        $this->actingAs($officer)
            ->get(route('clubs.print-qr', $assigned))
            ->assertOk()
            ->assertSee($assigned->name);

        $this->actingAs($officer)
            ->get(route('clubs.print-qr', $other))
            ->assertForbidden();
    }

    private function makeClub(string $slug = 'photo-club'): Club
    {
        $year = AcademicYear::query()->firstOrCreate(
            ['code' => '2568'],
            ['name' => 'AY 2568', 'is_active' => true]
        );

        $round = RegistrationRound::query()->firstOrCreate(
            ['academic_year_id' => $year->id, 'name' => 'Round 1'],
            [
                'status' => 'open',
                'opens_at' => now()->subHour(),
                'closes_at' => now()->addDay(),
                'allow_cancel' => true,
                'virtual_queue_enabled' => false,
            ]
        );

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

        ClubMedia::query()->create([
            'club_id' => $club->id,
            'type' => 'image',
            'url' => 'https://placehold.co/72x72',
            'title' => 'Logo',
            'sort_order' => 0,
        ]);

        return $club->fresh(['media', 'round']);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function makeUserWithRole(string $roleName, array $permissions): User
    {
        $role = Role::query()->firstOrCreate(
            ['name' => $roleName],
            ['label' => ucfirst(str_replace('_', ' ', $roleName))]
        );

        foreach ($permissions as $name) {
            $permission = Permission::query()->firstOrCreate(['name' => $name], ['label' => $name]);
            $role->permissions()->syncWithoutDetaching([$permission->id]);
        }

        $user = User::query()->create([
            'name' => $roleName,
            'email' => $roleName.'@example.ac.th',
            'student_code' => substr($roleName, 0, 12).uniqid(),
            'password' => Hash::make('password'),
            'auth_provider' => 'student_code',
            'is_active' => true,
        ]);

        $user->roles()->attach($role);

        return $user->fresh(['roles.permissions']);
    }
}
