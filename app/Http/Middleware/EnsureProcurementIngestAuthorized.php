<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureProcurementIngestAuthorized
{
    public function handle(Request $request, Closure $next): Response
    {
        $expectedToken = (string) config('procurement-sources.ingest_token');

        if ($expectedToken === '') {
            return new JsonResponse([
                'message' => 'Procurement ingest token is not configured.',
            ], 503);
        }

        $providedToken = (string) $request->bearerToken();

        if ($providedToken === '' || ! hash_equals($expectedToken, $providedToken)) {
            return new JsonResponse([
                'message' => 'Unauthorized procurement ingest request.',
            ], 401);
        }

        return $next($request);
    }
}
