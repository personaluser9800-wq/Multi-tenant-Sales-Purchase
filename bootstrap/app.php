<?php

use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureProcurementIngestAuthorized;
use App\Http\Middleware\EnsureSuperAdminAuthenticated;
use App\Http\Middleware\EnsureTenantContext;
use App\Http\Middleware\EnsureTenantFeatureEnabled;
use App\Http\Middleware\EnsureTenantSubscriptionAccess;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        __DIR__.'/../app/Console/Commands',
    ])
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'admin' => EnsureAdmin::class,
            'procurement_ingest' => EnsureProcurementIngestAuthorized::class,
            'super_admin' => EnsureSuperAdminAuthenticated::class,
            'tenant' => EnsureTenantContext::class,
            'tenant_subscription' => EnsureTenantSubscriptionAccess::class,
            'tenant_feature' => EnsureTenantFeatureEnabled::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
