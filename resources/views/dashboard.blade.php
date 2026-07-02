@extends('layouts.app')

@section('content')
    <div class="dashboard-mobile-shell space-y-8">
        @if ($canLedgerReports)
            <div class="dashboard-summary-grid grid gap-4 sm:grid-cols-2 2xl:grid-cols-4">
                <div class="dashboard-stat-card rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <p class="dashboard-stat-label text-sm text-gray-500">Total Receivable</p>
                    <p class="dashboard-stat-value mt-2 font-mono text-2xl font-semibold text-green-600 sm:text-3xl">{{ number_format($totalReceivable, 2) }}</p>
                </div>
                <div class="dashboard-stat-card rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <p class="dashboard-stat-label text-sm text-gray-500">Total Payable</p>
                    <p class="dashboard-stat-value mt-2 font-mono text-2xl font-semibold text-red-500 sm:text-3xl">{{ number_format($totalPayable, 2) }}</p>
                </div>
                @foreach ($accounts as $account)
                    <div class="dashboard-stat-card rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                        <p class="dashboard-stat-label text-sm text-gray-500">{{ $account->name }} Balance</p>
                        <p class="dashboard-stat-value mt-2 font-mono text-2xl font-semibold sm:text-3xl {{ $account->balance >= 0 ? 'text-green-600' : 'text-red-500' }}">
                            {{ number_format(abs($account->balance), 2) }}
                        </p>
                    </div>
                @endforeach
            </div>
        @endif

        <div class="dashboard-primary-grid grid gap-6 xl:grid-cols-2">
            <section class="dashboard-panel rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <div class="dashboard-panel-head mb-4 flex items-center justify-between">
                    <div>
                        <p class="dashboard-panel-kicker text-xs font-semibold uppercase tracking-wide text-gray-400">Home Shortcuts</p>
                        <h2 class="dashboard-panel-title text-lg font-semibold text-gray-900">Quick Access</h2>
                    </div>
                </div>
                    @php
                        $quickLinks = collect([
                            $canMasterData ? ['label' => 'Parties', 'route' => 'parties.index', 'icon' => 'parties', 'hint' => 'Customers and suppliers'] : null,
                            $canMasterData ? ['label' => 'Accounts', 'route' => 'accounts.index', 'icon' => 'accounts', 'hint' => 'Cash and bank ledgers'] : null,
                            $canSales ? ['label' => 'Add Sale', 'route' => 'sales.create', 'icon' => 'sales', 'hint' => 'Start a new sales bill'] : null,
                            $canSales ? ['label' => 'Sales List', 'route' => 'sales.index', 'icon' => 'sales', 'hint' => 'Review saved sales bills'] : null,
                            ($canPurchases && $canPayments) ? ['label' => 'Quick Expense', 'route' => 'quick-expenses.create', 'icon' => 'expense-categories', 'hint' => 'Record a paid expense'] : null,
                            $canPurchases ? ['label' => 'Add Purchase', 'route' => 'purchases.create', 'icon' => 'purchases', 'hint' => 'Start a new purchase bill'] : null,
                            $canPurchases ? ['label' => 'Purchase List', 'route' => 'purchases.index', 'icon' => 'purchases', 'hint' => 'Review saved purchase bills'] : null,
                        ])->filter()->values();
                    @endphp
                <div class="dashboard-shortcut-grid grid gap-3 sm:grid-cols-2">
                    @foreach ($quickLinks as $link)
                        <a href="{{ route($link['route']) }}" class="dashboard-shortcut-card group flex items-center gap-3 rounded-lg border border-gray-200 px-4 py-3 transition hover:border-indigo-200 hover:bg-indigo-50/40">
                            <span class="dashboard-shortcut-icon quick-shortcut-icon inline-flex items-center justify-center rounded-lg bg-gray-100 text-gray-600 transition group-hover:bg-indigo-100 group-hover:text-indigo-700">
                                @include('partials.nav-icon', ['name' => $link['icon'], 'class' => 'h-4 w-4'])
                            </span>
                            <span class="min-w-0">
                                <span class="dashboard-shortcut-title block text-sm font-semibold text-gray-900">{{ $link['label'] }}</span>
                                <span class="dashboard-shortcut-hint block text-xs text-gray-500">{{ $link['hint'] }}</span>
                            </span>
                        </a>
                    @endforeach
                </div>
            </section>

            @if ($canRestaurant)
                <section class="dashboard-panel rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <div class="dashboard-panel-head mb-4 flex items-center justify-between">
                        <div>
                            <p class="dashboard-panel-kicker text-xs font-semibold uppercase tracking-wide text-gray-400">Live Floor</p>
                            <h2 class="dashboard-panel-title text-lg font-semibold text-gray-900">Restaurant</h2>
                        </div>
                    </div>
                    <div class="dashboard-metric-grid grid gap-3 sm:grid-cols-2">
                        <div class="dashboard-metric-tile rounded-lg border border-gray-200 px-4 py-3">
                            <p class="dashboard-metric-label text-xs font-semibold uppercase tracking-wide text-gray-500">Open Tables</p>
                            <p class="dashboard-metric-value mt-2 font-mono text-2xl font-semibold text-indigo-700">{{ $openRestaurantTables }}</p>
                        </div>
                        <div class="dashboard-metric-tile rounded-lg border border-gray-200 px-4 py-3">
                            <p class="dashboard-metric-label text-xs font-semibold uppercase tracking-wide text-gray-500">Active Kitchen Orders</p>
                            <p class="dashboard-metric-value mt-2 font-mono text-2xl font-semibold text-amber-600">{{ $activeKitchenOrders }}</p>
                        </div>
                    </div>
                    <div class="dashboard-shortcut-grid mt-4 grid gap-3 sm:grid-cols-2">
                        <button type="button" data-open-quick-restaurant-order class="dashboard-shortcut-card group flex items-center gap-3 rounded-lg border border-indigo-200 bg-indigo-50/50 px-4 py-3 text-left transition hover:border-indigo-300 hover:bg-indigo-50">
                            <span class="dashboard-shortcut-icon quick-shortcut-icon inline-flex items-center justify-center rounded-lg bg-indigo-100 text-indigo-700 transition">
                                @include('partials.nav-icon', ['name' => 'parties', 'class' => 'h-4 w-4'])
                            </span>
                            <span class="min-w-0">
                                <span class="dashboard-shortcut-title block text-sm font-semibold text-gray-900">Quick Customer Order</span>
                                <span class="dashboard-shortcut-hint block text-xs text-gray-500">Select or add a customer and send items to kitchen</span>
                            </span>
                        </button>
                        <a href="{{ route('restaurant.index') }}" class="dashboard-shortcut-card group flex items-center gap-3 rounded-lg border border-gray-200 px-4 py-3 transition hover:border-indigo-200 hover:bg-indigo-50/40">
                            <span class="dashboard-shortcut-icon quick-shortcut-icon inline-flex items-center justify-center rounded-lg bg-gray-100 text-gray-600 transition group-hover:bg-indigo-100 group-hover:text-indigo-700">
                                @include('partials.nav-icon', ['name' => 'restaurant', 'class' => 'h-4 w-4'])
                            </span>
                            <span class="min-w-0">
                                <span class="dashboard-shortcut-title block text-sm font-semibold text-gray-900">Restaurant</span>
                                <span class="dashboard-shortcut-hint block text-xs text-gray-500">Manage tables and dine-in orders</span>
                            </span>
                        </a>
                        <a href="{{ route('restaurant.kitchen') }}" class="dashboard-shortcut-card group flex items-center gap-3 rounded-lg border border-gray-200 px-4 py-3 transition hover:border-indigo-200 hover:bg-indigo-50/40">
                            <span class="dashboard-shortcut-icon quick-shortcut-icon inline-flex items-center justify-center rounded-lg bg-gray-100 text-gray-600 transition group-hover:bg-indigo-100 group-hover:text-indigo-700">
                                @include('partials.nav-icon', ['name' => 'kitchen', 'class' => 'h-4 w-4'])
                            </span>
                            <span class="min-w-0">
                                <span class="dashboard-shortcut-title block text-sm font-semibold text-gray-900">Kitchen</span>
                                <span class="dashboard-shortcut-hint block text-xs text-gray-500">Track and update kitchen order flow</span>
                            </span>
                        </a>
                        <a href="{{ route('restaurant.customers.index') }}" class="dashboard-shortcut-card group flex items-center gap-3 rounded-lg border border-gray-200 px-4 py-3 transition hover:border-indigo-200 hover:bg-indigo-50/40">
                            <span class="dashboard-shortcut-icon quick-shortcut-icon inline-flex items-center justify-center rounded-lg bg-gray-100 text-gray-600 transition group-hover:bg-indigo-100 group-hover:text-indigo-700">
                                @include('partials.nav-icon', ['name' => 'parties', 'class' => 'h-4 w-4'])
                            </span>
                            <span class="min-w-0">
                                <span class="dashboard-shortcut-title block text-sm font-semibold text-gray-900">Customers</span>
                                <span class="dashboard-shortcut-hint block text-xs text-gray-500">Manage restaurant customer labels</span>
                            </span>
                        </a>
                        <a href="{{ route('restaurant.tables.index') }}" class="dashboard-shortcut-card group flex items-center gap-3 rounded-lg border border-gray-200 px-4 py-3 transition hover:border-indigo-200 hover:bg-indigo-50/40">
                            <span class="dashboard-shortcut-icon quick-shortcut-icon inline-flex items-center justify-center rounded-lg bg-gray-100 text-gray-600 transition group-hover:bg-indigo-100 group-hover:text-indigo-700">
                                @include('partials.nav-icon', ['name' => 'restaurant', 'class' => 'h-4 w-4'])
                            </span>
                            <span class="min-w-0">
                                <span class="dashboard-shortcut-title block text-sm font-semibold text-gray-900">Manage Tables</span>
                                <span class="dashboard-shortcut-hint block text-xs text-gray-500">Create and maintain dine-in tables</span>
                            </span>
                        </a>
                    </div>
                </section>
            @endif

            @if ($canInventory || $canMasterData || $canRestaurant || ($canHrPayroll && auth()->user()?->isAdmin()))
                <section class="dashboard-panel rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <div class="dashboard-panel-head mb-4 flex items-center justify-between">
                    <div>
                        <p class="dashboard-panel-kicker text-xs font-semibold uppercase tracking-wide text-gray-400">Configuration</p>
                        <h2 class="dashboard-panel-title text-lg font-semibold text-gray-900">Settings</h2>
                    </div>
                </div>
                @php
                    $settingLinks = collect([
                        $canInventory ? ['label' => 'Items', 'route' => 'items.index', 'icon' => 'items', 'hint' => 'Manage stock and rates'] : null,
                        $canMasterData ? ['label' => 'Expense Categories', 'route' => 'expense-categories.index', 'icon' => 'expense-categories', 'hint' => 'Maintain expense hierarchy'] : null,
                        $canRestaurant ? ['label' => 'Restaurant Tables', 'route' => 'restaurant.tables.index', 'icon' => 'restaurant', 'hint' => 'Configure dine-in tables'] : null,
                    ])->filter()->values()->all();
                @endphp
                @if (auth()->user()?->isAdmin() && ($canInventory || $canMasterData || $canHrPayroll))
                    @php
                        $settingLinks[] = ['label' => 'System Settings', 'route' => 'settings.index', 'icon' => 'settings', 'hint' => 'Payroll and users'];
                    @endphp
                @endif
                <div class="dashboard-shortcut-grid grid gap-3 sm:grid-cols-2">
                    @foreach ($settingLinks as $link)
                        <a href="{{ route($link['route']) }}" class="dashboard-shortcut-card group flex items-center gap-3 rounded-lg border border-gray-200 px-4 py-3 transition hover:border-indigo-200 hover:bg-indigo-50/40">
                            <span class="dashboard-shortcut-icon quick-shortcut-icon inline-flex items-center justify-center rounded-lg bg-gray-100 text-gray-600 transition group-hover:bg-indigo-100 group-hover:text-indigo-700">
                                @include('partials.nav-icon', ['name' => $link['icon'], 'class' => 'h-4 w-4'])
                            </span>
                            <span class="min-w-0">
                                <span class="dashboard-shortcut-title block text-sm font-semibold text-gray-900">{{ $link['label'] }}</span>
                                <span class="dashboard-shortcut-hint block text-xs text-gray-500">{{ $link['hint'] }}</span>
                            </span>
                        </a>
                    @endforeach
                </div>
                </section>
            @endif

            @if ($canLedgerReports || $canInventory)
                <section class="dashboard-panel rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <div class="dashboard-panel-head mb-4 flex items-center justify-between">
                    <div>
                        <p class="dashboard-panel-kicker text-xs font-semibold uppercase tracking-wide text-gray-400">Analysis</p>
                        <h2 class="dashboard-panel-title text-lg font-semibold text-gray-900">Reports</h2>
                    </div>
                </div>
                @php
                    $reportLinks = collect([
                        $canLedgerReports ? ['label' => 'Sales Report', 'route' => 'reports.sales', 'icon' => 'sales', 'hint' => 'Date and party-wise sales view'] : null,
                        $canLedgerReports ? ['label' => 'Purchase Report', 'route' => 'reports.purchases', 'icon' => 'purchases', 'hint' => 'Vendor and expense breakdowns'] : null,
                        $canLedgerReports ? ['label' => 'Expense Report', 'route' => 'reports.expenses', 'icon' => 'expense-categories', 'hint' => 'Quick and purchase-entry expenses'] : null,
                        $canInventory ? ['label' => 'Stock FIFO', 'route' => 'reports.stock-ledger', 'icon' => 'items', 'hint' => 'FIFO movement and layer valuation'] : null,
                        $canLedgerReports ? ['label' => 'Cashbook', 'route' => 'reports.cashbook', 'icon' => 'cashbook', 'hint' => 'Cash account movement summary'] : null,
                        $canLedgerReports ? ['label' => 'Profit / Loss', 'route' => 'reports.profit-loss', 'icon' => 'profit-loss', 'hint' => 'Period profitability snapshot'] : null,
                    ])->filter()->values();
                @endphp
                <div class="dashboard-shortcut-grid grid gap-3 sm:grid-cols-2">
                    @foreach ($reportLinks as $link)
                        <a href="{{ route($link['route']) }}" class="dashboard-shortcut-card group flex items-center gap-3 rounded-lg border border-gray-200 px-4 py-3 transition hover:border-indigo-200 hover:bg-indigo-50/40">
                            <span class="dashboard-shortcut-icon quick-shortcut-icon inline-flex items-center justify-center rounded-lg bg-gray-100 text-gray-600 transition group-hover:bg-indigo-100 group-hover:text-indigo-700">
                                @include('partials.nav-icon', ['name' => $link['icon'], 'class' => 'h-4 w-4'])
                            </span>
                            <span class="min-w-0">
                                <span class="dashboard-shortcut-title block text-sm font-semibold text-gray-900">{{ $link['label'] }}</span>
                                <span class="dashboard-shortcut-hint block text-xs text-gray-500">{{ $link['hint'] }}</span>
                            </span>
                        </a>
                    @endforeach
                </div>
                </section>
            @endif
        </div>

        <div class="dashboard-secondary-grid grid gap-6 xl:grid-cols-3">
            @if ($canSales)
                <section class="dashboard-panel rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <div class="dashboard-panel-head mb-4 flex items-center justify-between">
                    <div>
                        <p class="dashboard-panel-kicker text-xs font-semibold uppercase tracking-wide text-gray-400">Activity</p>
                        <h2 class="dashboard-panel-title text-lg font-semibold text-gray-900">Recent Sales</h2>
                    </div>
                    <a href="{{ route('sales.index') }}" class="dashboard-panel-link text-sm text-indigo-600 hover:text-indigo-700">View all</a>
                </div>
                <div class="dashboard-activity-list space-y-3">
                    @forelse ($recentSales as $sale)
                        <a href="{{ route('sales.show', $sale) }}" class="dashboard-activity-item block rounded-lg border border-gray-200 px-4 py-3 hover:bg-gray-50">
                            <div class="dashboard-activity-row">
                                <span class="dashboard-activity-title dashboard-activity-primary font-medium">{{ $sale->party->name }}</span>
                                <span class="dashboard-activity-value dashboard-activity-secondary font-mono text-indigo-700">{{ number_format($sale->total, 2) }}</span>
                            </div>
                            <p class="dashboard-activity-meta mt-1 text-xs text-gray-500">{{ $sale->created_at->format('d M Y, h:i A') }}</p>
                        </a>
                    @empty
                        <p class="dashboard-empty-state text-sm text-gray-500">No sales yet.</p>
                    @endforelse
                </div>
                </section>
            @endif

            @if ($canPurchases)
                <section class="dashboard-panel rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <div class="dashboard-panel-head mb-4 flex items-center justify-between">
                    <div>
                        <p class="dashboard-panel-kicker text-xs font-semibold uppercase tracking-wide text-gray-400">Activity</p>
                        <h2 class="dashboard-panel-title text-lg font-semibold text-gray-900">Recent Purchases</h2>
                    </div>
                    <a href="{{ route('purchases.index') }}" class="dashboard-panel-link text-sm text-indigo-600 hover:text-indigo-700">View all</a>
                </div>
                <div class="dashboard-activity-list space-y-3">
                    @forelse ($recentPurchases as $purchase)
                        <a href="{{ route('purchases.show', $purchase) }}" class="dashboard-activity-item block rounded-lg border border-gray-200 px-4 py-3 hover:bg-gray-50">
                            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                                <span class="dashboard-activity-title font-medium">{{ $purchase->party->name }}</span>
                                <span class="dashboard-activity-value font-mono text-indigo-700">{{ number_format($purchase->total, 2) }}</span>
                            </div>
                            <p class="dashboard-activity-meta mt-1 text-xs text-gray-500">{{ $purchase->created_at->format('d M Y, h:i A') }}</p>
                        </a>
                    @empty
                        <p class="dashboard-empty-state text-sm text-gray-500">No purchases yet.</p>
                    @endforelse
                </div>
                </section>
            @endif

            @if ($canPayments && $canLedgerReports)
                <section class="dashboard-panel rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <div class="dashboard-panel-head mb-4 flex items-center justify-between">
                    <div>
                        <p class="dashboard-panel-kicker text-xs font-semibold uppercase tracking-wide text-gray-400">Activity</p>
                        <h2 class="dashboard-panel-title text-lg font-semibold text-gray-900">Recent Payments</h2>
                    </div>
                    <a href="{{ route('payments.index') }}" class="dashboard-panel-link text-sm text-indigo-600 hover:text-indigo-700">View all</a>
                </div>
                <div class="dashboard-activity-list space-y-3">
                    @forelse ($recentPayments as $payment)
                        <a href="{{ route('payments.show', $payment) }}" class="dashboard-activity-item block rounded-lg border border-gray-200 px-4 py-3 hover:bg-gray-50">
                            <div class="dashboard-activity-row">
                                <span class="dashboard-activity-title dashboard-activity-primary font-medium">{{ $payment->party->name }}</span>
                                <span class="dashboard-activity-badge dashboard-activity-secondary rounded-full px-2 py-1 text-xs font-medium {{ $payment->type === 'received' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' }}">
                                    {{ ucfirst($payment->type) }}
                                </span>
                            </div>
                            <div class="dashboard-activity-meta-row dashboard-activity-row mt-1 text-sm text-gray-500">
                                <span class="dashboard-activity-primary">{{ $payment->account->name }}</span>
                                <span class="dashboard-activity-value dashboard-activity-secondary font-mono text-gray-700">{{ number_format($payment->amount, 2) }}</span>
                            </div>
                        </a>
                    @empty
                        <p class="dashboard-empty-state text-sm text-gray-500">No payments yet.</p>
                    @endforelse
                </div>
                </section>
            @endif
        </div>
    </div>

    @if ($canRestaurant)
        <div id="dashboard-restaurant-order-modal" class="fixed inset-0 z-[1320] hidden overflow-hidden" data-dashboard-restaurant-order-modal aria-hidden="true">
            <div class="absolute inset-0 bg-gray-900/50" data-dashboard-restaurant-modal-close></div>
            <div class="relative flex h-full min-h-0 items-center justify-center p-3 sm:p-6">
                <div class="flex max-h-[calc(100dvh-1.5rem)] w-full max-w-xl flex-col overflow-hidden rounded-xl border border-gray-200 bg-white shadow-xl sm:max-h-[calc(100dvh-3rem)]">
                    <div class="flex shrink-0 items-start justify-between gap-4 border-b border-gray-200 px-5 py-4">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-gray-400">Restaurant</p>
                            <h2 class="mt-1 text-lg font-semibold text-gray-900">Quick Customer Order</h2>
                            <p class="mt-1 text-sm text-gray-500">Create a customer-only kitchen order without selecting a table.</p>
                        </div>
                        <button type="button" data-dashboard-restaurant-modal-close class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">Close</button>
                    </div>

                    <form id="dashboard-restaurant-order-form" class="flex min-h-0 flex-1 flex-col">
                        @csrf
                        <div class="min-h-0 flex-1 space-y-4 overflow-y-auto overscroll-contain p-5" data-dashboard-restaurant-modal-body>
                            <div id="dashboard-restaurant-order-errors" class="hidden rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700"></div>
                            <div id="dashboard-restaurant-order-success" class="hidden rounded-lg border border-green-200 bg-green-50 px-3 py-2 text-sm text-green-700"></div>

                            <div>
                                <div class="quick-access-label-row">
                                    <label for="dashboard-restaurant-customer" class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Customer</label>
                                    <button type="button" data-open-quick-restaurant-customer class="quick-access-trigger text-xs font-semibold text-indigo-600 hover:text-indigo-700">+ Quick Add</button>
                                </div>
                                <select id="dashboard-restaurant-customer" name="customer_id" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200" required>
                                    @foreach ($restaurantCustomers as $customer)
                                        <option value="{{ $customer->id }}" @selected((string) $defaultRestaurantCustomerId === (string) $customer->id)>
                                            {{ filled($customer->code) ? "{$customer->name} ({$customer->code})" : $customer->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div id="dashboard-restaurant-customer-quick-add" class="hidden rounded-lg border border-indigo-100 bg-indigo-50/50 p-3">
                                <label for="dashboard_restaurant_customer_name" class="block text-sm font-medium text-gray-700">Customer Name</label>
                                <div class="mt-2 flex flex-col gap-2 sm:flex-row">
                                    <input id="dashboard_restaurant_customer_name" type="text" maxlength="120" class="min-w-0 flex-1 rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200" placeholder="Customer name">
                                    <button id="dashboard-restaurant-customer-save" type="button" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Save</button>
                                </div>
                            </div>

                            <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_110px]">
                                <div>
                                    <div class="quick-access-label-row">
                                        <label for="dashboard-restaurant-item" class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Item</label>
                                        <button type="button" data-open-quick-item-entry data-item-select-id="dashboard-restaurant-item" class="quick-access-trigger text-xs font-semibold text-indigo-600 hover:text-indigo-700">+ Quick Add</button>
                                    </div>
                                    <select id="dashboard-restaurant-item" name="item_id" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200" required>
                                        <option value="">Select item</option>
                                        @foreach ($restaurantItems as $item)
                                            <option value="{{ $item->id }}">{{ $item->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label for="dashboard-restaurant-qty" class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Qty</label>
                                    <input id="dashboard-restaurant-qty" name="qty" type="number" step="0.0001" min="0.0001" value="1" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-right text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200" required>
                                </div>
                            </div>

                            <div>
                                <label for="dashboard-restaurant-note" class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Note</label>
                                <textarea id="dashboard-restaurant-note" name="notes" rows="2" maxlength="500" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200" placeholder="Optional kitchen note"></textarea>
                            </div>
                        </div>

                        <div class="flex shrink-0 flex-col-reverse gap-3 border-t border-gray-200 bg-white px-5 py-4 sm:flex-row sm:justify-end">
                            <button type="button" data-dashboard-restaurant-modal-close class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Cancel</button>
                            <button id="dashboard-restaurant-order-submit" type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Add Item</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        @push('scripts')
            <script>
                (() => {
                    function initializeDashboardRestaurantOrder() {
                        if (!window.jQuery || !window.jQuery.fn || !window.jQuery.fn.select2 || !window.axios) {
                            return;
                        }

                        const modal = document.getElementById('dashboard-restaurant-order-modal');
                        const form = document.getElementById('dashboard-restaurant-order-form');
                        const customerSelect = document.getElementById('dashboard-restaurant-customer');
                        const itemSelect = document.getElementById('dashboard-restaurant-item');
                        const qtyInput = document.getElementById('dashboard-restaurant-qty');
                        const noteInput = document.getElementById('dashboard-restaurant-note');
                        const errorsBox = document.getElementById('dashboard-restaurant-order-errors');
                        const successBox = document.getElementById('dashboard-restaurant-order-success');
                        const modalBody = modal?.querySelector('[data-dashboard-restaurant-modal-body]');
                        const quickAddBox = document.getElementById('dashboard-restaurant-customer-quick-add');
                        const quickAddName = document.getElementById('dashboard_restaurant_customer_name');
                        const quickAddSave = document.getElementById('dashboard-restaurant-customer-save');
                        const submitButton = document.getElementById('dashboard-restaurant-order-submit');
                        const orderUrlTemplate = @json(route('restaurant.customers.orders.store', ['restaurantCustomer' => '__CUSTOMER__']));
                        const customerStoreUrl = @json(route('restaurant.customers.store'));
                        const csrfToken = @json(csrf_token());

                        if (!modal || !form || !customerSelect || !itemSelect || !qtyInput || !errorsBox || !successBox) {
                            return;
                        }

                        function setOpen(isOpen) {
                            modal.classList.toggle('hidden', !isOpen);
                            modal.setAttribute('aria-hidden', isOpen ? 'false' : 'true');
                            document.body.classList.toggle('overflow-hidden', isOpen);
                            document.documentElement.classList.toggle('overflow-hidden', isOpen);

                            if (isOpen) {
                                modalBody?.scrollTo({ top: 0 });
                                window.setTimeout(() => window.jQuery(customerSelect).select2('open'), 0);
                            } else {
                                window.jQuery(customerSelect).select2('close');
                                window.jQuery(itemSelect).select2('close');
                            }
                        }

                        function clearMessages() {
                            errorsBox.classList.add('hidden');
                            successBox.classList.add('hidden');
                            errorsBox.textContent = '';
                            successBox.textContent = '';
                        }

                        function showError(message) {
                            errorsBox.textContent = message;
                            errorsBox.classList.remove('hidden');
                            successBox.classList.add('hidden');
                        }

                        function showSuccess(message) {
                            successBox.textContent = message;
                            successBox.classList.remove('hidden');
                            errorsBox.classList.add('hidden');
                        }

                        function customerLabel(customer) {
                            return customer.code ? `${customer.name} (${customer.code})` : customer.name;
                        }

                        function upsertCustomerOption(customer) {
                            const customerId = String(customer.id);
                            let option = Array.from(customerSelect.options).find((item) => item.value === customerId);

                            if (!option) {
                                option = new Option(customerLabel(customer), customerId, true, true);
                                customerSelect.add(option);
                            } else {
                                option.text = customerLabel(customer);
                                option.selected = true;
                            }

                            window.jQuery(customerSelect).val(customerId).trigger('change');
                        }

                        window.jQuery(customerSelect).select2({
                            width: '100%',
                            placeholder: 'Select customer',
                            dropdownParent: window.jQuery(modal),
                        });

                        window.jQuery(itemSelect).select2({
                            width: '100%',
                            placeholder: 'Select item',
                            dropdownParent: window.jQuery(modal),
                        });

                        document.addEventListener('click', (event) => {
                            if (event.target.closest('[data-open-quick-restaurant-order]')) {
                                event.preventDefault();
                                clearMessages();
                                setOpen(true);
                                return;
                            }

                            if (event.target.closest('[data-dashboard-restaurant-modal-close]')) {
                                event.preventDefault();
                                setOpen(false);
                                quickAddBox?.classList.add('hidden');
                            }

                            if (event.target.closest('[data-open-quick-restaurant-customer]')) {
                                event.preventDefault();
                                quickAddBox?.classList.toggle('hidden');
                                quickAddName?.focus();
                            }
                        });

                        document.addEventListener('keydown', (event) => {
                            if (event.key === 'Escape' && !modal.classList.contains('hidden')) {
                                setOpen(false);
                            }
                        });

                        quickAddSave?.addEventListener('click', async () => {
                            const name = String(quickAddName?.value || '').trim();
                            if (!name) {
                                showError('Customer name is required.');
                                return;
                            }

                            quickAddSave.disabled = true;

                            try {
                                const response = await window.axios.post(customerStoreUrl, { name }, {
                                    headers: {
                                        Accept: 'application/json',
                                        'X-CSRF-TOKEN': csrfToken,
                                    },
                                });

                                upsertCustomerOption(response.data.customer);
                                quickAddName.value = '';
                                quickAddBox?.classList.add('hidden');
                                clearMessages();
                            } catch (error) {
                                const firstError = Object.values(error?.response?.data?.errors || {})[0];
                                showError(Array.isArray(firstError) && firstError[0] ? firstError[0] : 'Could not create restaurant customer.');
                            } finally {
                                quickAddSave.disabled = false;
                            }
                        });

                        form.addEventListener('submit', async (event) => {
                            event.preventDefault();
                            clearMessages();

                            const customerId = String(customerSelect.value || '');
                            if (!customerId) {
                                showError('Select a customer before adding an item.');
                                return;
                            }

                            submitButton?.setAttribute('disabled', 'disabled');

                            try {
                                const response = await window.axios.post(orderUrlTemplate.replace('__CUSTOMER__', customerId), new FormData(form), {
                                    headers: {
                                        Accept: 'application/json',
                                        'X-CSRF-TOKEN': csrfToken,
                                    },
                                });

                                showSuccess(response.data.message || 'Order added to customer successfully.');
                                qtyInput.value = '1';
                                if (noteInput) {
                                    noteInput.value = '';
                                }
                                window.jQuery(itemSelect).val('').trigger('change.select2');
                            } catch (error) {
                                const firstError = Object.values(error?.response?.data?.errors || {})[0];
                                showError(Array.isArray(firstError) && firstError[0] ? firstError[0] : (error?.response?.data?.message || 'Could not add customer order.'));
                            } finally {
                                submitButton?.removeAttribute('disabled');
                            }
                        });
                    }

                    if (document.readyState === 'loading') {
                        document.addEventListener('DOMContentLoaded', initializeDashboardRestaurantOrder, { once: true });
                    } else {
                        initializeDashboardRestaurantOrder();
                    }
                })();
            </script>
        @endpush
    @endif
@endsection
