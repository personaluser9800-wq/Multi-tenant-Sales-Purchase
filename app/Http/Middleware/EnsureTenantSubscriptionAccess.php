<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantSubscriptionAccess
{
    /**
     * @var array<int, string>
     */
    private array $graceAllowedRoutes = [
        'sales.index',
        'sales.create',
        'sales.store',
        'sales.show',
        'purchases.index',
        'purchases.create',
        'purchases.store',
        'purchases.show',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $request->user()?->tenant;

        if (! $tenant) {
            return $next($request);
        }

        if ($tenant->subscriptionStatus() === 'active') {
            return $next($request);
        }

        if ($tenant->subscriptionStatus() === 'grace' && $request->routeIs(...$this->graceAllowedRoutes)) {
            return $next($request);
        }

        $message = match ($tenant->subscriptionStatus()) {
            'blocked' => $tenant->block_message ?: 'This tenant has been blocked. Please contact support.',
            'locked' => 'This tenant subscription expired more than 30 days ago. Renew to continue.',
            'grace' => 'This tenant subscription is expired. Only sales and purchase bill entry is available during the grace period.',
            default => 'Subscription access is required.',
        };

        if ($request->expectsJson()) {
            return new JsonResponse(['message' => $message], 403);
        }

        return redirect()
            ->route('billing.index')
            ->with('error', $message);
    }
}
