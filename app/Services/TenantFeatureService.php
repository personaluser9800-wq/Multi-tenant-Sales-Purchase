<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\TenantModule;
use App\Models\User;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class TenantFeatureService
{
    /**
     * @var array<int, array<int, string>>
     */
    private array $resolvedCache = [];

    public function registry(): array
    {
        return config('tenant-features.modules', []);
    }

    public function availableModuleKeys(): array
    {
        return array_keys($this->registry());
    }

    public function defaultModuleKeys(): array
    {
        return collect($this->registry())
            ->filter(fn (array $definition) => (bool) ($definition['default'] ?? false))
            ->keys()
            ->values()
            ->all();
    }

    public function label(string $module): string
    {
        return (string) ($this->registry()[$module]['label'] ?? $module);
    }

    public function enabledModulesForTenant(Tenant|User|int|null $tenant): array
    {
        $tenantId = $this->tenantId($tenant);
        if ($tenantId === null) {
            return [];
        }

        if (array_key_exists($tenantId, $this->resolvedCache)) {
            return $this->resolvedCache[$tenantId];
        }

        $assigned = TenantModule::query()
            ->where('tenant_id', $tenantId)
            ->orderBy('module_key')
            ->pluck('module_key')
            ->all();

        if ($assigned === []) {
            $assigned = $this->defaultModuleKeys();
        }

        return $this->resolvedCache[$tenantId] = $this->resolveModules($assigned);
    }

    public function tenantHasModule(Tenant|User|int|null $tenant, string $module): bool
    {
        return in_array($module, $this->enabledModulesForTenant($tenant), true);
    }

    public function tenantHasAny(Tenant|User|int|null $tenant, array $modules): bool
    {
        $enabled = $this->enabledModulesForTenant($tenant);

        foreach ($modules as $module) {
            if (in_array($module, $enabled, true)) {
                return true;
            }
        }

        return false;
    }

    public function assignModules(Tenant $tenant, array $modules): array
    {
        $resolved = $this->resolveModules($modules);

        TenantModule::query()->where('tenant_id', $tenant->id)->delete();

        if ($resolved !== []) {
            TenantModule::query()->insert(
                collect($resolved)
                    ->map(fn (string $module) => [
                        'tenant_id' => $tenant->id,
                        'module_key' => $module,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ])
                    ->all()
            );
        }

        unset($this->resolvedCache[$tenant->id]);

        return $resolved;
    }

    public function resolveModules(array $modules): array
    {
        $registry = $this->registry();
        $pending = Collection::make($modules)
            ->filter(fn ($module) => filled($module))
            ->map(fn ($module) => (string) $module)
            ->values();

        $unknown = $pending->filter(fn (string $module) => ! array_key_exists($module, $registry))->values();
        if ($unknown->isNotEmpty()) {
            throw new InvalidArgumentException('Unknown module keys: '.$unknown->implode(', '));
        }

        $resolved = [];

        $visit = function (string $module) use (&$visit, &$resolved, $registry): void {
            if (in_array($module, $resolved, true)) {
                return;
            }

            foreach (($registry[$module]['dependencies'] ?? []) as $dependency) {
                $visit((string) $dependency);
            }

            $resolved[] = $module;
        };

        foreach ($pending as $module) {
            $visit($module);
        }

        sort($resolved);

        return $resolved;
    }

    private function tenantId(Tenant|User|int|null $tenant): ?int
    {
        if ($tenant instanceof User) {
            return filled($tenant->tenant_id) ? (int) $tenant->tenant_id : null;
        }

        if ($tenant instanceof Tenant) {
            return (int) $tenant->id;
        }

        return $tenant !== null ? (int) $tenant : null;
    }
}
