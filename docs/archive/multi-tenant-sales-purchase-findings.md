# Multi-tenant-sales-purchase: Problems and Findings

Repository reviewed: `/home/cms/Multi-tenant-Sales-Purchase`

Created reviewer skill: `/home/cms/.hermes/skills/software-development/multi-tenant-sales-purchase-reviewer/SKILL.md`

Important limitation: the Laravel app could not be runtime-verified because `vendor/` is missing. `php artisan route:list --compact` failed because `vendor/autoload.php` was not found. Findings below are source-based.

---

## Executive verdict

- Architecture score: **5 / 10**
- Tenant isolation verdict: **RISKY**
- Security verdict: **HIGH RISK** for a multi-tenant app

This project has useful Laravel structure and meaningful feature tests, but it has several unacceptable risks for a multi-tenant sales/purchase system: silent first-tenant fallback, public tenant payment-proof uploads, runtime schema mutation in a service, bloated controllers/services, hidden stock side effects, and inconsistent cancellation/accounting semantics.

---

## Highest-priority problems

| # | Problem | Evidence | Risk | Recommended fix |
|---|---|---|---|---|
| 1 | Tenant-owned records can silently fall back to the first tenant | `app/Models/Concerns/BelongsToTenant.php` uses `TenantContext::id() ?? Tenant::query()->value('id')`; `app/Models/User.php` does similar fallback | This can corrupt or leak tenant data from CLI, jobs, seeders, tests, or accidental context-less writes | Remove fallback. Require explicit tenant context or explicit `tenant_id`. Add regression tests. |
| 2 | Tenant payment proofs are stored publicly | `app/Http/Controllers/TenantBillingController.php` stores proof files with `store('tenant-payment-proofs', 'public')` | Payment evidence can be exposed by URL/path leakage. This is weak tenant privacy | Store proof files on private disk under tenant-specific path and serve through authorized controller only. |
| 3 | Runtime schema/backfill logic lives in application service | `app/Services/LedgerService.php::ensureCompatibilitySchema()` mutates schema/backfills during app runtime | Request path can unexpectedly alter schema/data. This is bad architecture and hard to reason about | Move schema changes/backfills to migrations or artisan commands. Keep services for domain writes only. |
| 4 | Sales cancellation logic is split and inconsistent | `SaleService::delete()` creates reversal ledger rows; `SaleController::destroy()` removes ledger/payment/item-ledger rows and marks status cancelled | Future agents will fix one path and leave the other broken. Accounting semantics are unclear | Centralize cancellation in `SaleService::cancel()`. Pick append-only reversal or controlled deletion. |
| 5 | Purchase cancellation has the same split | `PurchaseService::delete()` vs `PurchaseController::destroy()` | Same accounting and maintenance risk as sales | Centralize in `PurchaseService::cancel()`. |
| 6 | Stock side effects are hidden in an observer | `app/Observers/BillLineItemObserver.php` creates item ledger rows and updates item qty/cache/cost price when a bill line is created | Agents changing sales/purchases may not realize stock changes happen elsewhere | Move stock writes to explicit stock service or document/test this invariant aggressively. |
| 7 | Stock report uses ledger `created_at`, not business date | `ReportController::stockLedgerFifo()` filters `item_ledgers.created_at`, while sales/purchases use BS integer `date` | Historical bills entered today appear as today’s stock movement. That is a reporting correctness bug | Add business date to `item_ledgers`, write it from sale/purchase date, and report on it. |
| 8 | `LedgerService.php` is too large and overpowered | 931-line service; handles ledger writes, schema compatibility, backfills, stock sync, reference text | One file controls too many critical behaviors. Any change is risky | Split into `LedgerWriter`, `LedgerReferenceResolver`, `LedgerBackfillCommand`, and `StockLedgerService`. |
| 9 | `ReportController.php` is too large | 965-line controller with report queries, grouping, FIFO algorithm, presentation prep | Poor separation; high risk of performance bugs and accidental behavior changes | Extract per-report query/build services. |
| 10 | Public critical super-admin actions lack audit trail | Password reset, module assignment, payment approval/rejection found; no audit log found | No accountability for access-changing/billing actions | Add audit logs for super-admin password reset, module changes, tenant block/unblock, payment approval/rejection. |

---

## Project map

- Framework: Laravel 11, PHP `^8.2`
- Frontend: Blade + Vite/Tailwind-style assets
- Web routes: `routes/web.php`
- API routes: `routes/api.php`
- Scheduled tasks: `routes/console.php`
- Main app code: `app/`
- Migrations: `database/migrations/`
- Views: `resources/views/`
- Feature tests: `tests/Feature/`
- Agent docs: `AGENTS.md`, `docs/context/*`

Important counts from inspection:

- Tracked files: 362
- PHP files: 306
- Blade files: 73
- Feature tests: 29
- Controllers: 28
- Middleware: 6
- Requests: 31
- Models: 32
- Services: 17
- Policies: 13
- Migrations: 47

---

## Main modules found

| Module | Main files |
|---|---|
| Tenancy | `TenantContext.php`, `BelongsToTenant.php`, `EnsureTenantContext.php`, `Tenant.php`, tenant migration |
| Auth/register/login | `Auth/RegisterController.php`, `Auth/LoginController.php`, `RegisterRequest.php`, `LoginRequest.php` |
| Super admin | `routes/web.php` `/super-admin`, `SuperAdmin/*`, `SuperAdmin.php` |
| Feature gates | `config/tenant-features.php`, `TenantFeatureService.php`, `EnsureTenantFeatureEnabled.php` |
| Billing/subscription | `TenantBillingController.php`, `SubscriptionBillingService.php`, platform billing migrations |
| Sales | `SaleController.php`, `SaleService.php`, `StoreSaleRequest.php`, `Sale.php`, sales views/tests |
| Purchases | `PurchaseController.php`, `PurchaseService.php`, `StorePurchaseRequest.php`, purchase views/tests |
| Quick expenses | `QuickExpenseController.php`, `StoreQuickExpenseRequest.php`, quick expense tests |
| Payments/mass payments | `PaymentController.php`, `PaymentService.php`, payment requests/views/tests |
| Ledger | `LedgerService.php`, `Ledger.php`, `ledger` migrations/tests |
| Bad debt | `BadDebtController.php`, `BadDebtService.php`, bad debt models/tests |
| Inventory/stock | `ItemController.php`, `Item.php`, `ItemLedger.php`, `BillLineItemObserver.php` |
| Parties/accounts | `PartyController.php`, `AccountController.php`, `Party.php`, `Account.php` |
| Expense categories | `ExpenseCategoryController.php`, `ExpenseCategory.php` |
| Reports | `ReportController.php`, report views/tests |
| Restaurant | restaurant controllers/services/models/views/tests |
| Procurement | `routes/api.php`, `routes/console.php`, procurement services, scraper tests/fixtures |
| HR/payroll | `EmployeeController.php`, `EmployeeSalaryController.php`, `PayrollSetting.php`, salary tests |

---

## Tenant isolation findings

Verdict: **RISKY**

What is implemented:

- Tenant identity comes from authenticated `users.tenant_id`.
- `EnsureTenantContext` sets `TenantContext` for tenant routes.
- Tenant-owned models mostly use `BelongsToTenant`.
- Many validations use tenant-aware `Rule::exists(...)->where('tenant_id', $tenantId)`.
- Route model binding plus global scopes likely blocks many cross-tenant IDOR paths.
- Tests exist: `TenantRouteIsolationTest.php`, `PolicyAuthorizationTest.php`.

What is bad:

- `BelongsToTenant` falls back to the first tenant when no context exists.
- `User` also falls back to the first tenant on create.
- Tenant migration initially makes `tenant_id` nullable.
- Raw `DB::table()` queries bypass model scopes and must be manually checked.
- Payment proof uploads are not tenant-private.

Fix first: remove first-tenant fallback and add tests proving context-less tenant-owned writes fail.

---

## Security findings

Verdict: **HIGH RISK**

Critical/high issues:

1. First-tenant fallback can cause cross-tenant data corruption.
2. Tenant payment proof files are publicly stored.
3. `$guarded = []` appears on important tenant-owned models. It is not instantly exploitable everywhere, but it makes future sloppy controllers dangerous.
4. No audit logs found for super-admin critical actions.
5. Runtime schema mutation in `LedgerService` is operationally unsafe.

Medium issues:

- Static bearer token protects procurement ingest API. Fine for internal use, weak if exposed broadly.
- Phone is cast to integer in `User`, which can mangle leading zeros/non-standard phone values.
- No email verification found.

---

## Architecture findings

Architecture score: **5 / 10**

What is acceptable:

- Laravel structure is recognizable.
- Feature gating is reasonably centralized.
- Feature tests are meaningful.
- Context docs in `docs/context` are actually useful.

What is poor:

- `LedgerService` is a god service.
- `ReportController` and `PaymentController` are too large.
- Runtime schema/backfill logic does not belong in a normal service.
- Stock writes are hidden in an observer.
- Sales/purchase cancellation has inconsistent paths.
- Huge Blade files are hostile to future agents.

---

## Dangerous files future agents must inspect carefully

| File | Why dangerous |
|---|---|
| `app/Models/Concerns/BelongsToTenant.php` | Central tenant scoping and dangerous first-tenant fallback |
| `app/Models/User.php` | User tenant fallback and auth identity |
| `app/Services/LedgerService.php` | Financial correctness, schema mutation, stock sync, reference text |
| `app/Observers/BillLineItemObserver.php` | Hidden stock movement side effects |
| `app/Services/SaleService.php` | Sales, ledger, payments, stock, restaurant linkage |
| `app/Services/PurchaseService.php` | Purchases, expenses, stock, ledger, payments |
| `app/Services/PaymentService.php` | Payment and ledger integrity |
| `app/Http/Controllers/SaleController.php` | Conflicting cancellation behavior |
| `app/Http/Controllers/PurchaseController.php` | Conflicting cancellation behavior |
| `app/Http/Controllers/PaymentController.php` | Large and overloaded |
| `app/Http/Controllers/ReportController.php` | Large and overloaded |
| `app/Http/Controllers/TenantBillingController.php` | Public payment proof upload |
| `resources/views/restaurant/index.blade.php` | Huge UI file; fragile |
| `resources/views/sales/create.blade.php` | Large interactive billing form |
| `resources/views/purchases/create.blade.php` | Large interactive purchase/expense form |

---

## Missing or weak tests

Add tests for:

1. Tenant-owned model creation without tenant context must fail.
2. `User::create()` without explicit tenant/context must fail except controlled registration flow.
3. Tenant payment proofs are private and cannot be accessed by another tenant.
4. Stock reports use business date, not `created_at`.
5. Concurrent subscription invoice number generation.
6. Unit-level `LedgerService` behavior, or split service tests after refactor.
7. Audit logs for super-admin password reset, module assignment, tenant block/unblock, payment approval/rejection.
8. Browser-level tests for massive restaurant/sales/purchase interactive views.

---

## Recommended roadmap

### Priority 0: Stop tenant corruption risk

- Remove first-tenant fallback from `BelongsToTenant` and `User`.
- Make tenant-owned writes fail loudly without context or explicit tenant id.
- Make tenant IDs non-null after backfill where possible.

### Priority 1: Fix privacy/security basics

- Move payment proofs to private tenant-specific storage.
- Add authorized download route.
- Add audit logs for super-admin critical actions.

### Priority 2: Fix financial consistency

- Centralize sale cancellation.
- Centralize purchase cancellation.
- Decide whether ledger/item ledger are append-only or mutable. Stop mixing both semantics.

### Priority 3: Split bloated code

- Split `LedgerService`.
- Split `ReportController`.
- Split `PaymentController`.
- Extract category tree and reference text resolvers.

### Priority 4: Fix stock reporting

- Add business date to `item_ledgers`.
- Write stock movement date from sale/purchase date.
- Update FIFO report filters.

### Priority 5: Make UI maintainable

- Split huge restaurant, sales, and purchase Blade files into components/partials.

---

## Bottom line

This app is not hopeless, but it is not safe enough for careless feature work. The tenant fallback and public proof upload are the first things to fix. After that, the financial architecture needs cleanup before more sales/purchase/payment/reporting features are piled on top.
