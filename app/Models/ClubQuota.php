<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClubQuota extends Model
{
    public $incrementing = false;

    protected $primaryKey = 'club_id';

    public $timestamps = false;

    protected $fillable = [
        'club_id',
        'capacity',
        'registered_count',
        'version',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'updated_at' => 'datetime',
        ];
    }

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function remaining(): int
    {
        return max(0, $this->capacity - $this->registered_count);
    }
}
