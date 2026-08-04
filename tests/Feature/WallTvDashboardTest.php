<?php

namespace Tests\Feature;

use App\Livewire\Display\WallDashboard;
use App\Models\AcademicYear;
use App\Models\Club;
use App\Models\ClubQuota;
use App\Models\Registration;
use App\Models\RegistrationRound;
use App\Models\User;
use App\Models\WaitlistEntry;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class WallTvDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_wall_route_returns_ok_without_auth(): void
    {
        $this->assertGuest();

        $this->get(route('wall.show'))
            ->assertOk()
            ->assertDontSee('ชมรมของฉัน', false)
            ->assertSee('ยังไม่มีรอบสมัครที่แสดงได้');
    }

    public function test_wall_shows_remaining_seats_for_open_club(): void
    {
        $this->makeOpenClub(name: 'Robotics', slug: 'robotics', capacity: 40, registered: 12);

        Livewire::test(WallDashboard::class)
            ->assertOk()
            ->assertSee('Robotics')
            ->assertSee('เหลือ 28')
            ->assertSeeHtml('role="progressbar"')
            ->assertSeeHtml('aria-valuenow="30"')
            ->assertSeeHtml('width: 30%');
    }

    public function test_wall_shows_full_and_waitlist_count_when_full_with_waitlist(): void
    {
        $club = $this->makeOpenClub(
            name: 'Photo',
            slug: 'photo',
            capacity: 1,
            registered: 1,
            allowWaitlist: true,
        );

        $waiter = User::query()->create([
            'student_code' => '65019999',
            'name' => 'คนรอคิว ลับ',
            'phone' => '0811111111',
            'password' => bcrypt('secret'),
        ]);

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

        Livewire::test(WallDashboard::class)
            ->assertOk()
            ->assertSee('Photo')
            ->assertSee('เต็ม')
            ->assertSee('รอคิว 1')
            ->assertDontSee('คนรอคิว ลับ')
            ->assertDontSee('65019999')
            ->assertDontSee('0811111111');
    }

    public function test_wall_shows_full_only_when_waitlist_disabled(): void
    {
        $this->makeOpenClub(
            name: 'Chess',
            slug: 'chess',
            capacity: 1,
            registered: 1,
            allowWaitlist: false,
        );

        Livewire::test(WallDashboard::class)
            ->assertOk()
            ->assertSee('Chess')
            ->assertSee('เต็ม')
            ->assertDontSee('รอคิว');
    }

    public function test_wall_omits_closed_clubs(): void
    {
        $round = $this->makeOpenRound();

        $this->makeClubInRound($round, name: 'Open Club', slug: 'open-club', isOpen: true);
        $this->makeClubInRound($round, name: 'Closed Club', slug: 'closed-club', isOpen: false);

        Livewire::test(WallDashboard::class)
            ->assertSee('Open Club')
            ->assertDontSee('Closed Club');
    }

    public function test_wall_html_has_poll_and_no_registration_cta(): void
    {
        $this->makeOpenClub(name: 'Robotics', slug: 'robotics');

        Livewire::test(WallDashboard::class)
            ->assertSeeHtml('wire:poll.8s')
            ->assertSeeHtml('wall-theme-btn')
            ->assertDontSee('ยืนยันการสมัคร')
            ->assertDontSee('ยกเลิกการสมัคร')
            ->assertDontSeeHtml('wire:click');
    }

    public function test_wall_auto_rotates_pages_by_wall_clock(): void
    {
        $round = $this->makeOpenRound();

        for ($i = 1; $i <= WallDashboard::PAGE_SIZE + 1; $i++) {
            $this->makeClubInRound(
                $round,
                name: sprintf('WallClub-%02d', $i),
                slug: sprintf('wall-club-%02d', $i),
            );
        }

        // Pick a UNIX second where floor(ts / ROTATE_SECONDS) is even → page 0.
        $base = (int) (floor(1_700_000_000 / WallDashboard::ROTATE_SECONDS) * WallDashboard::ROTATE_SECONDS);
        Carbon::setTestNow(Carbon::createFromTimestampUTC($base));

        Livewire::test(WallDashboard::class)
            ->assertSee('WallClub-01')
            ->assertDontSee('WallClub-'.sprintf('%02d', WallDashboard::PAGE_SIZE + 1));

        Carbon::setTestNow(Carbon::createFromTimestampUTC($base + WallDashboard::ROTATE_SECONDS));

        Livewire::test(WallDashboard::class)
            ->assertSee('WallClub-'.sprintf('%02d', WallDashboard::PAGE_SIZE + 1))
            ->assertDontSee('WallClub-01');

        Carbon::setTestNow();
    }

    private function makeOpenClub(
        string $name = 'Robotics',
        string $slug = 'robotics',
        int $capacity = 30,
        int $registered = 0,
        bool $allowWaitlist = true,
    ): Club {
        $round = $this->makeOpenRound();

        return $this->makeClubInRound(
            $round,
            name: $name,
            slug: $slug,
            capacity: $capacity,
            registered: $registered,
            allowWaitlist: $allowWaitlist,
            isOpen: true,
        );
    }

    private function makeOpenRound(): RegistrationRound
    {
        $year = AcademicYear::query()->create([
            'code' => '2568',
            'name' => 'AY 2568',
            'is_active' => true,
        ]);

        return RegistrationRound::query()->create([
            'academic_year_id' => $year->id,
            'name' => 'รอบเปิดรับ',
            'status' => 'open',
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addDay(),
            'virtual_queue_enabled' => false,
        ]);
    }

    private function makeClubInRound(
        RegistrationRound $round,
        string $name,
        string $slug,
        int $capacity = 30,
        int $registered = 0,
        bool $allowWaitlist = true,
        bool $isOpen = true,
    ): Club {
        $club = Club::query()->create([
            'registration_round_id' => $round->id,
            'name' => $name,
            'slug' => $slug,
            'is_open' => $isOpen,
            'allow_waitlist' => $allowWaitlist,
            'allow_cancel' => true,
            'sort_order' => Club::query()->where('registration_round_id', $round->id)->count() + 1,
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
