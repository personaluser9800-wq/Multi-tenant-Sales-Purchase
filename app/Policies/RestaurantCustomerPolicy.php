<?php

namespace App\Policies;

use App\Models\RestaurantCustomer;
use App\Models\User;
use App\Policies\Concerns\ChecksTenantOwnership;

class RestaurantCustomerPolicy
{
    use ChecksTenantOwnership;

    public function viewAny(User $user): bool
    {
        return $this->hasTenant($user);
    }

    public function view(User $user, RestaurantCustomer $restaurantCustomer): bool
    {
        return $this->sameTenant($user, (int) $restaurantCustomer->tenant_id);
    }

    public function create(User $user): bool
    {
        return $this->hasTenant($user);
    }

    public function update(User $user, RestaurantCustomer $restaurantCustomer): bool
    {
        return $this->sameTenant($user, (int) $restaurantCustomer->tenant_id);
    }

    public function delete(User $user, RestaurantCustomer $restaurantCustomer): bool
    {
        return $this->sameTenant($user, (int) $restaurantCustomer->tenant_id);
    }
}
