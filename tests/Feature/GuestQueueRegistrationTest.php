<?php

namespace Tests\Feature;

use App\Contracts\StudentDirectory;
use App\Jobs\AdmitVirtualQueueTicketsJob;
use App\Jobs\ProcessRegistrationIntentsJob;
use App\Livewire\Clubs\ClubShow;
use App\Livewire\Registrations\MyRegistration;
use App\Models\AcademicYear;
use App\Models\Club;
use App\Models\ClubQuota;
use App\Models\Registration;
use App\Models\RegistrationIntent;
use App\Models\RegistrationRound;
use App\Models\User;
use App\Models\VirtualQueueTicket;
use App\Services\Registration\VirtualQueueService;
use App\Services\Students\FakeStudentDirectory;
use App\Services\Students\StudentRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class GuestQueueRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(StudentDirectory::class, new FakeStudentDirectory([
            new StudentRecord(studentCode: '65010001', eligible: true),
        ]));
    }

    public function test_guest_register_with_queue_creates_pending_intent(): void
    {
        $club = $this->makeQueuedClub();

        Livewire::test(ClubShow::class, ['club' => $club])
            ->call('openConfirm', 'register')
            ->set('student_code', '65010001')
            ->set('name', 'สมชาย')
            ->set('phone', '0812345678')
            ->call('confirm')
            ->assertRedirect(route('my-registration'));

        $user = User::query()->where('student_code', '65010001')->firstOrFail();

        $this->assertDatabaseHas('registration_intents', [
            'user_id' => $user->id,
            'club_id' => $club->id,
            'status' => RegistrationIntent::STATUS_PENDING,
        ]);
        $this->assertDatabaseHas('virtual_queue_tickets', [
            'user_id' => $user->id,
            'status' => 'waiting',
        ]);
        $this->assertDatabaseCount('registrations', 0);

        Livewire::test(MyRegistration::class)
            ->assertSee('อยู่ในคิว')
            ->assertSee($club->name);
    }

    public function test_admit_job_auto_registers_pending_intent(): void
    {
        $club = $this->makeQueuedClub();

        Livewire::test(ClubShow::class, ['club' => $club])
            ->call('openConfirm', 'register')
            ->set('student_code', '65010001')
            ->set('name', 'สมชาย')
            ->set('phone', '0812345678')
            ->call('confirm');

        $user = User::query()->where('student_code', '65010001')->firstOrFail();
        $round = $club->round;

        (new AdmitVirtualQueueTicketsJob)->handle(app(VirtualQueueService::class));
        (new ProcessRegistrationIntentsJob($round->id))->handle(
            app(\App\Services\Registration\RegistrationService::class),
            app(VirtualQueueService::class),
        );

        $this->assertDatabaseHas('registrations', [
            'user_id' => $user->id,
            'club_id' => $club->id,
            'status' => 'confirmed',
        ]);
        $this->assertDatabaseHas('registration_intents', [
            'user_id' => $user->id,
            'status' => RegistrationIntent::STATUS_FULFILLED,
        ]);
    }

    public function test_admit_job_dispatches_process_intents(): void
    {
        Queue::fake();

        $club = $this->makeQueuedClub();

        Livewire::test(ClubShow::class, ['club' => $club])
            ->call('openConfirm', 'register')
            ->set('student_code', '65010001')
            ->set('name', 'สมชาย')
            ->set('phone', '0812345678')
            ->call('confirm');

        (new AdmitVirtualQueueTicketsJob)->handle(app(VirtualQueueService::class));

        Queue::assertPushed(ProcessRegistrationIntentsJob::class);
        $this->assertSame(1, VirtualQueueTicket::query()->where('status', 'admitted')->count());
    }

    public function test_cancel_pending_intent_from_my_registration(): void
    {
        $club = $this->makeQueuedClub();

        Livewire::test(ClubShow::class, ['club' => $club])
            ->call('openConfirm', 'register')
            ->set('student_code', '65010001')
            ->set('name', 'สมชาย')
            ->set('phone', '0812345678')
            ->call('confirm');

        Livewire::test(MyRegistration::class)
            ->call('openCancel')
            ->call('cancel')
            ->assertSet('flashCode', 'CANCELLED');

        $user = User::query()->where('student_code', '65010001')->firstOrFail();

        $this->assertDatabaseHas('registration_intents', [
            'user_id' => $user->id,
            'status' => RegistrationIntent::STATUS_CANCELLED,
        ]);
        $this->assertSame(0, Registration::query()->count());
    }

    private function makeQueuedClub(): Club
    {
        $year = AcademicYear::query()->create([
            'code' => '2568',
            'name' => 'AY 2568',
            'is_active' => true,
        ]);

        $round = RegistrationRound::query()->create([
            'academic_year_id' => $year->id,
            'name' => 'Queued Round',
            'status' => 'open',
            'waiting_room_opens_at' => now()->subHour(),
            'opens_at' => now()->subMinutes(5),
            'closes_at' => now()->addDay(),
            'allow_cancel' => true,
            'virtual_queue_enabled' => true,
            'virtual_queue_admit_rate' => 30,
        ]);

        $club = Club::query()->create([
            'registration_round_id' => $round->id,
            'name' => 'Queued Club',
            'slug' => 'queued-club',
            'is_open' => true,
            'allow_waitlist' => true,
            'allow_cancel' => true,
        ]);

        ClubQuota::query()->create([
            'club_id' => $club->id,
            'capacity' => 10,
            'registered_count' => 0,
            'version' => 1,
        ]);

        return $club->fresh(['quota', 'round']);
    }
}
