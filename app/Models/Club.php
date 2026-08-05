<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Club extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'registration_round_id',
        'slug',
        'name',
        'eligibility_rules',
        'is_open',
        'allow_cancel',
        'allow_waitlist',
        'require_invite_code',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'eligibility_rules' => 'array',
            'is_open' => 'boolean',
            'allow_cancel' => 'boolean',
            'allow_waitlist' => 'boolean',
            'require_invite_code' => 'boolean',
        ];
    }

    public function round(): BelongsTo
    {
        return $this->belongsTo(RegistrationRound::class, 'registration_round_id');
    }

    public function quota(): HasOne
    {
        return $this->hasOne(ClubQuota::class);
    }

    public function media(): HasMany
    {
        return $this->hasMany(ClubMedia::class)->orderBy('sort_order');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(ClubSchedule::class)->orderBy('sort_order');
    }

    public function officers(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('title')->withTimestamps();
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    public function waitlistEntries(): HasMany
    {
        return $this->hasMany(WaitlistEntry::class);
    }

    public function inviteCodes(): HasMany
    {
        return $this->hasMany(ClubInviteCode::class);
    }

    public function remainingSeats(): int
    {
        $quota = $this->quota;

        if (! $quota) {
            return 0;
        }

        return max(0, $quota->capacity - $quota->registered_count);
    }

    public function isFull(): bool
    {
        return $this->remainingSeats() <= 0;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
