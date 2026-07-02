# Tenancy, Features, Billing

Load for tenant isolation, auth context, feature modules, super-admin, subscription, or platform billing work.

## Key Files
- `app/Support/TenantContext.php`
- `app/Models/Concerns/BelongsToTenant.php`
- `app/Http/Middleware/EnsureTenantContext.php`
- `app/Http/Middleware/EnsureTenantFeatureEnabled.php`
- `app/Http/Middleware/EnsureTenantSubscriptionAccess.php`
- `app/Services/TenantFeatureService.php`
- `app/Services/SubscriptionBillingService.php`
- `config/tenant-features.php`
- `routes/web.php`, `routes/api.php`
- `tests/Feature/TenantRouteIsolationTest.php`
- `tests/Feature/SuperAdminFeatureControlTest.php`
- `tests/Feature/TenantSubscriptionBillingTest.php`

## Invariants
- Tenant routes use `auth` plus `tenant`; protected app routes also use `tenant_subscription`.
- `EnsureTenantContext` requires an authenticated user with `tenant_id` and sets `TenantContext`.
- `TenantContext::requireId()` should fail loudly when code tries tenant-scoped writes without context.
- Tenant-owned models should use `BelongsToTenant`; it applies a global scope and fills `tenant_id` on create.
- Do not bypass tenant ownership checks in policies, controllers, or services.
- Feature gates use module keys from `config/tenant-features.php`; dependencies are resolved by `TenantFeatureService`.
- Route middleware uses `tenant_feature:<module>` or comma-separated alternatives.
- Super-admin uses a separate guard and `/super-admin` route prefix; do not mix tenant user auth with super-admin auth.
- Subscription access: active tenants pass; grace tenants can use sales and purchase bill routes only; blocked or locked tenants redirect/403.
- Billing creates tenant invoices from requested modules and days; approved payment submissions update subscription state.

## Change Checklist
- For new tenant data, add `tenant_id`, indexes, model scoping, policies, and feature tests.
- For new modules, update `config/tenant-features.php`, route middleware, dashboard/navigation visibility, and super-admin controls.
- For billing changes, test invoice creation, payment submission approval/rejection, grace/locked/blocked behavior.

Use `rg -n "tenant_id|TenantContext|tenant_feature|subscriptionStatus|super_admin" app routes config database tests` before editing.
