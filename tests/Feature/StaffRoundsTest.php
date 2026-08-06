<?php

namespace Tests\Feature;

use App\Livewire\Staff\Rounds;
use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Club;
use App\Models\ClubMedia;
use App\Models\ClubQuota;
use App\Models\Permission;
use App\Models\RegistrationRound;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

class StaffRoundsTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_create_registration_round(): void
    {
        $year = AcademicYear::query()->create([
            'code' => '2569',
            'name' => 'AY 2569',
            'is_active' => true,
        ]);
        $staff = $this->makeUserWithPermissions('staff', [
            'rounds.manage',
            'quotas.manage',
            'clubs.manage',
            'metrics.view',
        ]);

        $this->actingAs($staff);

        Livewire::test(Rounds::class)
            ->set('newRoundAcademicYearId', $year->id)
            ->set('newRoundName', 'Second Round 2569')
            ->set('newRoundStatus', 'scheduled')
            ->set('newRoundOpensAt', now()->addDays(2)->format('Y-m-d\TH:i'))
            ->set('newRoundClosesAt', now()->addDays(10)->format('Y-m-d\TH:i'))
            ->call('createRound')
            ->assertHasNoErrors()
            ->assertSet('flashMessage', 'Second Round 2569 สร้างแล้ว');

        $this->assertDatabaseHas('registration_rounds', [
            'academic_year_id' => $year->id,
            'name' => 'Second Round 2569',
            'status' => 'scheduled',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $staff->id,
            'action' => 'round.created',
        ]);
    }

    public function test_student_cannot_access_staff_console(): void
    {
        $student = $this->makeUserWithPermissions('student', ['clubs.view']);

        $this->actingAs($student)
            ->get(route('staff.dashboard'))
            ->assertForbidden();
    }

    public function test_staff_dashboard_uses_console_layout(): void
    {
        $this->makeRoundWithClub();
        $staff = $this->makeUserWithPermissions('staff', [
            'rounds.manage',
            'quotas.manage',
            'clubs.manage',
            'metrics.view',
        ]);

        $this->actingAs($staff)
            ->get(route('staff.rounds'))
            ->assertOk()
            ->assertSee('รอบและชมรม')
            ->assertSee('Dashboard')
            ->assertSee('ดู')
            ->assertSee('เปิด/ปิดเมนู')
            ->assertSee('aria-label="คอนโซล"', false)
            ->assertDontSee('การสมัครของฉัน');

        $this->actingAs($staff)
            ->get(route('staff.dashboard'))
            ->assertOk()
            ->assertSee('Dashboard')
            ->assertSee('ที่นั่งที่ยืนยันแล้ว');
    }

    public function test_guest_layout_shows_status_and_staff_login_links(): void
    {
        $this->get(route('clubs.index'))
            ->assertOk()
            ->assertSee('ชมรมของฉัน')
            ->assertDontSee('ห้องรอคิว')
            ->assertDontSee('เปิด/ปิดเมนู')
            ->assertDontSee('aria-label="คอนโซล"', false);
    }

    public function test_staff_sees_staff_entry_link_on_student_layout(): void
    {
        $staff = $this->makeUserWithPermissions('staff', [
            'rounds.manage',
            'metrics.view',
        ]);

        $this->actingAs($staff)
            ->get(route('clubs.index'))
            ->assertOk()
            ->assertSee('เจ้าหน้าที่')
            ->assertDontSee('ห้องรอคิว')
            ->assertSee(route('staff.dashboard'), false)
            ->assertDontSee('เปิด/ปิดเมนู')
            ->assertDontSee('aria-label="คอนโซล"', false);
    }

    public function test_staff_can_update_round_status_and_virtual_queue(): void
    {
        [$round] = $this->makeRoundWithClub();
        $staff = $this->makeUserWithPermissions('staff', [
            'rounds.manage',
            'quotas.manage',
            'clubs.manage',
            'metrics.view',
            'clubs.print_qr',
        ]);

        $this->actingAs($staff);

        Livewire::test(Rounds::class)
            ->assertOk()
            ->set('status', 'waiting_room')
            ->set('virtualQueueEnabled', true)
            ->set('virtualQueueAdmitRate', 15)
            ->call('saveRound')
            ->assertSet('flashMessage', 'บันทึกรอบแล้ว');

        $this->assertDatabaseHas('registration_rounds', [
            'id' => $round->id,
            'status' => 'waiting_room',
            'virtual_queue_enabled' => 1,
            'virtual_queue_admit_rate' => 15,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $staff->id,
            'action' => 'round.updated',
            'auditable_id' => $round->id,
        ]);
    }

    public function test_staff_can_update_club_capacity_and_open_flag(): void
    {
        [$round, $club] = $this->makeRoundWithClub(capacity: 10);
        $staff = $this->makeUserWithPermissions('staff', [
            'rounds.manage',
            'quotas.manage',
            'clubs.manage',
            'metrics.view',
        ]);

        $this->actingAs($staff);

        Livewire::test(Rounds::class)
            ->set("clubEdits.{$club->id}.capacity", 25)
            ->set("clubEdits.{$club->id}.is_open", false)
            ->call('saveClub', $club->id)
            ->assertSet('flashMessage', $club->name.' อัปเดตแล้ว');

        $this->assertDatabaseHas('club_quotas', [
            'club_id' => $club->id,
            'capacity' => 25,
        ]);
        $this->assertDatabaseHas('clubs', [
            'id' => $club->id,
            'is_open' => 0,
        ]);
        $this->assertSame(1, AuditLog::query()->where('action', 'club.updated')->count());
    }

    public function test_staff_can_create_and_soft_delete_club(): void
    {
        [$round] = $this->makeRoundWithClub();
        $staff = $this->makeUserWithPermissions('staff', [
            'rounds.manage',
            'quotas.manage',
            'clubs.manage',
            'metrics.view',
        ]);

        $this->actingAs($staff);

        Livewire::test(Rounds::class)
            ->set('newName', 'Chess Club')
            ->set('newSlug', 'chess-club')
            ->set('newCapacity', 16)
            ->call('createClub')
            ->assertSet('flashMessage', 'Chess Club สร้างแล้ว')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('clubs', [
            'registration_round_id' => $round->id,
            'slug' => 'chess-club',
            'name' => 'Chess Club',
        ]);

        $created = Club::query()->where('slug', 'chess-club')->firstOrFail();
        $this->assertDatabaseHas('club_quotas', [
            'club_id' => $created->id,
            'capacity' => 16,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'club.created',
            'auditable_id' => $created->id,
        ]);

        Livewire::test(Rounds::class)
            ->call('deleteClub', $created->id)
            ->assertSet('flashMessage', 'Chess Club ลบออกจากรอบแล้ว');

        $this->assertSoftDeleted('clubs', ['id' => $created->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'club.soft_deleted',
            'auditable_id' => $created->id,
        ]);
    }

    public function test_staff_can_edit_club_profile_fields(): void
    {
        [$round, $club] = $this->makeRoundWithClub();
        $staff = $this->makeUserWithPermissions('staff', [
            'clubs.manage',
            'quotas.manage',
            'rounds.manage',
        ]);

        $this->actingAs($staff);

        Livewire::test(Rounds::class)
            ->set("clubEdits.{$club->id}.name", 'Photo Lab')
            ->set("clubEdits.{$club->id}.allow_waitlist", false)
            ->call('saveClub', $club->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('clubs', [
            'id' => $club->id,
            'name' => 'Photo Lab',
            'allow_waitlist' => 0,
        ]);
    }

    public function test_staff_can_upload_club_cover_from_rounds_page(): void
    {
        Storage::fake('public');

        [$round, $club] = $this->makeRoundWithClub();
        $staff = $this->makeUserWithPermissions('staff', [
            'clubs.manage',
            'quotas.manage',
            'rounds.manage',
        ]);

        $this->actingAs($staff);

        Livewire::test(Rounds::class)
            ->set('roundId', $round->id)
            ->set("clubMediaUploads.{$club->id}", $this->fakePngUpload())
            ->call('uploadClubCover', $club->id)
            ->assertHasNoErrors()
            ->assertSet('flashMessage', 'อัปเดตรูปปก '.$club->name.' แล้ว');

        $media = ClubMedia::query()->where('club_id', $club->id)->first();

        $this->assertNotNull($media);
        $this->assertSame('image', $media->type);
        $this->assertSame($club->name, $media->title);
        $this->assertStringContainsString('/storage/club-media/', $media->url);
        Storage::disk('public')->assertExists(str_replace('/storage/', '', parse_url($media->url, PHP_URL_PATH) ?? ''));
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $staff->id,
            'action' => 'club.media_updated',
            'auditable_id' => $club->id,
        ]);
    }

    public function test_club_cover_upload_rejects_non_image_files(): void
    {
        Storage::fake('public');

        [$round, $club] = $this->makeRoundWithClub();
        $staff = $this->makeUserWithPermissions('staff', [
            'clubs.manage',
            'quotas.manage',
            'rounds.manage',
        ]);

        $this->actingAs($staff);

        Livewire::test(Rounds::class)
            ->set('roundId', $round->id)
            ->set("clubMediaUploads.{$club->id}", UploadedFile::fake()->create('cover.pdf', 100, 'application/pdf'))
            ->call('uploadClubCover', $club->id)
            ->assertHasErrors(["clubMediaUploads.{$club->id}" => 'image']);

        $this->assertDatabaseMissing('club_media', [
            'club_id' => $club->id,
        ]);
    }

    public function test_capacity_cannot_go_below_registered_count(): void
    {
        [$round, $club] = $this->makeRoundWithClub(capacity: 10, registered: 4);
        $staff = $this->makeUserWithPermissions('staff', ['quotas.manage', 'rounds.manage']);

        $this->actingAs($staff);

        Livewire::test(Rounds::class)
            ->set("clubEdits.{$club->id}.capacity", 2)
            ->call('saveClub', $club->id)
            ->assertHasErrors(["clubEdits.{$club->id}.capacity"]);

        $this->assertDatabaseHas('club_quotas', [
            'club_id' => $club->id,
            'capacity' => 10,
        ]);
    }

    /**
     * @return array{0: RegistrationRound, 1: Club}
     */
    private function makeRoundWithClub(int $capacity = 10, int $registered = 0): array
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
            'waiting_room_opens_at' => now()->subHour(),
            'opens_at' => now()->subMinutes(30),
            'closes_at' => now()->addDays(3),
            'allow_cancel' => true,
            'virtual_queue_enabled' => false,
        ]);

        $club = Club::query()->create([
            'registration_round_id' => $round->id,
            'slug' => 'photo-club',
            'name' => 'Photography Club',
            'is_open' => true,
            'allow_cancel' => true,
            'allow_waitlist' => true,
            'sort_order' => 1,
        ]);

        ClubQuota::query()->create([
            'club_id' => $club->id,
            'capacity' => $capacity,
            'registered_count' => $registered,
            'version' => 0,
            'updated_at' => now(),
        ]);

        return [$round, $club->fresh('quota')];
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
            'email' => $roleName.'-staff@example.ac.th',
            'student_code' => 'stf'.uniqid(),
            'password' => Hash::make('password'),
            'auth_provider' => 'student_code',
            'is_active' => true,
        ]);

        $user->roles()->attach($role);

        return $user->fresh(['roles.permissions']);
    }

    private function fakePngUpload(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            'cover.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a7x8AAAAASUVORK5CYII=')
        );
    }
}
