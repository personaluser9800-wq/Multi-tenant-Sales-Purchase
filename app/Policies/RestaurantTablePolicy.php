<?php

namespace App\Policies;

use App\Models\RestaurantTable;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantOwnership;

class RestaurantTablePolicy
{
    use ChecksTenantOwnership;

    public function viewAny(User $user): bool
    {
        return $this->hasTenant($user);
    }

    public function view(User $user, RestaurantTable $restaurantTable): bool
    {
        return $this->sameTenant($user, (int) $restaurantTable->tenant_id);
    }

    public function create(User $user): bool
    {
        return $this->hasTenant($user);
    }

    public function update(User $user, RestaurantTable $restaurantTable): bool
    {
        return $this->sameTenant($user, (int) $restaurantTable->tenant_id);
    }

    public function delete(User $user, RestaurantTable $restaurantTable): bool
    {
        return $this->sameTenant($user, (int) $restaurantTable->tenant_id);
    }
}
