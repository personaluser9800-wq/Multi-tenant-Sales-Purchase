<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Item;
use App\Models\Ledger;
use App\Models\Party;
use App\Models\Payment;
use App\Models\Purchase;
use App\Models\RestaurantCustomer;
use App\Models\RestaurantOrder;
use App\Models\RestaurantTable;
use App\Models\Sale;
use App\Services\LedgerService;
use App\Services\RestaurantCustomerService;
use App\Services\TenantFeatureService;
use Illuminate\Contracts\View\View;

class DashboardController extends Controller
{
    public function __invoke(TenantFeatureService $features): View
    {
        app(LedgerService::class)->ensureCompatibilitySchema();

        $user = auth()->user();
        $canLedgerReports = $features->tenantHasModule($user, 'ledger_reports');
        $canMasterData = $features->tenantHasModule($user, 'master_data');
        $canInventory = $features->tenantHasModule($user, 'inventory');
        $canHrPayroll = $features->tenantHasModule($user, 'hr_payroll');
        $canSales = $features->tenantHasModule($user, 'sales');
        $canPurchases = $features->tenantHasModule($user, 'purchases');
        $canPayments = $features->tenantHasModule($user, 'payments');
        $canRestaurant = $features->tenantHasModule($user, 'restaurant');

        $partyBalances = collect();
        $accounts = collect();
        $restaurantCustomers = collect();
        $restaurantItems = collect();
        $defaultRestaurantCustomerId = null;

        if ($canLedgerReports) {
            $parties = Party::query()
                ->whereDoesntHave('employees')
                ->get(['id']);
            $partyLedgerBalances = Ledger::query()
                ->whereNotNull('party_id')
                ->selectRaw('party_id, COALESCE(SUM(dr_amount) - SUM(cr_amount), 0) as balance')
                ->groupBy('party_id')
                ->pluck('balance', 'party_id');

            $partyBalances = $parties->map(function (Party $party) use ($partyLedgerBalances) {
                return (float) ($partyLedgerBalances[$party->id] ?? 0);
            });

            $accounts = Account::query()
                ->orderBy('name')
                ->get();

            $accountLedgerBalances = Ledger::query()
                ->whereNotNull('account_id')
                ->selectRaw('account_id, COALESCE(SUM(dr_amount) - SUM(cr_amount), 0) as balance')
                ->groupBy('account_id')
                ->pluck('balance', 'account_id');

            $accounts->each(function (Account $account) use ($accountLedgerBalances): void {
                $account->balance = (float) ($accountLedgerBalances[$account->id] ?? 0);
            });
        }

        if ($canRestaurant) {
            $defaultRestaurantCustomer = app(RestaurantCustomerService::class)->ensureWalkInCustomer((int) $user->tenant_id);
            $defaultRestaurantCustomerId = $defaultRestaurantCustomer->id;
            $restaurantCustomers = RestaurantCustomer::query()
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get(['id', 'name', 'code', 'is_default']);
            $restaurantItems = Item::query()
                ->orderBy('name')
                ->get(['id', 'name', 'rate']);
        }

        return view('dashboard', [
            'enabledModules' => $features->enabledModulesForTenant($user),
            'canLedgerReports' => $canLedgerReports,
            'canMasterData' => $canMasterData,
            'canInventory' => $canInventory,
            'canHrPayroll' => $canHrPayroll,
            'canSales' => $canSales,
            'canPurchases' => $canPurchases,
            'canPayments' => $canPayments,
            'canRestaurant' => $canRestaurant,
            'totalReceivable' => (float) $partyBalances->filter(fn ($balance) => $balance > 0)->sum(),
            'totalPayable' => abs((float) $partyBalances->filter(fn ($balance) => $balance < 0)->sum()),
            'accounts' => $accounts,
            'openRestaurantTables' => $canRestaurant
                ? RestaurantTable::query()->where('status', RestaurantTable::STATUS_OCCUPIED)->count()
                : 0,
            'activeKitchenOrders' => $canRestaurant
                ? RestaurantOrder::query()
                    ->whereNotIn('status', [RestaurantOrder::STATUS_CANCELLED, RestaurantOrder::STATUS_PROCESSED])
                    ->count()
                : 0,
            'restaurantCustomers' => $restaurantCustomers,
            'restaurantItems' => $restaurantItems,
            'defaultRestaurantCustomerId' => $defaultRestaurantCustomerId,
            'recentSales' => $canSales
                ? Sale::query()->with('party')->where('status', Sale::STATUS_ACTIVE)->orderByDesc('date')->orderByDesc('id')->limit(5)->get()
                : collect(),
            'recentPurchases' => $canPurchases
                ? Purchase::query()->with('party')->where('status', Purchase::STATUS_ACTIVE)->orderByDesc('date')->orderByDesc('id')->limit(5)->get()
                : collect(),
            'recentPayments' => ($canPayments && $canLedgerReports)
                ? Payment::query()->with(['party', 'account'])->orderByDesc('date')->orderByDesc('id')->limit(5)->get()
                : collect(),
        ]);
    }
}
