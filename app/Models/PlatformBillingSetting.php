<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlatformBillingSetting extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'base_monthly_price' => 'decimal:2',
        ];
    }
}
