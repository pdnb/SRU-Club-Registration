<?php

namespace App\Livewire\Staff;

use App\Models\AcademicYear;
use App\Models\Club;
use App\Models\ClubMedia;
use App\Models\ClubQuota;
use App\Models\RegistrationRound;
use App\Services\Audit\AuditLogger;
use App\Services\Clubs\SeatBroadcaster;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\WithFileUploads;

#[Layout('components.layouts.console')]
#[Title('จัดการรอบและชมรม')]
class Rounds extends Component
{
    use WithFileUploads;

    public const STATUSES = ['draft', 'scheduled', 'waiting_room', 'open', 'closed', 'cancelled'];

    public ?int $roundId = null;

    public string $status = 'draft';

    public bool $allowCancel = true;

    public bool $virtualQueueEnabled = false;

    public ?int $virtualQueueAdmitRate = 30;

    public string $waitingRoomOpensAt = '';

    public string $opensAt = '';

    public string $closesAt = '';

    /** @var array<int, array<string, mixed>> */
    public array $clubEdits = [];

    /** @var array<int, mixed> */
    public array $clubMediaUploads = [];

    public string $newName = '';

    public string $newSlug = '';

    public int|string $newCapacity = 20;

    public bool $newIsOpen = true;

    public bool $newAllowWaitlist = true;

    public bool $newAllowCancel = true;

    public ?int $newRoundAcademicYearId = null;

    public string $newRoundName = '';

    public string $newRoundStatus = 'scheduled';

    public string $newRoundWaitingRoomOpensAt = '';

    public string $newRoundOpensAt = '';

    public string $newRoundClosesAt = '';

    public bool $newRoundAllowCancel = true;

    public bool $newRoundVirtualQueueEnabled = false;

    public int|string $newRoundAdmitRate = 30;

    public ?string $flashMessage = null;

    public function mount(): void
    {
        $user = Auth::user();
        abort_unless($user?->canAccessStaffConsole(), 403);

        $this->newRoundAcademicYearId = AcademicYear::query()
            ->where('is_active', true)
            ->value('id')
            ?? AcademicYear::query()->orderByDesc('id')->value('id');

        $this->seedNewRoundDefaults();

        $round = RegistrationRound::query()->orderByDesc('opens_at')->first()
            ?? RegistrationRound::currentVisible();

        if ($round) {
            $this->loadRound($round);
        }
    }

    public function createRound(AuditLogger $audit): void
    {
        $user = Auth::user();
        abort_unless($user?->hasPermission('rounds.manage'), 403);

        $data = $this->validate([
            'newRoundAcademicYearId' => ['required', 'integer', 'exists:academic_years,id'],
            'newRoundName' => ['required', 'string', 'max:255'],
            'newRoundStatus' => ['required', Rule::in(self::STATUSES)],
            'newRoundWaitingRoomOpensAt' => ['nullable', 'date'],
            'newRoundOpensAt' => ['nullable', 'date'],
            'newRoundClosesAt' => ['nullable', 'date', 'after_or_equal:newRoundOpensAt'],
            'newRoundAllowCancel' => ['boolean'],
            'newRoundVirtualQueueEnabled' => ['boolean'],
            'newRoundAdmitRate' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);

        $round = RegistrationRound::query()->create([
            'academic_year_id' => $data['newRoundAcademicYearId'],
            'name' => $data['newRoundName'],
            'status' => $data['newRoundStatus'],
            'waiting_room_opens_at' => $this->parseDateTime($data['newRoundWaitingRoomOpensAt'] ?? null),
            'opens_at' => $this->parseDateTime($data['newRoundOpensAt'] ?? null),
            'closes_at' => $this->parseDateTime($data['newRoundClosesAt'] ?? null),
            'allow_cancel' => (bool) $data['newRoundAllowCancel'],
            'virtual_queue_enabled' => (bool) $data['newRoundVirtualQueueEnabled'],
            'virtual_queue_admit_rate' => $data['newRoundVirtualQueueEnabled']
                ? ((int) ($data['newRoundAdmitRate'] ?: 30))
                : null,
        ]);

        $audit->log($user, 'round.created', $round, [
            'name' => $round->name,
            'status' => $round->status,
        ]);

        $this->loadRound($round);
        $this->seedNewRoundDefaults();
        $this->flashMessage = $round->name.' สร้างแล้ว';
    }

    public function updatedRoundId($value): void
    {
        $round = RegistrationRound::query()->find($value);
        abort_unless($round, 404);
        $this->loadRound($round);
        $this->flashMessage = null;
        $this->resetCreateForm();
    }

    public function updatedNewName(string $value): void
    {
        if (trim($this->newSlug) === '') {
            $this->newSlug = Str::slug($value);
        }
    }

    public function saveRound(AuditLogger $audit): void
    {
        $user = Auth::user();
        abort_unless($user?->hasPermission('rounds.manage'), 403);

        $round = $this->round();
        abort_unless($round, 404);

        $data = $this->validate([
            'status' => ['required', Rule::in(self::STATUSES)],
            'allowCancel' => ['boolean'],
            'virtualQueueEnabled' => ['boolean'],
            'virtualQueueAdmitRate' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'waitingRoomOpensAt' => ['nullable', 'date'],
            'opensAt' => ['nullable', 'date'],
            'closesAt' => ['nullable', 'date', 'after_or_equal:opensAt'],
        ]);

        $before = $round->only([
            'status',
            'allow_cancel',
            'virtual_queue_enabled',
            'virtual_queue_admit_rate',
            'waiting_room_opens_at',
            'opens_at',
            'closes_at',
        ]);

        $round->update([
            'status' => $data['status'],
            'allow_cancel' => $data['allowCancel'],
            'virtual_queue_enabled' => $data['virtualQueueEnabled'],
            'virtual_queue_admit_rate' => $data['virtualQueueEnabled']
                ? ($data['virtualQueueAdmitRate'] ?: 30)
                : $round->virtual_queue_admit_rate,
            'waiting_room_opens_at' => $this->parseDateTime($data['waitingRoomOpensAt'] ?? null),
            'opens_at' => $this->parseDateTime($data['opensAt'] ?? null),
            'closes_at' => $this->parseDateTime($data['closesAt'] ?? null),
        ]);

        $audit->log($user, 'round.updated', $round, [
            'before' => $before,
            'after' => $round->fresh()->only(array_keys($before)),
        ]);

        $this->loadRound($round->fresh());
        $this->flashMessage = 'บันทึกรอบแล้ว';
    }

    public function createClub(AuditLogger $audit): void
    {
        $user = Auth::user();
        abort_unless($user?->hasPermission('clubs.manage'), 403);

        $round = $this->round();
        abort_unless($round, 404);

        if (trim($this->newSlug) === '') {
            $this->newSlug = Str::slug($this->newName);
        }

        $data = $this->validate([
            'newName' => ['required', 'string', 'max:255'],
            'newSlug' => [
                'required',
                'string',
                'max:128',
                'alpha_dash',
                Rule::unique('clubs', 'slug')->where(fn ($q) => $q->where('registration_round_id', $round->id)),
            ],
            'newCapacity' => ['required', 'integer', 'min:0', 'max:100000'],
            'newIsOpen' => ['boolean'],
            'newAllowWaitlist' => ['boolean'],
            'newAllowCancel' => ['boolean'],
        ]);

        $club = DB::transaction(function () use ($round, $data) {
            $maxSort = (int) Club::query()
                ->where('registration_round_id', $round->id)
                ->max('sort_order');

            $club = Club::query()->create([
                'registration_round_id' => $round->id,
                'slug' => $data['newSlug'],
                'name' => $data['newName'],
                'is_open' => (bool) $data['newIsOpen'],
                'allow_cancel' => (bool) $data['newAllowCancel'],
                'allow_waitlist' => (bool) $data['newAllowWaitlist'],
                'sort_order' => $maxSort + 1,
            ]);

            ClubQuota::query()->create([
                'club_id' => $club->id,
                'capacity' => (int) $data['newCapacity'],
                'registered_count' => 0,
                'version' => 0,
                'updated_at' => now(),
            ]);

            return $club;
        });

        $audit->log($user, 'club.created', $club, [
            'slug' => $club->slug,
            'capacity' => (int) $data['newCapacity'],
        ]);

        $this->resetCreateForm();
        $this->loadRound($round->fresh());
        $this->flashMessage = $club->name.' สร้างแล้ว';
    }

    public function saveClub(int $clubId, AuditLogger $audit, SeatBroadcaster $seats): void
    {
        $user = Auth::user();
        $canManageClubs = $user?->hasPermission('clubs.manage') ?? false;
        $canManageQuotas = ($user?->hasPermission('quotas.manage') || $canManageClubs);

        abort_unless($canManageClubs || $canManageQuotas, 403);

        $club = Club::query()->with('quota')->findOrFail($clubId);
        $edit = $this->clubEdits[$clubId] ?? null;
        abort_unless(is_array($edit), 404);

        $rules = [
            'capacity' => ['required', 'integer', 'min:0', 'max:100000'],
            'is_open' => ['boolean'],
        ];

        if ($canManageClubs) {
            $rules = array_merge($rules, [
                'name' => ['required', 'string', 'max:255'],
                'allow_waitlist' => ['boolean'],
                'allow_cancel' => ['boolean'],
            ]);
        }

        $validated = validator($edit, $rules)->validate();

        $quota = $club->quota;
        abort_unless($quota, 404);

        if ((int) $validated['capacity'] < $quota->registered_count) {
            $this->addError("clubEdits.{$clubId}.capacity", 'จำนวนที่นั่งต้องไม่ต่ำกว่าที่ยืนยันแล้ว ('.$quota->registered_count.').');

            return;
        }

        $before = [
            'name' => $club->name,
            'capacity' => $quota->capacity,
            'is_open' => $club->is_open,
            'allow_waitlist' => $club->allow_waitlist,
            'allow_cancel' => $club->allow_cancel,
        ];

        if ($canManageClubs) {
            $club->update([
                'name' => $validated['name'],
                'is_open' => (bool) $validated['is_open'],
                'allow_waitlist' => (bool) $validated['allow_waitlist'],
                'allow_cancel' => (bool) $validated['allow_cancel'],
            ]);
        } else {
            $club->update(['is_open' => (bool) $validated['is_open']]);
        }

        $quota->update([
            'capacity' => (int) $validated['capacity'],
            'updated_at' => now(),
        ]);

        $club->refresh();

        $audit->log($user, 'club.updated', $club, [
            'before' => $before,
            'after' => [
                'name' => $club->name,
                'capacity' => (int) $validated['capacity'],
                'is_open' => (bool) $club->is_open,
                'allow_waitlist' => $club->allow_waitlist,
                'allow_cancel' => $club->allow_cancel,
            ],
        ]);

        $seats->dispatchForClub($club->id);

        $this->flashMessage = $club->name.' อัปเดตแล้ว';
        $this->resetErrorBag("clubEdits.{$clubId}.capacity");
        $this->loadRound($this->round());
    }

    public function uploadClubCover(int $clubId, AuditLogger $audit): void
    {
        $user = Auth::user();
        abort_unless($user?->hasPermission('clubs.manage'), 403);

        $club = Club::query()->with('media')->findOrFail($clubId);

        $validated = $this->validate([
            "clubMediaUploads.{$clubId}" => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [], [
            "clubMediaUploads.{$clubId}" => 'รูปปกชมรม',
        ]);

        $upload = $validated['clubMediaUploads'][$clubId];

        $path = $upload->store('club-media', 'public');
        $url = asset('storage/'.$path);
        $cover = $club->media->first();
        $before = $cover?->only(['id', 'url', 'thumbnail_url', 'title', 'type']);

        if ($cover) {
            $cover->update([
                'type' => 'image',
                'url' => $url,
                'thumbnail_url' => null,
                'title' => $club->name,
                'sort_order' => 0,
            ]);
        } else {
            $cover = ClubMedia::query()->create([
                'club_id' => $club->id,
                'type' => 'image',
                'url' => $url,
                'thumbnail_url' => null,
                'title' => $club->name,
                'sort_order' => 0,
            ]);
        }

        $audit->log($user, 'club.media_updated', $club, [
            'media_id' => $cover->id,
            'before' => $before,
            'after' => $cover->fresh()->only(['id', 'url', 'thumbnail_url', 'title', 'type']),
        ]);

        unset($this->clubMediaUploads[$clubId]);
        $this->resetValidation("clubMediaUploads.{$clubId}");
        $this->loadRound($this->round()->fresh());
        $this->flashMessage = 'อัปเดตรูปปก '.$club->name.' แล้ว';
    }

    public function deleteClub(int $clubId, AuditLogger $audit): void
    {
        $user = Auth::user();
        abort_unless($user?->hasPermission('clubs.manage'), 403);

        $club = Club::query()->findOrFail($clubId);
        $name = $club->name;
        $slug = $club->slug;

        $club->delete();

        $audit->log($user, 'club.soft_deleted', $club, [
            'name' => $name,
            'slug' => $slug,
        ]);

        if ($round = $this->round()) {
            $this->loadRound($round);
        }

        $this->flashMessage = $name.' ลบออกจากรอบแล้ว';
    }

    public function render()
    {
        $rounds = RegistrationRound::query()->orderByDesc('opens_at')->get();
        $round = $this->round();

        $clubs = collect();
        if ($round) {
            $clubs = Club::query()
                ->with(['quota', 'media'])
                ->where('registration_round_id', $round->id)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get();
        }

        $user = Auth::user();
        $canManageClubs = $user?->hasPermission('clubs.manage') ?? false;

        return view('livewire.staff.rounds', [
            'rounds' => $rounds,
            'round' => $round,
            'clubs' => $clubs,
            'academicYears' => AcademicYear::query()->orderByDesc('code')->get(),
            'canManageRounds' => $user?->hasPermission('rounds.manage') ?? false,
            'canManageClubs' => $canManageClubs,
            'canManageQuotas' => ($user?->hasPermission('quotas.manage') || $canManageClubs),
        ]);
    }

    private function seedNewRoundDefaults(): void
    {
        $this->newRoundName = '';
        $this->newRoundStatus = 'scheduled';
        $this->newRoundWaitingRoomOpensAt = now()->addDay()->format('Y-m-d\TH:i');
        $this->newRoundOpensAt = now()->addDays(2)->format('Y-m-d\TH:i');
        $this->newRoundClosesAt = now()->addDays(9)->format('Y-m-d\TH:i');
        $this->newRoundAllowCancel = true;
        $this->newRoundVirtualQueueEnabled = false;
        $this->newRoundAdmitRate = 30;
        $this->resetValidation([
            'newRoundAcademicYearId',
            'newRoundName',
            'newRoundStatus',
            'newRoundWaitingRoomOpensAt',
            'newRoundOpensAt',
            'newRoundClosesAt',
            'newRoundAdmitRate',
        ]);
    }

    private function loadRound(RegistrationRound $round): void
    {
        $this->roundId = $round->id;
        $this->status = $round->status;
        $this->allowCancel = (bool) $round->allow_cancel;
        $this->virtualQueueEnabled = (bool) $round->virtual_queue_enabled;
        $this->virtualQueueAdmitRate = $round->virtual_queue_admit_rate ?: 30;
        $this->waitingRoomOpensAt = $this->formatDateTime($round->waiting_room_opens_at);
        $this->opensAt = $this->formatDateTime($round->opens_at);
        $this->closesAt = $this->formatDateTime($round->closes_at);

        $this->clubEdits = [];
        $clubs = Club::query()
            ->with(['quota', 'media'])
            ->where('registration_round_id', $round->id)
            ->get();

        foreach ($clubs as $club) {
            $this->clubEdits[$club->id] = [
                'name' => $club->name,
                'capacity' => $club->quota?->capacity ?? 0,
                'is_open' => (bool) $club->is_open,
                'allow_waitlist' => (bool) $club->allow_waitlist,
                'allow_cancel' => (bool) $club->allow_cancel,
            ];
        }
    }

    private function resetCreateForm(): void
    {
        $this->newName = '';
        $this->newSlug = '';
        $this->newCapacity = 20;
        $this->newIsOpen = true;
        $this->newAllowWaitlist = true;
        $this->newAllowCancel = true;
        $this->resetValidation([
            'newName', 'newSlug', 'newCapacity',
        ]);
    }

    private function round(): ?RegistrationRound
    {
        if (! $this->roundId) {
            return null;
        }

        return RegistrationRound::query()->find($this->roundId);
    }

    private function formatDateTime($value): string
    {
        if (! $value) {
            return '';
        }

        return $value->timezone(config('app.timezone'))->format('Y-m-d\TH:i');
    }

    private function parseDateTime(?string $value)
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return \Illuminate\Support\Carbon::parse($value, config('app.timezone'));
    }
}
