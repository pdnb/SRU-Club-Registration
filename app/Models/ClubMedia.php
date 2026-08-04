<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClubMedia extends Model
{
    protected $table = 'club_media';

    protected $fillable = [
        'club_id',
        'type',
        'url',
        'thumbnail_url',
        'title',
        'sort_order',
    ];

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }
}
