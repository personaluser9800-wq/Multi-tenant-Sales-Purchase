# Domain Router

Read exactly one detail file when the task needs domain context. Otherwise use `rg` and source ranges only.

## Routes
- Tenant identity, feature gates, super-admin, subscriptions, billing: [details/platform/tenancy-features-billing.md](details/platform/tenancy-features-billing.md)
- Sales, purchases, payments, bad debt, ledgers, reports, BS dates: [details/finance/ledger-sales-purchases-payments.md](details/finance/ledger-sales-purchases-payments.md)
- Inventory, restaurant, procurement news, HR/payroll modules: [details/modules/inventory-restaurant-procurement-hr.md](details/modules/inventory-restaurant-procurement-hr.md)
- Blade UI, auth screens, navigation, form behavior, frontend assets: [details/ui/ui-auth-navigation.md](details/ui/ui-auth-navigation.md)

## Source Probes
- Routes and middleware: `rg -n "Route::|middleware|tenant_feature|super-admin" routes app/Http/Middleware`
- Domain services: `rg -n "class .*Service|DB::transaction|LedgerService|TenantFeatureService" app/Services`
- Data model changes: `rg -n "Schema::|tenant_id|foreignId|enum" database/migrations`
- Workflow tests: `rg -n "function test_|route\\(" tests/Feature`

If two detail files seem relevant, load the one with the invariant most likely to break, then use `rg` for the rest.
