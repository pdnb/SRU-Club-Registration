<?php

namespace Tests\Feature;

use App\Exceptions\DomainException;
use App\Livewire\Staff\ClubMembers;
use App\Models\AcademicYear;
use App\Models\Club;
use App\Models\ClubQuota;
use App\Models\NotificationOutbox;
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
use Livewire\Livewire;
use Tests\TestCase;

class StaffCancelRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_cancel_when_allow_cancel_is_false(): void
    {
        [$club, $round] = $this->makeClub(allowCancel: false);
        $round->update(['allow_cancel' => false, 'status' => 'closed']);

        $student = $this->makeEligibleStudent('scancel1');
        $registration = $this->makeConfirmedRegistration($student, $club);
        ClubQuota::query()->where('club_id', $club->id)->update(['registered_count' => 1]);

        $staff = $this->makeUser('staff', [
            'clubs.view_members',
            'registrations.cancel',
            'waitlist.view_own_club',
        ]);

        $this->actingAs($staff);

        Livewire::test(ClubMembers::class, ['club' => $club])
            ->call('cancelRegistration', $registration->id)
            ->assertHasNoErrors()
            ->assertSee('ยกเลิกการสมัครของ');

        $this->assertDatabaseHas('registrations', [
            'id' => $registration->id,
            'status' => 'cancelled',
            'cancel_reason' => 'staff_override',
        ]);
        $this->assertSame(0, ClubQuota::query()->where('club_id', $club->id)->value('registered_count'));
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $staff->id,
            'action' => 'registration.cancelled_by_staff',
            'auditable_id' => $registration->id,
        ]);
        $this->assertSame(
            0,
            NotificationOutbox::query()
                ->where('user_id', $student->id)
                ->where('template', 'registration_cancelled')
                ->count()
        );
    }

    public function test_staff_cancel_confirmed_promotes_waitlist(): void
    {
        [$club] = $this->makeClub(capacity: 1, allowCancel: false);
        $holder = $this->makeEligibleStudent('holder');
        $waiter = $this->makeEligibleStudent('waiter');

        $service = app(RegistrationService::class);
        $club->update(['allow_cancel' => true]);
        $club->round->update(['allow_cancel' => true]);

        $service->register($holder, $club->fresh(['quota', 'round']), (string) Str::uuid());
        $service->joinWaitlist($waiter, $club->fresh(['quota', 'round']), (string) Str::uuid());

        $holderRegistration = Registration::query()
            ->where('user_id', $holder->id)
            ->where('status', 'confirmed')
            ->firstOrFail();

        $club->update(['allow_cancel' => false]);
        $club->round->update(['allow_cancel' => false]);

        $staff = $this->makeUser('staff', [
            'clubs.view_members',
            'registrations.cancel',
            'waitlist.view_own_club',
        ]);

        $this->actingAs($staff);

        Livewire::test(ClubMembers::class, ['club' => $club->fresh(['quota', 'round'])])
            ->call('cancelRegistration', $holderRegistration->id)
            ->assertHasNoErrors();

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

    public function test_staff_cancel_waitlisted_withdraws_without_quota_change(): void
    {
        [$club] = $this->makeClub(capacity: 1);
        $holder = $this->makeEligibleStudent('h2');
        $waiter = $this->makeEligibleStudent('w2');

        $service = app(RegistrationService::class);
        $service->register($holder, $club->fresh(['quota', 'round']), (string) Str::uuid());
        $service->joinWaitlist($waiter, $club->fresh(['quota', 'round']), (string) Str::uuid());

        $waitlisted = Registration::query()
            ->where('user_id', $waiter->id)
            ->where('status', 'waitlisted')
            ->firstOrFail();

        $staff = $this->makeUser('staff', [
            'clubs.view_members',
            'registrations.cancel',
            'waitlist.view_own_club',
        ]);

        $this->actingAs($staff);

        Livewire::test(ClubMembers::class, ['club' => $club->fresh(['quota', 'round'])])
            ->set('tab', 'waitlist')
            ->call('cancelRegistration', $waitlisted->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('registrations', [
            'id' => $waitlisted->id,
            'status' => 'cancelled',
            'cancel_reason' => 'staff_override',
        ]);
        $this->assertDatabaseHas('waitlist_entries', [
            'user_id' => $waiter->id,
            'status' => 'withdrawn',
        ]);
        $this->assertSame(1, ClubQuota::query()->where('club_id', $club->id)->value('registered_count'));
        $this->assertSame(
            0,
            NotificationOutbox::query()
                ->where('user_id', $waiter->id)
                ->where('template', 'registration_cancelled')
                ->count()
        );
    }

    public function test_officer_without_permission_cannot_cancel(): void
    {
        [$club] = $this->makeClub();
        $student = $this->makeEligibleStudent('scancel2');
        $registration = $this->makeConfirmedRegistration($student, $club);
        ClubQuota::query()->where('club_id', $club->id)->update(['registered_count' => 1]);

        $officer = $this->makeUser('club_officer', ['clubs.view_members', 'waitlist.view_own_club']);
        $club->officers()->attach($officer->id, ['title' => 'ประธาน']);

        $this->actingAs($officer);

        Livewire::test(ClubMembers::class, ['club' => $club])
            ->call('cancelRegistration', $registration->id)
            ->assertForbidden();

        $this->assertDatabaseHas('registrations', [
            'id' => $registration->id,
            'status' => 'confirmed',
        ]);
    }

    public function test_student_self_cancel_still_notifies_and_respects_policy(): void
    {
        [$club] = $this->makeClub(allowCancel: false);
        $student = $this->makeEligibleStudent('selfc');
        $this->makeConfirmedRegistration($student, $club);
        ClubQuota::query()->where('club_id', $club->id)->update(['registered_count' => 1]);

        $service = app(RegistrationService::class);

        try {
            $service->cancel($student, (string) Str::uuid());
            $this->fail('Expected CANCEL_NOT_ALLOWED');
        } catch (DomainException $e) {
            $this->assertSame('CANCEL_NOT_ALLOWED', $e->errorCode);
        }

        $club->update(['allow_cancel' => true]);
        $club->round->update(['allow_cancel' => true, 'status' => 'open']);
        RateLimiter::clear('registration-mutate:'.$student->id);

        $service->cancel($student, (string) Str::uuid());

        $this->assertDatabaseHas('registrations', [
            'user_id' => $student->id,
            'status' => 'cancelled',
        ]);
        $this->assertDatabaseHas('notification_outbox', [
            'user_id' => $student->id,
            'template' => 'registration_cancelled',
            'status' => 'pending',
        ]);
    }

    /**
     * @return array{0: Club, 1: RegistrationRound}
     */
    private function makeClub(int $capacity = 10, bool $allowCancel = true): array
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
            'allow_cancel' => $allowCancel,
            'virtual_queue_enabled' => false,
        ]);

        $club = Club::query()->create([
            'registration_round_id' => $round->id,
            'slug' => 'cancel-club-'.uniqid(),
            'name' => 'Cancel Club',
            'is_open' => true,
            'allow_cancel' => $allowCancel,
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

        return [$club->fresh(['quota', 'round']), $round];
    }

    private function makeConfirmedRegistration(User $user, Club $club): Registration
    {
        return Registration::query()->create([
            'user_id' => $user->id,
            'club_id' => $club->id,
            'registration_round_id' => $club->registration_round_id,
            'status' => 'confirmed',
            'receipt_number' => strtoupper(Str::ulid()->toBase32()),
            'confirmed_at' => now(),
        ]);
    }

    private function makeEligibleStudent(string $code): User
    {
        $role = Role::query()->firstOrCreate(['name' => 'student'], ['label' => 'Student']);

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

        $user->roles()->attach($role);

        RateLimiter::clear('registration-mutate:'.$user->id);

        return $user->fresh(['studentProfile', 'roles']);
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
