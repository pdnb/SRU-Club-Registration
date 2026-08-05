<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClubInviteCode extends Model
{
    public const STATUS_UNUSED = 'unused';

    public const STATUS_USED = 'used';

    protected $fillable = [
        'club_id',
        'code',
        'status',
        'used_by_user_id',
        'used_at',
        'registration_id',
        'registration_intent_id',
        'created_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'used_at' => 'datetime',
        ];
    }

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function usedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'used_by_user_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function registration(): BelongsTo
    {
        return $this->belongsTo(Registration::class);
    }

    public function registrationIntent(): BelongsTo
    {
        return $this->belongsTo(RegistrationIntent::class);
    }

    public function isUnused(): bool
    {
        return $this->status === self::STATUS_UNUSED;
    }
}
