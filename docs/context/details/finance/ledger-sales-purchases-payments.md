# Ledger, Sales, Purchases, Payments

Load for billing documents, payments, bad debt, balances, reports, stock movement, or date handling.

## Key Files
- `app/Services/SaleService.php`
- `app/Services/PurchaseService.php`
- `app/Services/PaymentService.php`
- `app/Services/LedgerService.php`
- `app/Services/SaleBalanceService.php`
- `app/Services/BadDebtService.php`
- `app/Models/Sale.php`, `Purchase.php`, `Payment.php`, `Ledger.php`, `BillLineItem.php`, `ItemLedger.php`
- `app/Http/Requests/StoreBillRequest.php`, `StoreSaleRequest.php`, `StorePurchaseRequest.php`, `StorePaymentRequest.php`
- `app/Http/Controllers/SaleController.php`, `PurchaseController.php`, `PaymentController.php`, `ReportController.php`
- `database/migrations/*ledger*`, `*bill_line_items*`, `*payments*`, `*business_dates*`, `*bad_debt*`
- `tests/Feature/LedgerFlowsTest.php`, `SalesPurchaseReportTest.php`, `PaymentSearchTest.php`, `BadDebtFeatureTest.php`

## Invariants
- Financial writes go through services and database transactions; avoid controller-only balance mutations.
- `SaleService`, `PurchaseService`, and `PaymentService` call `LedgerService` to record or reverse entries.
- `bill_line_items` is the shared line table for sales and purchases; old sale/purchase item tables are legacy migration history.
- Ledger rows are the balance source for parties/accounts. Reverse existing rows before cancel/delete/rewrite.
- Payments can be linked to a sale, linked to a purchase, or standalone; preserve the sale/purchase XOR rule.
- Payment writes must keep party/account relations tenant-scoped.
- Opening balances sync to single ledger rows for parties and accounts.
- Bad debt writes allocation/recovery records and related ledger/payment rows; do not update only one side.
- `date` columns store BS business dates as integers on sales, purchases, payments, ledger, parties, and accounts.
- Reports should filter by tenant and BS date; list filters default to current BS date where existing tests cover it.
- Item stock movement is tracked through `item_ledgers`; sale/purchase deletes need matching reversal behavior.

## Change Checklist
- Search all callers before changing service behavior: `rg -n "SaleService|PurchaseService|PaymentService|LedgerService" app tests`.
- Update feature tests for every changed financial side effect.
- For schema changes, verify tenant indexes and backfills in migrations.
- For UI form changes, keep request normalization and validation in FormRequest classes.
