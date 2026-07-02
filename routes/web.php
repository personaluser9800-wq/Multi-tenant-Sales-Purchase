<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BadDebtController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EmployeeSalaryController;
use App\Http\Controllers\ExpenseCategoryController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\PartyController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PrivacyPolicyController;
use App\Http\Controllers\ProcurementController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\QuickExpenseController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RestaurantController;
use App\Http\Controllers\RestaurantCustomerController;
use App\Http\Controllers\RestaurantKitchenController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SuperAdmin\Auth\LoginController as SuperAdminLoginController;
use App\Http\Controllers\SuperAdmin\BillingSettingsController as SuperAdminBillingSettingsController;
use App\Http\Controllers\SuperAdmin\DashboardController as SuperAdminDashboardController;
use App\Http\Controllers\SuperAdmin\TenantController as SuperAdminTenantController;
use App\Http\Controllers\TenantBillingController;
use Illuminate\Support\Facades\Route;

Route::get('/privacy-policy', PrivacyPolicyController::class)->name('privacy-policy');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');

    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->name('register.store');
});

Route::prefix('super-admin')->name('super-admin.')->group(function () {
    Route::middleware('guest:super_admin')->group(function () {
        Route::get('/login', [SuperAdminLoginController::class, 'create'])->name('login');
        Route::post('/login', [SuperAdminLoginController::class, 'store'])->name('login.store');
    });

    Route::middleware('super_admin')->group(function () {
        Route::post('/logout', [SuperAdminLoginController::class, 'destroy'])->name('logout');
        Route::get('/dashboard', SuperAdminDashboardController::class)->name('dashboard');
        Route::get('/billing', [SuperAdminBillingSettingsController::class, 'index'])->name('billing.index');
        Route::patch('/billing/pricing', [SuperAdminBillingSettingsController::class, 'updatePricing'])->name('billing.pricing.update');
        Route::post('/billing/payment-methods', [SuperAdminBillingSettingsController::class, 'storePaymentMethod'])->name('billing.payment-methods.store');
        Route::patch('/billing/payment-methods/{platformPaymentMethod}', [SuperAdminBillingSettingsController::class, 'updatePaymentMethod'])->name('billing.payment-methods.update');
        Route::get('/tenants', [SuperAdminTenantController::class, 'index'])->name('tenants.index');
        Route::get('/tenants/{tenant}/edit', [SuperAdminTenantController::class, 'edit'])->name('tenants.edit');
        Route::patch('/tenants/{tenant}', [SuperAdminTenantController::class, 'update'])->name('tenants.update');
        Route::patch('/tenants/{tenant}/subscription', [SuperAdminTenantController::class, 'updateSubscription'])->name('tenants.subscription.update');
        Route::patch('/tenants/{tenant}/password', [SuperAdminTenantController::class, 'resetPassword'])->name('tenants.password.update');
        Route::post('/tenants/{tenant}/block', [SuperAdminTenantController::class, 'block'])->name('tenants.block');
        Route::post('/tenants/{tenant}/unblock', [SuperAdminTenantController::class, 'unblock'])->name('tenants.unblock');
        Route::get('/tenants/{tenant}/payment-submissions/{paymentSubmission}/proof', [SuperAdminTenantController::class, 'downloadPaymentProof'])->name('tenants.payment-submissions.proof');
        Route::post('/tenants/{tenant}/payment-submissions/{paymentSubmission}/approve', [SuperAdminTenantController::class, 'approvePayment'])->name('tenants.payment-submissions.approve');
        Route::post('/tenants/{tenant}/payment-submissions/{paymentSubmission}/reject', [SuperAdminTenantController::class, 'rejectPayment'])->name('tenants.payment-submissions.reject');
    });
});

Route::middleware(['auth', 'tenant'])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::prefix('billing')->name('billing.')->group(function () {
        Route::get('/', [TenantBillingController::class, 'index'])->name('index');
        Route::post('/invoices', [TenantBillingController::class, 'storeInvoice'])->name('invoices.store');
        Route::post('/invoices/{invoice}/payments', [TenantBillingController::class, 'submitPayment'])->name('payments.store');
        Route::get('/payments/{paymentSubmission}/proof', [TenantBillingController::class, 'downloadProof'])->name('payments.proof');
    });
});

Route::middleware(['auth', 'tenant', 'tenant_subscription'])->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('/settings', [SettingsController::class, 'index'])
        ->middleware(['admin', 'tenant_feature:master_data,inventory,hr_payroll'])
        ->name('settings.index');
    Route::patch('/settings/payroll', [SettingsController::class, 'updatePayroll'])
        ->middleware(['admin', 'tenant_feature:hr_payroll'])
        ->name('settings.payroll.update');
    Route::post('/settings/users', [SettingsController::class, 'storeUser'])
        ->middleware(['admin', 'tenant_feature:hr_payroll'])
        ->name('settings.users.store');
    Route::patch('/settings/users/{user}', [SettingsController::class, 'updateUser'])
        ->middleware(['admin', 'tenant_feature:hr_payroll'])
        ->name('settings.users.update');
    Route::delete('/settings/users/{user}', [SettingsController::class, 'destroyUser'])
        ->middleware(['admin', 'tenant_feature:hr_payroll'])
        ->name('settings.users.destroy');

    Route::resource('parties', PartyController::class)
        ->middleware('tenant_feature:master_data')
        ->only(['index', 'store', 'show']);
    Route::delete('parties/{party}', [PartyController::class, 'destroy'])
        ->middleware(['admin', 'tenant_feature:master_data'])
        ->name('parties.destroy');
    Route::get('parties/{party}/ledger', [PartyController::class, 'ledgerStatement'])
        ->middleware('tenant_feature:ledger_reports')
        ->name('parties.ledger');
    Route::post('parties/{party}/bad-debts', [BadDebtController::class, 'store'])
        ->middleware('tenant_feature:ledger_reports')
        ->name('parties.bad-debts.store');
    Route::post('parties/{party}/bad-debts/{badDebt}/recoveries', [BadDebtController::class, 'storeRecovery'])
        ->middleware('tenant_feature:ledger_reports')
        ->name('parties.bad-debts.recoveries.store');
    Route::patch('parties/{party}/opening-balance', [PartyController::class, 'updateOpeningBalance'])
        ->middleware('tenant_feature:master_data')
        ->name('parties.opening-balance.update');

    Route::resource('accounts', AccountController::class)
        ->middleware('tenant_feature:master_data')
        ->only(['index', 'create', 'store', 'show', 'edit', 'update', 'destroy']);
    Route::get('accounts/{account}/ledger', [AccountController::class, 'ledgerStatement'])
        ->middleware('tenant_feature:ledger_reports')
        ->name('accounts.ledger');
    Route::patch('accounts/{account}/opening-balance', [AccountController::class, 'updateOpeningBalance'])
        ->middleware('tenant_feature:master_data')
        ->name('accounts.opening-balance.update');

    Route::resource('items', ItemController::class)
        ->middleware('tenant_feature:inventory')
        ->only(['index', 'store', 'edit', 'update', 'destroy']);
    Route::resource('expense-categories', ExpenseCategoryController::class)
        ->middleware('tenant_feature:master_data')
        ->only(['index', 'store', 'edit', 'update', 'destroy']);
    Route::get('expense-categories/tree', [ExpenseCategoryController::class, 'getCategoryTree'])
        ->middleware('tenant_feature:master_data')
        ->name('expense-categories.tree');

    Route::resource('employees', EmployeeController::class)
        ->middleware('tenant_feature:hr_payroll')
        ->only(['index', 'create', 'store', 'show', 'edit', 'update']);

    Route::resource('sales', SaleController::class)
        ->middleware('tenant_feature:sales')
        ->only(['index', 'create', 'store', 'show']);
    Route::delete('sales/{sale}', [SaleController::class, 'destroy'])
        ->middleware(['admin', 'tenant_feature:sales'])
        ->name('sales.destroy');

    Route::get('/procurement', [ProcurementController::class, 'index'])
        ->middleware('tenant_feature:procurement_news')
        ->name('procurement.index');

    Route::prefix('restaurant')->name('restaurant.')->middleware('tenant_feature:restaurant')->group(function () {
        Route::get('/', [RestaurantController::class, 'index'])->name('index');
        Route::get('/customers', [RestaurantCustomerController::class, 'index'])->name('customers.index');
        Route::post('/customers', [RestaurantCustomerController::class, 'store'])->name('customers.store');
        Route::patch('/customers/{restaurantCustomer}', [RestaurantCustomerController::class, 'update'])->name('customers.update');
        Route::delete('/customers/{restaurantCustomer}', [RestaurantCustomerController::class, 'destroy'])->name('customers.destroy');
        Route::post('/customers/{restaurantCustomer}/orders', [RestaurantCustomerController::class, 'storeOrder'])->name('customers.orders.store');
        Route::post('/customers/{restaurantCustomer}/bill', [RestaurantCustomerController::class, 'processBill'])->name('customers.bill.store');
        Route::get('/tables', [RestaurantController::class, 'tables'])->name('tables.index');
        Route::post('/tables', [RestaurantController::class, 'storeTable'])->name('tables.store');
        Route::patch('/tables/{restaurantTable}', [RestaurantController::class, 'updateTable'])->name('tables.update');
        Route::delete('/tables/{restaurantTable}', [RestaurantController::class, 'destroyTable'])->name('tables.destroy');
        Route::post('/tables/{restaurantTable}/orders', [RestaurantController::class, 'storeOrder'])->name('orders.store');
        Route::match(['post', 'patch'], '/orders/{restaurantOrder}/status', [RestaurantController::class, 'updateOrderStatus'])->name('orders.status.update');
        Route::post('/tables/{restaurantTable}/bill', [RestaurantController::class, 'processTableBill'])->name('tables.bill.store');
        Route::get('/kitchen', [RestaurantKitchenController::class, 'index'])->name('kitchen');
    });

    Route::get('purchases/quick-expense', [QuickExpenseController::class, 'create'])
        ->middleware('tenant_feature:purchases')
        ->name('quick-expenses.create');
    Route::post('purchases/quick-expense', [QuickExpenseController::class, 'store'])
        ->middleware('tenant_feature:purchases')
        ->name('quick-expenses.store');
    Route::resource('purchases', PurchaseController::class)
        ->middleware('tenant_feature:purchases')
        ->only(['index', 'create', 'store', 'show']);
    Route::delete('purchases/{purchase}', [PurchaseController::class, 'destroy'])
        ->middleware(['admin', 'tenant_feature:purchases'])
        ->name('purchases.destroy');

    Route::get('payments/search-sales', [PaymentController::class, 'searchSales'])
        ->middleware('tenant_feature:payments')
        ->name('payments.search-sales');
    Route::get('payments/search-purchases', [PaymentController::class, 'searchPurchases'])
        ->middleware('tenant_feature:payments')
        ->name('payments.search-purchases');
    Route::get('payments/party-balance', [PaymentController::class, 'partyBalance'])
        ->middleware('tenant_feature:payments')
        ->name('payments.party-balance');
    Route::get('payments/mass', [PaymentController::class, 'createMass'])
        ->middleware('tenant_feature:payments')
        ->name('payments.mass.create');
    Route::get('payments/mass/load', [PaymentController::class, 'loadMassRows'])
        ->middleware('tenant_feature:payments')
        ->name('payments.mass.load');
    Route::post('payments/mass/rows', [PaymentController::class, 'storeMassRow'])
        ->middleware('tenant_feature:payments')
        ->name('payments.mass.rows.store');
    Route::patch('payments/mass/rows/{payment}', [PaymentController::class, 'updateMassRow'])
        ->middleware('tenant_feature:payments')
        ->name('payments.mass.rows.update');
    Route::delete('payments/mass/rows/{payment}', [PaymentController::class, 'destroyMassRow'])
        ->middleware('tenant_feature:payments')
        ->name('payments.mass.rows.destroy');

    Route::resource('payments', PaymentController::class)
        ->middleware('tenant_feature:payments')
        ->only(['index', 'create', 'store', 'show']);
    Route::delete('payments/{payment}', [PaymentController::class, 'destroy'])
        ->middleware(['admin', 'tenant_feature:payments'])
        ->name('payments.destroy');
    Route::resource('employee-salaries', EmployeeSalaryController::class)
        ->middleware('tenant_feature:hr_payroll')
        ->only(['index', 'create', 'store', 'show']);
    Route::get('employee-salaries/{employeeSalary}/print', [EmployeeSalaryController::class, 'print'])
        ->middleware('tenant_feature:hr_payroll')
        ->name('employee-salaries.print');

    Route::get('reports/sales', [ReportController::class, 'salesReport'])
        ->middleware('tenant_feature:ledger_reports')
        ->name('reports.sales');
    Route::get('reports/purchases', [ReportController::class, 'purchaseReport'])
        ->middleware('tenant_feature:ledger_reports')
        ->name('reports.purchases');
    Route::get('reports/expenses', [ReportController::class, 'expenseReport'])
        ->middleware('tenant_feature:ledger_reports')
        ->name('reports.expenses');
    Route::get('reports/stock-ledger', [ReportController::class, 'stockLedgerFifo'])
        ->middleware('tenant_feature:inventory')
        ->name('reports.stock-ledger');
    Route::get('reports/cashbook', [ReportController::class, 'cashbook'])
        ->middleware('tenant_feature:ledger_reports')
        ->name('reports.cashbook');
    Route::get('reports/profit-loss', [ReportController::class, 'profitLoss'])
        ->middleware('tenant_feature:ledger_reports')
        ->name('reports.profit-loss');
});
