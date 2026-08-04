<?php

namespace Tests\Feature;

use App\Contracts\StudentDirectory;
use App\Livewire\Clubs\ClubShow;
use App\Livewire\Registrations\MyRegistration;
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

class GuestMyRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(StudentDirectory::class, new FakeStudentDirectory([
            new StudentRecord(studentCode: '65010001', eligible: true),
        ]));
    }

    public function test_guest_can_view_my_registration_without_login(): void
    {
        $this->get(route('my-registration'))
            ->assertOk()
            ->assertSee('รหัสนักศึกษา')
            ->assertSee('เบอร์โทรศัพท์');
    }

    public function test_guest_lookup_shows_registration_and_can_cancel(): void
    {
        $club = $this->makeOpenClub();

        Livewire::test(ClubShow::class, ['club' => $club])
            ->call('openConfirm', 'register')
            ->set('student_code', '65010001')
            ->set('name', 'สมชาย')
            ->set('phone', '0812345678')
            ->call('confirm')
            ->assertRedirect(route('my-registration'));

        $user = User::query()->where('student_code', '65010001')->firstOrFail();

        \Illuminate\Support\Facades\RateLimiter::clear('registration-mutate:'.$user->id);

        Livewire::test(MyRegistration::class)
            ->assertSet('lookedUp', true)
            ->assertSee($club->name)
            ->call('openCancel')
            ->assertSee('ยกเลิกการสมัคร?')
            ->call('cancel')
            ->assertSet('flashCode', 'CANCELLED');

        $this->assertDatabaseHas('registrations', [
            'user_id' => $user->id,
            'status' => 'cancelled',
        ]);
    }

    public function test_lookup_with_wrong_phone_shows_not_found(): void
    {
        $club = $this->makeOpenClub();

        Livewire::test(ClubShow::class, ['club' => $club])
            ->call('openConfirm', 'register')
            ->set('student_code', '65010001')
            ->set('name', 'สมชาย')
            ->set('phone', '0812345678')
            ->call('confirm');

        session()->forget('guest_identity');

        Livewire::test(MyRegistration::class)
            ->set('student_code', '65010001')
            ->set('phone', '0899999999')
            ->call('lookup')
            ->assertSet('flashCode', 'NOT_FOUND')
            ->assertSee('คุณยังไม่ได้สมัครในรอบนี้');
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
            'name' => 'Robotics',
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
