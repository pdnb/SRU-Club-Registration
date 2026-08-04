<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class RegistrationRound extends Model
{
    protected $fillable = [
        'academic_year_id',
        'name',
        'status',
        'waiting_room_opens_at',
        'opens_at',
        'closes_at',
        'allow_cancel',
        'virtual_queue_enabled',
        'virtual_queue_admit_rate',
    ];

    protected function casts(): array
    {
        return [
            'waiting_room_opens_at' => 'datetime',
            'opens_at' => 'datetime',
            'closes_at' => 'datetime',
            'allow_cancel' => 'boolean',
            'virtual_queue_enabled' => 'boolean',
        ];
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function clubs(): HasMany
    {
        return $this->hasMany(Club::class);
    }

    public function isRegistrationOpen(?Carbon $now = null): bool
    {
        $now ??= now();

        if ($this->status !== 'open') {
            return false;
        }

        if ($this->opens_at && $now->lt($this->opens_at)) {
            return false;
        }

        if ($this->closes_at && $now->gt($this->closes_at)) {
            return false;
        }

        return true;
    }

    public function allowsCancel(): bool
    {
        return (bool) $this->allow_cancel && $this->status === 'open';
    }

    public function acceptsVirtualQueue(?Carbon $now = null): bool
    {
        $now ??= now();

        if (! $this->virtual_queue_enabled) {
            return false;
        }

        if (! in_array($this->status, ['waiting_room', 'open'], true)) {
            return false;
        }

        if ($this->waiting_room_opens_at && $now->lt($this->waiting_room_opens_at)) {
            return false;
        }

        if ($this->closes_at && $now->gt($this->closes_at)) {
            return false;
        }

        return true;
    }

    public function isWaitingRoomVisible(?Carbon $now = null): bool
    {
        $now ??= now();

        if ($this->status === 'waiting_room') {
            if ($this->waiting_room_opens_at && $now->lt($this->waiting_room_opens_at)) {
                return false;
            }

            return true;
        }

        if ($this->status === 'open' && $this->virtual_queue_enabled) {
            return true;
        }

        if ($this->status === 'scheduled'
            && $this->waiting_room_opens_at
            && $now->gte($this->waiting_room_opens_at)
            && $this->opens_at
            && $now->lt($this->opens_at)
        ) {
            return true;
        }

        return false;
    }

    public function secondsUntilOpen(?Carbon $now = null): int
    {
        $now ??= now();

        if (! $this->opens_at || $now->gte($this->opens_at)) {
            return 0;
        }

        return max(0, $this->opens_at->getTimestamp() - $now->getTimestamp());
    }

    public static function currentOpen(): ?self
    {
        return static::query()
            ->where('status', 'open')
            ->orderByDesc('opens_at')
            ->first();
    }

    public static function currentVisible(): ?self
    {
        return static::query()
            ->whereIn('status', ['scheduled', 'waiting_room', 'open', 'closed'])
            ->orderByRaw("CASE status WHEN 'open' THEN 1 WHEN 'waiting_room' THEN 2 WHEN 'scheduled' THEN 3 ELSE 4 END")
            ->orderByDesc('opens_at')
            ->first();
    }

    public static function currentForWaitingRoom(): ?self
    {
        $candidates = static::query()
            ->whereIn('status', ['scheduled', 'waiting_room', 'open'])
            ->orderByRaw("CASE status WHEN 'waiting_room' THEN 1 WHEN 'open' THEN 2 WHEN 'scheduled' THEN 3 ELSE 4 END")
            ->orderByDesc('opens_at')
            ->get();

        return $candidates->first(fn (self $round) => $round->isWaitingRoomVisible());
    }
}
