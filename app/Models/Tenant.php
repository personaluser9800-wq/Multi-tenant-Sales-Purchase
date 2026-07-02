<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Tenant extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'blocked_at' => 'datetime',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function modules(): HasMany
    {
        return $this->hasMany(TenantModule::class);
    }

    public function subscriptionInvoices(): HasMany
    {
        return $this->hasMany(SubscriptionInvoice::class);
    }

    public function paymentSubmissions(): HasMany
    {
        return $this->hasMany(TenantPaymentSubmission::class);
    }

    public function isBlocked(): bool
    {
        return $this->blocked_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isInGracePeriod(): bool
    {
        return $this->isExpired()
            && $this->expires_at->copy()->addDays(30)->endOfDay()->isFuture();
    }

    public function isLockedForExpiry(): bool
    {
        return $this->isExpired() && ! $this->isInGracePeriod();
    }

    public function subscriptionStatus(): string
    {
        if ($this->isBlocked()) {
            return 'blocked';
        }

        if ($this->isLockedForExpiry()) {
            return 'locked';
        }

        if ($this->isInGracePeriod()) {
            return 'grace';
        }

        return 'active';
    }

    public function remainingDays(): ?int
    {
        if ($this->expires_at === null) {
            return null;
        }

        return max(0, (int) now()->startOfDay()->diffInDays($this->expires_at->copy()->endOfDay(), false));
    }

    public function graceDaysRemaining(): int
    {
        if (! $this->isExpired()) {
            return 0;
        }

        $graceEndsAt = $this->expires_at instanceof Carbon
            ? $this->expires_at->copy()->addDays(30)->endOfDay()
            : now();

        return max(0, (int) now()->startOfDay()->diffInDays($graceEndsAt, false));
    }
}
