<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class VirtualQueueTicket extends Model
{
    protected $fillable = [
        'registration_round_id',
        'user_id',
        'ticket_code',
        'position',
        'status',
        'admitted_at',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'admitted_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function round(): BelongsTo
    {
        return $this->belongsTo(RegistrationRound::class, 'registration_round_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isAdmittedValid(?Carbon $now = null): bool
    {
        $now ??= now();

        return $this->status === 'admitted'
            && ($this->expires_at === null || $this->expires_at->gte($now));
    }

    public function isActiveInQueue(?Carbon $now = null): bool
    {
        $now ??= now();

        if ($this->status === 'waiting') {
            return true;
        }

        return $this->isAdmittedValid($now);
    }
}
