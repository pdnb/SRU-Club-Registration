<?php

namespace Tests\Feature;

use App\Contracts\StudentDirectory;
use App\Livewire\Clubs\ClubShow;
use App\Models\AcademicYear;
use App\Models\Club;
use App\Models\ClubQuota;
use App\Models\RegistrationRound;
use App\Models\User;
use App\Services\Students\FakeStudentDirectory;
use App\Services\Students\StudentRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class GuestRegistrationTest extends TestCase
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
        ]));
    }

    public function test_guest_can_register_without_login(): void
    {
        $club = $this->makeOpenClub();

        $this->assertGuest();

        Livewire::test(ClubShow::class, ['club' => $club])
            ->call('openConfirm', 'register')
            ->set('student_code', '65010001')
            ->set('name', 'สมชาย ใจดี')
            ->set('phone', '081-234-5678')
            ->call('confirm')
            ->assertHasNoErrors()
            ->assertRedirect(route('my-registration'));

        $user = User::query()->where('student_code', '65010001')->first();
        $this->assertNotNull($user);
        $this->assertSame('สมชาย ใจดี', $user->name);
        $this->assertSame('0812345678', $user->phone);
        $this->assertGuest();

        $this->assertDatabaseHas('registrations', [
            'user_id' => $user->id,
            'club_id' => $club->id,
            'status' => 'confirmed',
        ]);
    }

    public function test_guest_can_join_waitlist_when_full(): void
    {
        $club = $this->makeOpenClub(capacity: 1, registered: 1);

        Livewire::test(ClubShow::class, ['club' => $club])
            ->call('openConfirm', 'waitlist')
            ->set('student_code', '65010001')
            ->set('name', 'สมชาย ใจดี')
            ->set('phone', '0812345678')
            ->call('confirm')
            ->assertRedirect(route('my-registration'));

        $user = User::query()->where('student_code', '65010001')->firstOrFail();

        $this->assertDatabaseHas('registrations', [
            'user_id' => $user->id,
            'club_id' => $club->id,
            'status' => 'waitlisted',
        ]);
    }

    public function test_guest_register_rejects_unknown_student_code(): void
    {
        $club = $this->makeOpenClub();

        Livewire::test(ClubShow::class, ['club' => $club])
            ->call('openConfirm', 'register')
            ->set('student_code', '99999999')
            ->set('name', 'Unknown')
            ->set('phone', '0812345678')
            ->call('confirm')
            ->assertSet('flashCode', 'STUDENT_NOT_FOUND')
            ->assertNoRedirect();
    }

    public function test_guest_cta_is_register_not_login(): void
    {
        $club = $this->makeOpenClub();

        Livewire::test(ClubShow::class, ['club' => $club])
            ->assertSee('สมัคร')
            ->assertDontSee('เข้าสู่ระบบเพื่อสมัคร');
    }

    private function makeOpenClub(int $capacity = 30, int $registered = 0): Club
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
            'name' => 'Robotics',
            'slug' => 'robotics',
            'is_open' => true,
            'allow_waitlist' => true,
            'allow_cancel' => true,
        ]);

        ClubQuota::query()->create([
            'club_id' => $club->id,
            'capacity' => $capacity,
            'registered_count' => $registered,
            'version' => 1,
        ]);

        return $club->fresh(['quota', 'round']);
    }
}
