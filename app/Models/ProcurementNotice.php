<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProcurementNotice extends Model
{
    protected $guarded = [];

    protected $casts = [
        'published_on' => 'date',
        'raw_payload' => 'array',
        'first_seen_at' => 'datetime',
        'last_seen_at' => 'datetime',
    ];
}
