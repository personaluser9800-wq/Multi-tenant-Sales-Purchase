<?php

namespace App\Services;

use App\Models\SuperAdminAuditLog;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class SuperAdminAuditLogger
{
    public function log(Request $request, Tenant $tenant, string $action, ?Model $auditable = null, array $metadata = []): void
    {
        SuperAdminAuditLog::query()->create([
            'super_admin_id' => $request->user('super_admin')?->id,
            'tenant_id' => $tenant->id,
            'action' => $action,
            'auditable_type' => $auditable?->getMorphClass(),
            'auditable_id' => $auditable?->getKey(),
            'metadata' => $metadata,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
        ]);
    }
}
