<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Registration extends Model
{
    protected $fillable = [
        'user_id',
        'club_id',
        'registration_round_id',
        'status',
        'receipt_number',
        'confirmed_at',
        'cancelled_at',
        'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function round(): BelongsTo
    {
        return $this->belongsTo(RegistrationRound::class, 'registration_round_id');
    }

    public function waitlistEntry(): HasOne
    {
        return $this->hasOne(WaitlistEntry::class);
    }

    public function isActive(): bool
    {
        return in_array($this->status, ['confirmed', 'waitlisted'], true);
    }
}
