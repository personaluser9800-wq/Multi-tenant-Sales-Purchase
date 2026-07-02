<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RestaurantCustomer extends Model
{
    use BelongsToTenant;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (self $customer): void {
            if (filled($customer->code)) {
                return;
            }

            $customer->forceFill([
                'code' => self::formatCode((int) $customer->id),
            ])->saveQuietly();
        });
    }

    public static function formatCode(int $id): string
    {
        return 'RC-'.str_pad((string) $id, 6, '0', STR_PAD_LEFT);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(RestaurantOrder::class);
    }

    public function displayName(): string
    {
        return filled($this->code) ? "{$this->name} ({$this->code})" : (string) $this->name;
    }
}
