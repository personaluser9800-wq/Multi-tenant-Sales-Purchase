<?php

namespace App\Models;

use App\Helpers\DateHelper;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Sale extends Model
{
    use BelongsToTenant;
    use SoftDeletes;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_CANCELLED = 'cancelled';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'total' => 'decimal:2',
            'tip_amount' => 'decimal:2',
            'date' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $sale): void {
            if (filled($sale->date)) {
                return;
            }

            $sourceDate = $sale->created_at ?? now();
            $sale->date = DateHelper::adToBsInt($sourceDate);
        });
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(BillLineItem::class, 'bill_id')->where('bill_type', 'sale');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function badDebtAllocations(): HasMany
    {
        return $this->hasMany(BadDebtAllocation::class);
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }
}
