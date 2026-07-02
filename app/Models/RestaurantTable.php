<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RestaurantTable extends Model
{
    use BelongsToTenant;

    public const STATUS_AVAILABLE = 'available';

    public const STATUS_OCCUPIED = 'occupied';

    protected $guarded = [];

    public function orders(): HasMany
    {
        return $this->hasMany(RestaurantOrder::class);
    }

    public function displayName(): string
    {
        return filled($this->code) ? "{$this->name} ({$this->code})" : (string) $this->name;
    }
}
