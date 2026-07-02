<?php

namespace App\Http\Controllers;

use App\Models\RestaurantOrder;
use Illuminate\Contracts\View\View;

class RestaurantKitchenController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', RestaurantOrder::class);

        return view('restaurant.kitchen', [
            'orders' => RestaurantOrder::query()
                ->with(['table', 'customer', 'item'])
                ->whereNotIn('status', [
                    RestaurantOrder::STATUS_CANCELLED,
                    RestaurantOrder::STATUS_PROCESSED,
                ])
                ->orderByRaw("case status
                    when '".RestaurantOrder::STATUS_PENDING."' then 0
                    when '".RestaurantOrder::STATUS_PREPARING."' then 1
                    when '".RestaurantOrder::STATUS_READY."' then 2
                    when '".RestaurantOrder::STATUS_SERVED."' then 3
                    else 4 end")
                ->orderBy('created_at')
                ->get(),
            'orderStatuses' => RestaurantOrder::manuallyUpdatableStatuses(),
        ]);
    }
}
