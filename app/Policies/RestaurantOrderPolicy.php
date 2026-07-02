<?php

namespace App\Policies;

use App\Models\RestaurantOrder;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantOwnership;

class RestaurantOrderPolicy
{
    use ChecksTenantOwnership;

    public function viewAny(User $user): bool
    {
        return $this->hasTenant($user);
    }

    public function view(User $user, RestaurantOrder $restaurantOrder): bool
    {
        return $this->sameTenant($user, (int) $restaurantOrder->tenant_id);
    }

    public function create(User $user): bool
    {
        return $this->hasTenant($user);
    }

    public function update(User $user, RestaurantOrder $restaurantOrder): bool
    {
        return $this->sameTenant($user, (int) $restaurantOrder->tenant_id);
    }

    public function delete(User $user, RestaurantOrder $restaurantOrder): bool
    {
        return $this->sameTenant($user, (int) $restaurantOrder->tenant_id);
    }
}
