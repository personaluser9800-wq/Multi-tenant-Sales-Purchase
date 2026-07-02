<?php

namespace App\Http\Middleware;

use App\Services\TenantFeatureService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantFeatureEnabled
{
    public function __construct(private readonly TenantFeatureService $features) {}

    public function handle(Request $request, Closure $next, string ...$modules): Response
    {
        $requiredModules = collect($modules)
            ->flatMap(fn (string $moduleList) => array_filter(array_map('trim', explode(',', $moduleList))))
            ->values()
            ->all();

        if ($requiredModules === [] || $this->features->tenantHasAny($request->user(), $requiredModules)) {
            return $next($request);
        }

        $moduleLabels = collect($requiredModules)
            ->map(fn (string $module) => $this->features->label($module))
            ->implode(' or ');

        $message = "This module is not enabled for this tenant. Required: {$moduleLabels}.";

        if ($request->expectsJson()) {
            return new JsonResponse([
                'message' => $message,
            ], 403);
        }

        return response()->view('errors.feature-disabled', [
            'message' => $message,
        ], 403);
    }
}
