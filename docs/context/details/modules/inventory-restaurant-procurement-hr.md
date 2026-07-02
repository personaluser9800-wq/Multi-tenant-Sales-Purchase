# Inventory, Restaurant, Procurement, HR

Load for optional modules outside core sales/purchase/payment flows.

## Key Files
- Inventory: `app/Models/Item.php`, `ItemLedger.php`, `app/Http/Controllers/ItemController.php`, `resources/views/items/`
- Restaurant: `app/Services/RestaurantService.php`, `RestaurantCustomerService.php`, restaurant controllers/models/views
- Procurement: `config/procurement-sources.php`, `app/Services/Procurement/`, `app/Console/Commands/ScrapeProcurementCommand.php`
- Procurement API: `routes/api.php`, `app/Http/Middleware/EnsureProcurementIngestAuthorized.php`, `app/Http/Controllers/Api/ProcurementUpdateController.php`
- HR/payroll: employee models/controllers/requests/views, `PayrollSetting`, `EmployeeSalary`
- Tests: `RestaurantModuleTest.php`, `ProcurementScraperTest.php`, `ProcurementNewsModuleTest.php`, `MasterDataManagementTest.php`, `EmployeeSalaryIndexFilterTest.php`

## Invariants
- Module access is feature-gated. Restaurant depends on inventory and master data; procurement has no tenant module dependency beyond its feature gate.
- Inventory item changes may affect item ledger and stock reports; do not edit only cached quantities when movement rows are the source.
- Quick expense is a purchase-side flow with expense line items and category validation.
- Restaurant table/customer checkout creates sales through `SaleService`; orders link back to the sale and table status must be resynced.
- Restaurant orders can belong to a table or customer; preserve tenant ownership and status transitions.
- Procurement scraping uses configured municipal sources, parser/detail extractor services, and an artisan command scheduled from `routes/console.php`.
- Procurement ingest API is separately authorized by middleware; keep request validation in `StoreProcurementUpdatesRequest`.
- HR/payroll links employees to parties and salary payments to accounts/payments; preserve tenant scope and salary month/date filters.

## Change Checklist
- For module routes, update feature middleware, navigation visibility, and tests.
- For procurement parsing, use fixtures in `tests/Fixtures/Procurement/` before live sites.
- For restaurant billing, test both table and customer checkout paths.
- For HR/payroll, test tenant isolation and filter defaults.

Start with `rg -n "restaurant|procurement|Employee|ItemLedger|quick-expense|tenant_feature" app routes config tests`.
