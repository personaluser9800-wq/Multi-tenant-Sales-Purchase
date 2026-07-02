<?php

namespace App\Services;

use App\Models\RestaurantCustomer;

class RestaurantCustomerService
{
    public function ensureWalkInCustomer(int $tenantId): RestaurantCustomer
    {
        $customer = RestaurantCustomer::query()
            ->where('tenant_id', $tenantId)
            ->where('is_default', true)
            ->orderBy('id')
            ->first();

        if (! $customer) {
            $customer = RestaurantCustomer::query()->create([
                'tenant_id' => $tenantId,
                'name' => 'Walk-in',
                'is_default' => true,
            ]);
        }

        if (! filled($customer->code)) {
            $customer->forceFill([
                'code' => RestaurantCustomer::formatCode((int) $customer->id),
            ])->saveQuietly();
        }

        return $customer->fresh();
    }
}
