<?php

namespace Tests\Feature;

use App\Contracts\StudentDirectory;
use App\Exceptions\DomainException;
use App\Http\Controllers\ClubInviteCodePrintController;
use App\Livewire\Clubs\ClubShow;
use App\Livewire\Registrations\MyRegistration;
use App\Livewire\Staff\ClubInviteCodes;
use App\Livewire\Staff\ClubInviteCodesIndex;
use App\Livewire\Staff\ClubMembers;
use App\Models\AcademicYear;
use App\Models\Club;
use App\Models\ClubInviteCode;
use App\Models\ClubQuota;
use App\Models\Permission;
use App\Models\RegistrationRound;
use App\Models\Role;
use App\Models\User;
use App\Services\Clubs\ClubInviteCodeService;
use App\Services\Clubs\ClubQrCodeService;
use App\Services\Students\FakeStudentDirectory;
use App\Services\Students\StudentRecord;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

class ClubInviteCodeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(StudentDirectory::class, new FakeStudentDirectory([
            new StudentRecord(
                studentCode: '65010001',
                eligible: true,
                facultyCode: 'ENG',
                majorCode: 'CPE',
                studyYear: 2,
            ),
            new StudentRecord(
                studentCode: '65010002',
                eligible: true,
                facultyCode: 'ENG',
                majorCode: 'CPE',
                studyYear: 2,
            ),
        ]));
    }

    public function test_guest_can_register_without_code_when_toggle_off(): void
    {
        $club = $this->makeOpenClub();

        Livewire::test(ClubShow::class, ['club' => $club])
            ->call('openConfirm', 'register')
            ->set('student_code', '65010001')
            ->set('name', 'สมชาย ใจดี')
            ->call('confirm')
            ->assertHasNoErrors()
            ->assertRedirect(route('my-registration'));
    }

    public function test_guest_register_requires_invite_code_when_enabled(): void
    {
        $club = $this->makeOpenClub(requireInvite: true);

        Livewire::test(ClubShow::class, ['club' => $club])
            ->call('openConfirm', 'register')
            ->set('student_code', '65010001')
            ->set('name', 'สมชาย ใจดี')
            ->call('confirm')
            ->assertHasErrors(['invite_code']);
    }

    public function test_guest_register_rejects_invalid_and_used_codes(): void
    {
        $club = $this->makeOpenClub(requireInvite: true);
        $other = $this->makeOpenClub(requireInvite: true, slug: 'music', name: 'Music');

        ClubInviteCode::query()->create([
            'club_id' => $other->id,
            'code' => '111111',
            'status' => ClubInviteCode::STATUS_UNUSED,
        ]);

        ClubInviteCode::query()->create([
            'club_id' => $club->id,
            'code' => '222222',
            'status' => ClubInviteCode::STATUS_USED,
            'used_at' => now(),
        ]);

        $unused = ClubInviteCode::query()->create([
            'club_id' => $club->id,
            'code' => '333333',
            'status' => ClubInviteCode::STATUS_UNUSED,
        ]);

        Livewire::test(ClubShow::class, ['club' => $club])
            ->call('openConfirm', 'register')
            ->set('student_code', '65010001')
            ->set('name', 'สมชาย ใจดี')
            ->set('invite_code', '111111')
            ->call('confirm')
            ->assertSet('flashCode', 'INVITE_CODE_INVALID');

        Livewire::test(ClubShow::class, ['club' => $club])
            ->call('openConfirm', 'register')
            ->set('student_code', '65010001')
            ->set('name', 'สมชาย ใจดี')
            ->set('invite_code', '222222')
            ->call('confirm')
            ->assertSet('flashCode', 'INVITE_CODE_USED');

        Livewire::test(ClubShow::class, ['club' => $club])
            ->call('openConfirm', 'register')
            ->set('student_code', '65010001')
            ->set('name', 'สมชาย ใจดี')
            ->set('invite_code', $unused->code)
            ->call('confirm')
            ->assertRedirect(route('my-registration'));

        $this->assertDatabaseHas('club_invite_codes', [
            'id' => $unused->id,
            'status' => ClubInviteCode::STATUS_USED,
        ]);

        Livewire::test(ClubShow::class, ['club' => $club])
            ->call('openConfirm', 'register')
            ->set('student_code', '65010002')
            ->set('name', 'สมหญิง ใจดี')
            ->set('invite_code', $unused->code)
            ->call('confirm')
            ->assertSet('flashCode', 'INVITE_CODE_USED');
    }

    public function test_cancel_does_not_restore_invite_code(): void
    {
        $club = $this->makeOpenClub(requireInvite: true);

        $invite = ClubInviteCode::query()->create([
            'club_id' => $club->id,
            'code' => '444444',
            'status' => ClubInviteCode::STATUS_UNUSED,
        ]);

        Livewire::test(ClubShow::class, ['club' => $club])
            ->call('openConfirm', 'register')
            ->set('student_code', '65010001')
            ->set('name', 'สมชาย ใจดี')
            ->set('invite_code', $invite->code)
            ->call('confirm')
            ->assertRedirect(route('my-registration'));

        $user = User::query()->where('student_code', '65010001')->firstOrFail();
        RateLimiter::clear('registration-mutate:'.$user->id);

        Livewire::test(MyRegistration::class)
            ->assertSet('lookedUp', true)
            ->call('openCancel')
            ->call('cancel')
            ->assertSet('flashCode', 'CANCELLED');

        $this->assertDatabaseHas('club_invite_codes', [
            'id' => $invite->id,
            'status' => ClubInviteCode::STATUS_USED,
        ]);
    }

    public function test_staff_can_open_invite_codes_index(): void
    {
        $club = $this->makeOpenClub(requireInvite: true);
        $staff = $this->makeUserWithPermissions('staff', ['clubs.manage_invite_codes', 'clubs.view_members']);

        ClubInviteCode::query()->create([
            'club_id' => $club->id,
            'code' => '101010',
            'status' => ClubInviteCode::STATUS_UNUSED,
        ]);

        $this->actingAs($staff)
            ->get(route('staff.invite-codes'))
            ->assertOk()
            ->assertSee('รหัสสมัครชมรม')
            ->assertSee($club->name)
            ->assertSee('บังคับรหัส')
            ->assertSee('ว่าง 1/1');
    }

    public function test_officer_index_shows_only_assigned_clubs(): void
    {
        $club = $this->makeOpenClub();
        $other = $this->makeOpenClub(slug: 'drama', name: 'Drama');
        $officer = $this->makeUserWithPermissions('club_officer', ['clubs.manage_invite_codes', 'clubs.view_members']);
        $club->officers()->attach($officer->id, ['title' => 'ประธาน']);

        Livewire::actingAs($officer)
            ->test(ClubInviteCodesIndex::class)
            ->assertSee($club->name)
            ->assertDontSee($other->name);
    }

    public function test_user_without_invite_codes_permission_cannot_open_index(): void
    {
        $user = $this->makeUserWithPermissions('staff', ['clubs.view_members']);

        $this->actingAs($user)
            ->get(route('staff.invite-codes'))
            ->assertForbidden();
    }

    public function test_club_members_page_does_not_link_to_invite_codes(): void
    {
        $club = $this->makeOpenClub();
        $staff = $this->makeUserWithPermissions('staff', ['clubs.manage_invite_codes', 'clubs.view_members']);

        Livewire::actingAs($staff)
            ->test(ClubMembers::class, ['club' => $club])
            ->assertDontSee(route('staff.club-invite-codes', $club), false);
    }

    public function test_staff_can_generate_batch_of_six_digit_codes(): void
    {
        $club = $this->makeOpenClub();
        $staff = $this->makeUserWithPermissions('staff', ['clubs.manage_invite_codes', 'clubs.view_members']);

        Livewire::actingAs($staff)
            ->test(ClubInviteCodes::class, ['club' => $club])
            ->set('generateCount', 5)
            ->call('generate')
            ->assertHasNoErrors();

        $codes = ClubInviteCode::query()->where('club_id', $club->id)->get();
        $this->assertCount(5, $codes);
        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^\d{6}$/', $code->code);
            $this->assertSame(ClubInviteCode::STATUS_UNUSED, $code->status);
        }
    }

    public function test_officer_cannot_manage_unassigned_club_codes(): void
    {
        $club = $this->makeOpenClub();
        $other = $this->makeOpenClub(slug: 'drama', name: 'Drama');
        $officer = $this->makeUserWithPermissions('club_officer', ['clubs.manage_invite_codes', 'clubs.view_members']);
        $club->officers()->attach($officer->id, ['title' => 'ประธาน']);

        $this->actingAs($officer)
            ->get(route('staff.club-invite-codes', $other))
            ->assertForbidden();

        Livewire::actingAs($officer)
            ->test(ClubInviteCodes::class, ['club' => $club])
            ->set('generateCount', 2)
            ->call('generate')
            ->assertHasNoErrors();

        $this->assertSame(2, ClubInviteCode::query()->where('club_id', $club->id)->count());
    }

    public function test_print_downloads_pdf_with_only_unused_codes(): void
    {
        $club = $this->makeOpenClub();
        $staff = $this->makeUserWithPermissions('staff', ['clubs.manage_invite_codes', 'clubs.view_members']);

        ClubInviteCode::query()->create([
            'club_id' => $club->id,
            'code' => '555555',
            'status' => ClubInviteCode::STATUS_UNUSED,
        ]);
        ClubInviteCode::query()->create([
            'club_id' => $club->id,
            'code' => '666666',
            'status' => ClubInviteCode::STATUS_USED,
            'used_at' => now(),
        ]);

        $response = $this->actingAs($staff)
            ->get(route('staff.club-invite-codes.print', $club));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $response->assertHeader(
            'content-disposition',
            'attachment; filename=invite-codes-'.$club->slug.'.pdf'
        );
        $this->assertStringStartsWith('%PDF', $response->getContent());

        $unused = ClubInviteCode::query()
            ->where('club_id', $club->id)
            ->where('status', ClubInviteCode::STATUS_UNUSED)
            ->orderBy('id')
            ->get();

        $deepLink = route('clubs.show', $club, absolute: true);
        $this->assertStringNotContainsString('invite=', $deepLink);

        $html = view('clubs.print-invite-codes', [
            'club' => $club,
            'pages' => $unused->chunk(ClubInviteCodePrintController::PER_PAGE),
            'deepLink' => $deepLink,
            'qrDataUri' => app(ClubQrCodeService::class)->dataUri($deepLink, 140),
            'fontPath' => resource_path('fonts/NotoSansThai-Regular.ttf'),
        ])->render();

        $this->assertStringContainsString('555555', $html);
        $this->assertStringNotContainsString('666666', $html);
    }

    public function test_print_redirects_when_no_unused_codes(): void
    {
        $club = $this->makeOpenClub();
        $staff = $this->makeUserWithPermissions('staff', ['clubs.manage_invite_codes', 'clubs.view_members']);

        $this->actingAs($staff)
            ->get(route('staff.club-invite-codes.print', $club))
            ->assertRedirect(route('staff.club-invite-codes', $club))
            ->assertSessionHas('invite_codes_flash');
    }

    public function test_codes_are_globally_unique_across_clubs(): void
    {
        $clubA = $this->makeOpenClub();
        $clubB = $this->makeOpenClub(slug: 'art', name: 'Art');
        $staff = $this->makeUserWithPermissions('staff', ['clubs.manage_invite_codes']);

        ClubInviteCode::query()->create([
            'club_id' => $clubA->id,
            'code' => '777777',
            'status' => ClubInviteCode::STATUS_UNUSED,
            'created_by_user_id' => $staff->id,
        ]);

        $this->expectException(UniqueConstraintViolationException::class);

        ClubInviteCode::query()->create([
            'club_id' => $clubB->id,
            'code' => '777777',
            'status' => ClubInviteCode::STATUS_UNUSED,
            'created_by_user_id' => $staff->id,
        ]);
    }

    public function test_service_batch_respects_max(): void
    {
        $club = $this->makeOpenClub();
        $staff = $this->makeUserWithPermissions('staff', ['clubs.manage_invite_codes']);

        $this->expectException(DomainException::class);

        app(ClubInviteCodeService::class)->generate($club, $staff, ClubInviteCodeService::MAX_BATCH + 1);
    }

    public function test_generate_retries_after_unique_collision_inside_transaction(): void
    {
        $club = $this->makeOpenClub();
        $staff = $this->makeUserWithPermissions('staff', ['clubs.manage_invite_codes']);

        ClubInviteCode::query()->create([
            'club_id' => $club->id,
            'code' => '111111',
            'status' => ClubInviteCode::STATUS_UNUSED,
            'created_by_user_id' => $staff->id,
        ]);

        $service = new class extends ClubInviteCodeService
        {
            /** @var list<string> */
            private array $codes = ['111111', '222222'];

            protected function randomCode(): string
            {
                return array_shift($this->codes) ?? '999999';
            }
        };

        $created = $service->generate($club, $staff, 1);

        $this->assertCount(1, $created);
        $this->assertSame('222222', $created[0]->code);
        $this->assertSame(2, ClubInviteCode::query()->where('club_id', $club->id)->count());
    }

    public function test_staff_can_filter_unused_codes_by_search(): void
    {
        $club = $this->makeOpenClub();
        $staff = $this->makeUserWithPermissions('staff', ['clubs.manage_invite_codes', 'clubs.view_members']);

        ClubInviteCode::query()->create([
            'club_id' => $club->id,
            'code' => '123456',
            'status' => ClubInviteCode::STATUS_UNUSED,
        ]);
        ClubInviteCode::query()->create([
            'club_id' => $club->id,
            'code' => '987654',
            'status' => ClubInviteCode::STATUS_UNUSED,
        ]);

        Livewire::actingAs($staff)
            ->test(ClubInviteCodes::class, ['club' => $club])
            ->set('search', '123')
            ->assertSee('123456')
            ->assertDontSee('987654')
            ->assertSee('รหัสว่าง (2)');
    }

    public function test_staff_can_filter_used_codes_by_student_code(): void
    {
        $club = $this->makeOpenClub();
        $staff = $this->makeUserWithPermissions('staff', ['clubs.manage_invite_codes', 'clubs.view_members']);
        $student = User::query()->create([
            'name' => 'Student',
            'email' => 'student-'.uniqid().'@example.ac.th',
            'student_code' => '65010001',
            'password' => Hash::make('password'),
            'auth_provider' => 'student_code',
            'is_active' => true,
        ]);

        ClubInviteCode::query()->create([
            'club_id' => $club->id,
            'code' => '111222',
            'status' => ClubInviteCode::STATUS_USED,
            'used_by_user_id' => $student->id,
            'used_at' => now(),
        ]);
        ClubInviteCode::query()->create([
            'club_id' => $club->id,
            'code' => '333444',
            'status' => ClubInviteCode::STATUS_USED,
            'used_at' => now(),
        ]);

        Livewire::actingAs($staff)
            ->test(ClubInviteCodes::class, ['club' => $club])
            ->set('tab', 'used')
            ->set('search', '65010001')
            ->assertSee('111222')
            ->assertSee('65010001')
            ->assertDontSee('333444');
    }

    public function test_staff_can_lookup_invite_code_across_clubs(): void
    {
        $other = $this->makeOpenClub(slug: 'drama', name: 'Drama');
        $staff = $this->makeUserWithPermissions('staff', ['clubs.manage_invite_codes', 'clubs.view_members']);

        ClubInviteCode::query()->create([
            'club_id' => $other->id,
            'code' => '888999',
            'status' => ClubInviteCode::STATUS_UNUSED,
        ]);

        Livewire::actingAs($staff)
            ->test(ClubInviteCodesIndex::class)
            ->set('lookup', '888999')
            ->assertSee('888999')
            ->assertSee('Drama')
            ->assertSee('ว่าง');
    }

    public function test_officer_lookup_hides_codes_from_unassigned_clubs(): void
    {
        $club = $this->makeOpenClub();
        $other = $this->makeOpenClub(slug: 'drama', name: 'Drama');
        $officer = $this->makeUserWithPermissions('club_officer', ['clubs.manage_invite_codes', 'clubs.view_members']);
        $club->officers()->attach($officer->id, ['title' => 'ประธาน']);

        ClubInviteCode::query()->create([
            'club_id' => $other->id,
            'code' => '121212',
            'status' => ClubInviteCode::STATUS_UNUSED,
        ]);

        Livewire::actingAs($officer)
            ->test(ClubInviteCodesIndex::class)
            ->set('lookup', '121212')
            ->assertSee('ไม่พบรหัส 121212')
            ->assertDontSee('Drama');
    }

    public function test_lookup_shows_not_found_for_unknown_code(): void
    {
        $staff = $this->makeUserWithPermissions('staff', ['clubs.manage_invite_codes', 'clubs.view_members']);

        Livewire::actingAs($staff)
            ->test(ClubInviteCodesIndex::class)
            ->set('lookup', '000000')
            ->assertSee('ไม่พบรหัส 000000');
    }

    private function makeOpenClub(
        int $capacity = 30,
        int $registered = 0,
        bool $requireInvite = false,
        string $slug = 'robotics',
        string $name = 'Robotics',
    ): Club {
        $year = AcademicYear::query()->firstOrCreate(
            ['code' => '2568'],
            ['name' => 'AY 2568', 'is_active' => true],
        );

        $round = RegistrationRound::query()->firstOrCreate(
            [
                'academic_year_id' => $year->id,
                'name' => 'Round 1',
            ],
            [
                'status' => 'open',
                'opens_at' => now()->subHour(),
                'closes_at' => now()->addDay(),
                'virtual_queue_enabled' => false,
            ],
        );

        $club = Club::query()->create([
            'registration_round_id' => $round->id,
            'name' => $name,
            'slug' => $slug,
            'is_open' => true,
            'allow_waitlist' => true,
            'allow_cancel' => true,
            'require_invite_code' => $requireInvite,
        ]);

        ClubQuota::query()->create([
            'club_id' => $club->id,
            'capacity' => $capacity,
            'registered_count' => $registered,
            'version' => 1,
        ]);

        return $club->fresh(['quota', 'round']);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function makeUserWithPermissions(string $roleName, array $permissions): User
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
            'email' => $roleName.'-'.uniqid().'@example.ac.th',
            'student_code' => 'stf'.uniqid(),
            'password' => Hash::make('password'),
            'auth_provider' => 'student_code',
            'is_active' => true,
        ]);

        $user->roles()->attach($role);

        return $user->fresh(['roles.permissions']);
    }
}
