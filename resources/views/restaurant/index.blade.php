@extends('layouts.app')

@section('content')
    @php
        $statusBadgeClasses = [
            \App\Models\RestaurantOrder::STATUS_PENDING => 'bg-slate-100 text-slate-700',
            \App\Models\RestaurantOrder::STATUS_PREPARING => 'bg-amber-100 text-amber-700',
            \App\Models\RestaurantOrder::STATUS_READY => 'bg-emerald-100 text-emerald-700',
            \App\Models\RestaurantOrder::STATUS_SERVED => 'bg-indigo-100 text-indigo-700',
            \App\Models\RestaurantOrder::STATUS_CANCELLED => 'bg-rose-100 text-rose-700',
            \App\Models\RestaurantOrder::STATUS_PROCESSED => 'bg-gray-100 text-gray-700',
        ];
        $requestedContext = (string) request()->query('context', request()->query('view', ''));
        $hasExplicitContext = in_array($requestedContext, ['table', 'tables', 'customer', 'customers'], true);
        $activeRestaurantContext = match ($requestedContext) {
            'table', 'tables' => 'tables',
            'customer', 'customers' => 'customers',
            default => $focusTableId && ! $focusCustomerId ? 'tables' : 'customers',
        };
        if (! $hasExplicitContext && $activeRestaurantContext === 'customers' && $customers->isEmpty() && $tables->isNotEmpty()) {
            $activeRestaurantContext = 'tables';
        }
        if (! $hasExplicitContext && $activeRestaurantContext === 'tables' && $tables->isEmpty() && $customers->isNotEmpty()) {
            $activeRestaurantContext = 'customers';
        }

        $initialSelectedCustomerId = $focusCustomerId && $customers->contains('id', $focusCustomerId)
            ? $focusCustomerId
            : $customers->first()?->id;
        $initialSelectedTableId = $focusTableId && $tables->contains('id', $focusTableId)
            ? $focusTableId
            : $tables->first()?->id;
        $customerSwitchQuery = ['context' => 'customers'];
        $tableSwitchQuery = ['context' => 'tables'];
        if ($initialSelectedCustomerId) {
            $customerSwitchQuery['focus_customer'] = $initialSelectedCustomerId;
        }
        if ($initialSelectedTableId) {
            $tableSwitchQuery['focus_table'] = $initialSelectedTableId;
        }
        $customerStates = $customers->mapWithKeys(fn (\App\Models\RestaurantCustomer $customer) => [
            (string) $customer->id => [
                'id' => (int) $customer->id,
                'display_name' => $customer->displayName(),
                'is_default' => (bool) $customer->is_default,
                'active_order_count' => (int) $customer->active_order_count,
                'running_total' => round((float) $customer->running_total, 2),
                'billable_subtotal' => round((float) $customer->billable_subtotal, 2),
                'can_bill' => (bool) $customer->can_bill,
                'billing_disabled_reason' => $customer->billing_disabled_reason,
            ],
        ])->all();
        $tableStates = $tables->mapWithKeys(fn (\App\Models\RestaurantTable $table) => [
            (string) $table->id => [
                'id' => (int) $table->id,
                'display_name' => $table->displayName(),
                'status' => (string) $table->status,
                'active_order_count' => (int) $table->active_order_count,
                'running_total' => round((float) $table->running_total, 2),
                'billable_subtotal' => round((float) $table->billable_subtotal, 2),
                'can_bill' => (bool) $table->can_bill,
                'billing_disabled_reason' => $table->billing_disabled_reason,
            ],
        ])->all();
        $billingAccountOptions = $billingAccounts->map(fn (\App\Models\Account $account) => [
            'id' => (string) $account->id,
            'label' => sprintf('%s (%s)', $account->name, ucfirst($account->type)),
        ])->values()->all();
    @endphp

    <div class="-mx-4 space-y-3 sm:-mx-6 xl:-mx-8">
        <div class="restaurant-service-header px-4 sm:px-6 xl:px-8">
            <div>
                <h1 class="text-xl font-semibold text-gray-900 sm:text-2xl">Restaurant</h1>
                <p class="text-xs text-gray-500 sm:text-sm">Fast customer and table service, kitchen status updates, and bill handoff from one focused screen.</p>
            </div>
            <div class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-gray-500">
                <span class="rounded-lg border border-gray-200 bg-white px-3 py-2 shadow-sm">
                    Open Tables
                    <span id="restaurant-open-table-count" class="ml-2 font-mono text-sm text-indigo-700">{{ $openTableCount }}</span>
                </span>
                <span class="rounded-lg border border-gray-200 bg-white px-3 py-2 shadow-sm">
                    Active Orders
                    <span id="restaurant-active-order-count" class="ml-2 font-mono text-sm text-amber-600">{{ $activeOrderCount }}</span>
                </span>
            </div>
        </div>

        <div class="px-4 sm:px-6 xl:px-8">
            <div class="restaurant-context-switcher" aria-label="Restaurant workspace type">
                <a href="{{ route('restaurant.index', $customerSwitchQuery) }}" @class(['restaurant-context-switcher-link', 'is-active' => $activeRestaurantContext === 'customers']) data-restaurant-context-trigger="customers" @if ($activeRestaurantContext === 'customers') aria-current="page" @endif>
                    <span>Customers</span>
                    <span class="restaurant-context-switcher-count">{{ $customers->count() }}</span>
                </a>
                <a href="{{ route('restaurant.index', $tableSwitchQuery) }}" @class(['restaurant-context-switcher-link', 'is-active' => $activeRestaurantContext === 'tables']) data-restaurant-context-trigger="tables" @if ($activeRestaurantContext === 'tables') aria-current="page" @endif>
                    <span>Tables</span>
                    <span class="restaurant-context-switcher-count">{{ $tables->count() }}</span>
                </a>
            </div>
        </div>

        @if ($customers->isNotEmpty())
            <div class="restaurant-mobile-tabs lg:hidden" data-restaurant-context-mobile-tabs="customers" @if ($activeRestaurantContext !== 'customers') hidden @endif>
                <div class="restaurant-mobile-tabs-scroll">
                    @foreach ($customers as $customer)
                        @php($isInitiallySelected = (string) $initialSelectedCustomerId === (string) $customer->id)
                        <a href="{{ route('restaurant.index', ['context' => 'customers', 'focus_customer' => $customer->id]) }}" @class(['restaurant-table-tab', 'is-active' => $isInitiallySelected, 'is-last' => $loop->last]) data-customer-trigger="{{ $customer->id }}" data-target-section="restaurant-customer-{{ $customer->id }}">
                            <span>{{ $customer->displayName() }}</span>
                            <span id="restaurant-mobile-customer-tab-count-{{ $customer->id }}" class="restaurant-table-tab-count">{{ $customer->active_order_count }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif

        @if ($tables->isNotEmpty())
            <div class="restaurant-mobile-tabs lg:hidden" data-restaurant-context-mobile-tabs="tables" @if ($activeRestaurantContext !== 'tables') hidden @endif>
                <div class="restaurant-mobile-tabs-scroll">
                    @foreach ($tables as $table)
                        @php($isInitiallySelected = (string) $initialSelectedTableId === (string) $table->id)
                        <a href="{{ route('restaurant.index', ['context' => 'tables', 'focus_table' => $table->id]) }}" @class(['restaurant-table-tab', 'is-active' => $isInitiallySelected, 'is-last' => $loop->last]) data-table-trigger="{{ $table->id }}" data-target-section="restaurant-table-{{ $table->id }}">
                            <span>{{ $table->displayName() }}</span>
                            <span id="restaurant-mobile-tab-count-{{ $table->id }}" class="restaurant-table-tab-count">{{ $table->active_order_count }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif

        <div id="restaurant-dashboard-feedback" class="hidden px-4 sm:px-6 xl:px-8"></div>

        <div data-restaurant-context-panel="customers" @class(['restaurant-context-panel', 'is-active' => $activeRestaurantContext === 'customers']) @if ($activeRestaurantContext !== 'customers') hidden @endif>
        <div class="px-4 sm:px-6 xl:px-8">
            <div class="mb-2 flex items-center justify-between">
                <h2 class="text-xs font-semibold uppercase tracking-wide text-gray-500">Customers</h2>
                <span class="text-xs text-gray-400">{{ $customers->count() }} total</span>
            </div>
        </div>

        <div class="restaurant-service-layout px-4 sm:px-6 xl:px-8">
            @if ($customers->isNotEmpty())
                <aside class="restaurant-table-navigator hidden lg:block">
                    <div class="restaurant-table-navigator-inner">
                        <div class="mb-3 flex items-center justify-between">
                            <h2 class="text-xs font-semibold uppercase tracking-wide text-gray-500">Customers</h2>
                            <span class="text-xs text-gray-400">{{ $customers->count() }} total</span>
                        </div>

                        <div class="space-y-2">
                            @foreach ($customers as $customer)
                                @php($isInitiallySelected = (string) $initialSelectedCustomerId === (string) $customer->id)
                                <a href="{{ route('restaurant.index', ['context' => 'customers', 'focus_customer' => $customer->id]) }}" @class(['restaurant-table-link', 'is-active' => $isInitiallySelected]) data-customer-trigger="{{ $customer->id }}" data-target-section="restaurant-customer-{{ $customer->id }}">
                                    <span class="restaurant-table-link-copy">
                                        <span class="restaurant-table-link-name">{{ $customer->displayName() }}</span>
                                        <span class="restaurant-table-link-status {{ $customer->is_default ? 'is-occupied' : 'is-available' }}">
                                            {{ $customer->is_default ? 'Default' : 'Customer' }}
                                        </span>
                                    </span>
                                    <span id="restaurant-customer-nav-count-{{ $customer->id }}" class="restaurant-table-link-count">{{ $customer->active_order_count }}</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                </aside>

                <div class="restaurant-table-panels space-y-3">
                    @foreach ($customers as $customer)
                        @php($isInitiallySelected = (string) $initialSelectedCustomerId === (string) $customer->id)
                        <section id="restaurant-customer-{{ $customer->id }}" @class(['restaurant-table-panel', 'restaurant-customer-panel', 'is-selected' => $isInitiallySelected, 'is-hidden' => !$isInitiallySelected]) data-customer-section="{{ $customer->id }}" aria-hidden="{{ $isInitiallySelected ? 'false' : 'true' }}" @if (!$isInitiallySelected) hidden @endif>
                            <div class="restaurant-table-panel-head">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h2 class="truncate text-base font-semibold text-gray-900">{{ $customer->displayName() }}</h2>
                                        @if ($customer->is_default)
                                            <span class="rounded-full bg-indigo-100 px-2.5 py-1 text-[11px] font-semibold text-indigo-700">Default</span>
                                        @else
                                            <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-[11px] font-semibold text-emerald-700">Customer</span>
                                        @endif
                                    </div>
                                    <p class="mt-1 text-xs text-gray-500">
                                        <span id="restaurant-customer-active-count-{{ $customer->id }}">{{ $customer->active_order_count }}</span>
                                        active order{{ $customer->active_order_count === 1 ? '' : 's' }}
                                    </p>
                                </div>

                                @if ($canUseSales)
                                    <div class="restaurant-bill-action">
                                        <button
                                            type="button"
                                            @class([
                                                'restaurant-bill-trigger rounded-lg border px-3 py-2 text-xs font-semibold transition',
                                                'border-emerald-200 text-emerald-700 hover:bg-emerald-50' => $customer->can_bill,
                                                'cursor-not-allowed border-gray-200 bg-gray-50 text-gray-400' => ! $customer->can_bill,
                                            ])
                                            data-open-bill-modal="customer:{{ $customer->id }}"
                                            data-bill-action="customer:{{ $customer->id }}"
                                            @disabled(! $customer->can_bill)
                                        >
                                            Send to Bill
                                        </button>
                                        <p
                                            id="restaurant-customer-bill-helper-{{ $customer->id }}"
                                            @class(['restaurant-bill-helper mt-2 text-xs text-amber-700', 'hidden' => $customer->can_bill])
                                            data-bill-helper="customer:{{ $customer->id }}"
                                        >
                                            {{ $customer->billing_disabled_reason }}
                                        </p>
                                    </div>
                                @else
                                    <span class="rounded-lg border border-gray-200 px-3 py-2 text-xs font-semibold text-gray-400">
                                        Sales required
                                    </span>
                                @endif
                            </div>

                            <div class="rounded-lg border border-gray-200 bg-gray-50 p-3">
                                <form method="POST" action="{{ route('restaurant.customers.orders.store', $customer) }}" class="restaurant-order-form space-y-2" data-restaurant-order-form data-context-type="customer" data-context-id="{{ $customer->id }}" data-customer-id="{{ $customer->id }}">
                                    @csrf
                                    <div class="restaurant-order-entry-grid">
                                        <div class="restaurant-order-entry-primary">
                                            <div class="restaurant-order-entry-field restaurant-order-entry-item-field">
                                                <div class="restaurant-order-entry-label-row">
                                                    <label class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Item</label>
                                                    <button type="button" data-open-quick-item-entry data-item-select-id="restaurant-customer-item-select-{{ $customer->id }}" class="restaurant-order-entry-inline-link text-xs font-semibold text-indigo-600 hover:text-indigo-700">+ Quick Add</button>
                                                </div>
                                                <select id="restaurant-customer-item-select-{{ $customer->id }}" name="item_id" class="restaurant-item-select restaurant-order-entry-control w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200" data-context-type="customer" data-context-id="{{ $customer->id }}" data-customer-id="{{ $customer->id }}" required>
                                                    <option value="">Select item</option>
                                                    @foreach ($items as $item)
                                                        <option value="{{ $item->id }}">{{ $item->name }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="restaurant-order-entry-field restaurant-order-entry-qty-field">
                                                <label class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Qty</label>
                                                <input name="qty" type="number" step="0.0001" min="0.0001" value="1" class="restaurant-qty-input restaurant-order-entry-control w-full rounded-lg border border-gray-300 px-3 py-2 text-right text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200" data-context-type="customer" data-context-id="{{ $customer->id }}" data-customer-id="{{ $customer->id }}" required>
                                            </div>
                                            <div class="restaurant-order-entry-field restaurant-order-entry-action-field">
                                                <label class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Add</label>
                                                <button type="submit" class="restaurant-order-entry-submit inline-flex w-full items-center justify-center rounded-lg bg-indigo-600 text-lg font-bold leading-none text-white hover:bg-indigo-700" aria-label="Add order">+</button>
                                            </div>
                                        </div>
                                        <div class="restaurant-order-entry-note-field">
                                            <label class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Note</label>
                                            <textarea name="notes" rows="1" maxlength="500" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200" placeholder="Optional kitchen note"></textarea>
                                        </div>
                                    </div>
                                </form>
                            </div>

                            <div class="restaurant-orders-shell">
                                <div id="restaurant-customer-orders-body-{{ $customer->id }}" class="restaurant-order-list" data-restaurant-orders-body="customer:{{ $customer->id }}">
                                    @forelse ($customer->activeOrders as $order)
                                        <article id="restaurant-order-row-{{ $order->id }}" class="restaurant-ticket-card" data-restaurant-order-row="{{ $order->id }}" data-customer-id="{{ $customer->id }}" data-context-type="customer">
                                            <div class="restaurant-ticket-layout">
                                                <div class="restaurant-ticket-summary restaurant-ticket-summary--table">
                                                    <div class="restaurant-ticket-field restaurant-ticket-field--wide">
                                                        <span class="restaurant-ticket-label">Item</span>
                                                        <span class="restaurant-ticket-value">{{ $order->item?->name ?? 'Unknown Item' }}</span>
                                                    </div>
                                                    <div class="restaurant-ticket-field">
                                                        <span class="restaurant-ticket-label">Qty</span>
                                                        <span class="restaurant-ticket-value is-mono">{{ number_format((float) $order->qty, 4) }}</span>
                                                    </div>
                                                    <div class="restaurant-ticket-field restaurant-ticket-field--wide">
                                                        <span class="restaurant-ticket-label">Note</span>
                                                        <span class="restaurant-ticket-value is-muted">{{ $order->notes ?: '-' }}</span>
                                                    </div>
                                                </div>
                                                <div class="restaurant-ticket-actions">
                                                    <button
                                                        type="button"
                                                        class="restaurant-status-button restaurant-status-toggle rounded-full px-3 py-2 text-sm font-semibold {{ $statusBadgeClasses[$order->status] ?? 'bg-gray-100 text-gray-700' }}"
                                                        data-status-trigger
                                                        data-order-id="{{ $order->id }}"
                                                        data-context-type="customer"
                                                        data-customer-id="{{ $customer->id }}"
                                                        data-current-status="{{ $order->status }}"
                                                        aria-expanded="false"
                                                        aria-controls="restaurant-status-panel-{{ $order->id }}"
                                                    >
                                                        {{ ucfirst($order->status) }}
                                                    </button>
                                                    <div id="restaurant-status-panel-{{ $order->id }}" class="restaurant-status-inline-panel" data-restaurant-status-panel="{{ $order->id }}" hidden>
                                                        <p class="restaurant-status-inline-title">Update Status</p>
                                                        <div class="restaurant-status-inline-grid" data-restaurant-status-options="{{ $order->id }}"></div>
                                                    </div>
                                                </div>
                                            </div>
                                        </article>
                                    @empty
                                        <div class="restaurant-order-empty" data-restaurant-empty-row="customer:{{ $customer->id }}">No active orders for this customer.</div>
                                    @endforelse
                                </div>
                            </div>
                        </section>
                    @endforeach
                </div>
            @else
                <div class="rounded-xl border border-dashed border-gray-300 bg-white p-8 text-center text-gray-500">
                    No restaurant customers created yet.
                </div>
            @endif
        </div>

        </div>

        <div data-restaurant-context-panel="tables" @class(['restaurant-context-panel', 'is-active' => $activeRestaurantContext === 'tables']) @if ($activeRestaurantContext !== 'tables') hidden @endif>
        <div class="px-4 sm:px-6 xl:px-8">
            <div class="mb-2 flex items-center justify-between">
                <h2 class="text-xs font-semibold uppercase tracking-wide text-gray-500">Tables</h2>
                <span class="text-xs text-gray-400">{{ $tables->count() }} total</span>
            </div>
        </div>

        <div class="restaurant-service-layout px-4 sm:px-6 xl:px-8">
            @if ($tables->isNotEmpty())
                <aside class="restaurant-table-navigator hidden lg:block">
                    <div class="restaurant-table-navigator-inner">
                        <div class="mb-3 flex items-center justify-between">
                            <h2 class="text-xs font-semibold uppercase tracking-wide text-gray-500">Tables</h2>
                            <span class="text-xs text-gray-400">{{ $tables->count() }} total</span>
                        </div>

                        <div class="space-y-2">
                            @foreach ($tables as $table)
                                @php($isInitiallySelected = (string) $initialSelectedTableId === (string) $table->id)
                                <a href="{{ route('restaurant.index', ['context' => 'tables', 'focus_table' => $table->id]) }}" @class(['restaurant-table-link', 'is-active' => $isInitiallySelected]) data-table-trigger="{{ $table->id }}" data-target-section="restaurant-table-{{ $table->id }}">
                                    <span class="restaurant-table-link-copy">
                                        <span class="restaurant-table-link-name">{{ $table->displayName() }}</span>
                                        <span id="restaurant-table-nav-status-{{ $table->id }}" class="restaurant-table-link-status {{ $table->status === \App\Models\RestaurantTable::STATUS_OCCUPIED ? 'is-occupied' : 'is-available' }}">
                                            {{ ucfirst($table->status) }}
                                        </span>
                                    </span>
                                    <span id="restaurant-table-nav-count-{{ $table->id }}" class="restaurant-table-link-count">{{ $table->active_order_count }}</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                </aside>

                <div class="restaurant-table-panels space-y-3">
                    @foreach ($tables as $table)
                        @php($isInitiallySelected = (string) $initialSelectedTableId === (string) $table->id)
                        <section id="restaurant-table-{{ $table->id }}" @class(['restaurant-table-panel', 'is-selected' => $isInitiallySelected, 'is-hidden' => !$isInitiallySelected]) data-table-section="{{ $table->id }}" aria-hidden="{{ $isInitiallySelected ? 'false' : 'true' }}" @if (!$isInitiallySelected) hidden @endif>
                            <div class="restaurant-table-panel-head">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h2 class="truncate text-base font-semibold text-gray-900">{{ $table->displayName() }}</h2>
                                        <span id="restaurant-table-status-{{ $table->id }}" class="rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $table->status === \App\Models\RestaurantTable::STATUS_OCCUPIED ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700' }}">
                                            {{ ucfirst($table->status) }}
                                        </span>
                                    </div>
                                    <p class="mt-1 text-xs text-gray-500">
                                        <span id="restaurant-table-active-count-{{ $table->id }}">{{ $table->active_order_count }}</span>
                                        active order{{ $table->active_order_count === 1 ? '' : 's' }}
                                    </p>
                                </div>

                                @if ($canUseSales)
                                    <div class="restaurant-bill-action">
                                        <button
                                            type="button"
                                            @class([
                                                'restaurant-bill-trigger rounded-lg border px-3 py-2 text-xs font-semibold transition',
                                                'border-emerald-200 text-emerald-700 hover:bg-emerald-50' => $table->can_bill,
                                                'cursor-not-allowed border-gray-200 bg-gray-50 text-gray-400' => ! $table->can_bill,
                                            ])
                                            data-open-bill-modal="{{ $table->id }}"
                                            data-bill-action="{{ $table->id }}"
                                            @disabled(! $table->can_bill)
                                        >
                                            Send to Bill
                                        </button>
                                        <p
                                            id="restaurant-table-bill-helper-{{ $table->id }}"
                                            @class(['restaurant-bill-helper mt-2 text-xs text-amber-700', 'hidden' => $table->can_bill])
                                            data-bill-helper="{{ $table->id }}"
                                        >
                                            {{ $table->billing_disabled_reason }}
                                        </p>
                                    </div>
                                @else
                                    <span class="rounded-lg border border-gray-200 px-3 py-2 text-xs font-semibold text-gray-400">
                                        Sales required
                                    </span>
                                @endif
                            </div>

                            <div class="rounded-lg border border-gray-200 bg-gray-50 p-3">
                                <form method="POST" action="{{ route('restaurant.orders.store', $table) }}" class="restaurant-order-form space-y-2" data-restaurant-order-form data-context-type="table" data-context-id="{{ $table->id }}" data-table-id="{{ $table->id }}">
                                    @csrf
                                    <div class="restaurant-order-entry-grid">
                                        <div class="restaurant-order-entry-primary">
                                            <div class="restaurant-order-entry-field restaurant-order-entry-item-field">
                                                <div class="restaurant-order-entry-label-row">
                                                    <label class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Item</label>
                                                    <button type="button" data-open-quick-item-entry data-item-select-id="restaurant-item-select-{{ $table->id }}" class="restaurant-order-entry-inline-link text-xs font-semibold text-indigo-600 hover:text-indigo-700">+ Quick Add</button>
                                                </div>
                                                <select id="restaurant-item-select-{{ $table->id }}" name="item_id" class="restaurant-item-select restaurant-order-entry-control w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200" data-context-type="table" data-context-id="{{ $table->id }}" data-table-id="{{ $table->id }}" required>
                                                    <option value="">Select item</option>
                                                    @foreach ($items as $item)
                                                        <option value="{{ $item->id }}">{{ $item->name }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="restaurant-order-entry-field restaurant-order-entry-qty-field">
                                                <label class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Qty</label>
                                                <input name="qty" type="number" step="0.0001" min="0.0001" value="1" class="restaurant-qty-input restaurant-order-entry-control w-full rounded-lg border border-gray-300 px-3 py-2 text-right text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200" data-context-type="table" data-context-id="{{ $table->id }}" data-table-id="{{ $table->id }}" required>
                                            </div>
                                            <div class="restaurant-order-entry-field restaurant-order-entry-action-field">
                                                <label class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Add</label>
                                                <button type="submit" class="restaurant-order-entry-submit inline-flex w-full items-center justify-center rounded-lg bg-indigo-600 text-lg font-bold leading-none text-white hover:bg-indigo-700" aria-label="Add order">+</button>
                                            </div>
                                        </div>
                                        <div class="restaurant-order-entry-note-field">
                                            <label class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Note</label>
                                            <textarea name="notes" rows="1" maxlength="500" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200" placeholder="Optional kitchen note"></textarea>
                                        </div>
                                    </div>
                                </form>
                            </div>

                            <div class="restaurant-orders-shell">
                                <div id="restaurant-orders-body-{{ $table->id }}" class="restaurant-order-list" data-restaurant-orders-body="{{ $table->id }}">
                                    @forelse ($table->activeOrders as $order)
                                        <article id="restaurant-order-row-{{ $order->id }}" class="restaurant-ticket-card" data-restaurant-order-row="{{ $order->id }}" data-table-id="{{ $table->id }}">
                                            <div class="restaurant-ticket-layout">
                                                <div class="restaurant-ticket-summary restaurant-ticket-summary--table">
                                                    <div class="restaurant-ticket-field restaurant-ticket-field--wide">
                                                        <span class="restaurant-ticket-label">Item</span>
                                                        <span class="restaurant-ticket-value">{{ $order->item?->name ?? 'Unknown Item' }}</span>
                                                    </div>
                                                    <div class="restaurant-ticket-field">
                                                        <span class="restaurant-ticket-label">Qty</span>
                                                        <span class="restaurant-ticket-value is-mono">{{ number_format((float) $order->qty, 4) }}</span>
                                                    </div>
                                                    <div class="restaurant-ticket-field restaurant-ticket-field--wide">
                                                        <span class="restaurant-ticket-label">Note</span>
                                                        <span class="restaurant-ticket-value is-muted">{{ $order->notes ?: '-' }}</span>
                                                    </div>
                                                </div>
                                                <div class="restaurant-ticket-actions">
                                                    <button
                                                        type="button"
                                                        class="restaurant-status-button restaurant-status-toggle rounded-full px-3 py-2 text-sm font-semibold {{ $statusBadgeClasses[$order->status] ?? 'bg-gray-100 text-gray-700' }}"
                                                        data-status-trigger
                                                        data-order-id="{{ $order->id }}"
                                                        data-context-type="table"
                                                        data-table-id="{{ $table->id }}"
                                                        data-current-status="{{ $order->status }}"
                                                        aria-expanded="false"
                                                        aria-controls="restaurant-status-panel-{{ $order->id }}"
                                                    >
                                                        {{ ucfirst($order->status) }}
                                                    </button>
                                                    <div id="restaurant-status-panel-{{ $order->id }}" class="restaurant-status-inline-panel" data-restaurant-status-panel="{{ $order->id }}" hidden>
                                                        <p class="restaurant-status-inline-title">Update Status</p>
                                                        <div class="restaurant-status-inline-grid" data-restaurant-status-options="{{ $order->id }}"></div>
                                                    </div>
                                                </div>
                                            </div>
                                        </article>
                                    @empty
                                        <div class="restaurant-order-empty" data-restaurant-empty-row="{{ $table->id }}">No active orders for this table.</div>
                                    @endforelse
                                </div>
                            </div>
                        </section>
                    @endforeach
                </div>
            @else
                <div class="rounded-xl border border-dashed border-gray-300 bg-white p-8 text-center text-gray-500">
                    No restaurant tables created yet.
                </div>
            @endif
        </div>
        </div>
    </div>

    @if ($canUseSales)
        <div id="restaurant-bill-modal" class="restaurant-bill-modal" data-restaurant-bill-modal-root aria-hidden="true" hidden>
            <div class="restaurant-bill-modal-backdrop" data-bill-modal-close></div>
            <div class="restaurant-bill-modal-dialog">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-[0.16em] text-gray-400">Quick Bill</p>
                        <h3 class="mt-1 text-lg font-semibold text-gray-900" id="restaurant-bill-table-name">Selected order context</h3>
                        <p class="mt-1 text-sm text-gray-500">Choose the billing party and one or more payment methods, then bill all open orders.</p>
                    </div>
                    <button type="button" class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs font-semibold text-gray-600 hover:bg-gray-50" data-bill-modal-close>Close</button>
                </div>
                <form id="restaurant-bill-form" class="mt-4 space-y-4">
                    @csrf
                    <div class="restaurant-bill-form-grid">
                        <div>
                            <div class="quick-access-label-row">
                                <label for="restaurant-bill-party" class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Party</label>
                                <button type="button" data-open-quick-party-entry data-party-select-id="restaurant-bill-party" data-quick-party-hide-opening="true" class="quick-access-trigger text-xs font-semibold text-indigo-600 hover:text-indigo-700">+ Quick Add</button>
                            </div>
                            <select id="restaurant-bill-party" name="party_id" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200" required>
                                @foreach ($billingParties as $party)
                                    <option value="{{ $party->id }}">{{ $party->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <section class="restaurant-bill-payments-section" aria-labelledby="restaurant-bill-payments-heading">
                            <div class="restaurant-bill-payments-head">
                                <div>
                                    <h4 id="restaurant-bill-payments-heading" class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Payment Methods</h4>
                                    <p class="mt-1 text-xs text-gray-500">Split cash, bank, and partial settlements in one bill.</p>
                                </div>
                                <button
                                    id="restaurant-bill-add-payment"
                                    type="button"
                                    class="restaurant-bill-add-payment rounded-lg border border-indigo-200 px-3 py-2 text-xs font-semibold text-indigo-600 transition hover:bg-indigo-50 disabled:cursor-not-allowed disabled:border-gray-200 disabled:text-gray-400"
                                    data-bill-add-payment
                                    @disabled($billingAccounts->isEmpty())
                                >
                                    + Add Payment Method
                                </button>
                            </div>
                            <p id="restaurant-bill-account-note" @class(['restaurant-bill-account-note text-xs text-amber-700', 'hidden' => $billingAccounts->isNotEmpty()])>
                                No cash or bank account is available yet. You can still create this bill as unpaid.
                            </p>
                            <div id="restaurant-bill-payments" class="restaurant-bill-payments-list" data-bill-payments></div>
                            <p id="restaurant-bill-payment-error" class="restaurant-bill-payment-error hidden text-sm text-rose-600" role="alert"></p>
                        </section>
                    </div>
                    <div class="restaurant-bill-summary-grid">
                        <div class="restaurant-bill-summary-card">
                            <span class="restaurant-bill-summary-label">Subtotal</span>
                            <strong id="restaurant-bill-subtotal" class="restaurant-bill-summary-value">0.00</strong>
                        </div>
                        <div class="restaurant-bill-summary-card restaurant-bill-summary-card--input">
                            <label for="restaurant-bill-tip" class="restaurant-bill-summary-label">Tip</label>
                            <input id="restaurant-bill-tip" name="tip_amount" type="number" step="0.01" min="0" inputmode="decimal" value="0" class="restaurant-bill-tip-input mt-2 w-full rounded-lg border border-gray-300 px-3 py-2 text-right font-mono text-sm font-semibold text-gray-900 outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200">
                        </div>
                        <div class="restaurant-bill-summary-card">
                            <span class="restaurant-bill-summary-label">Grand Total</span>
                            <strong id="restaurant-bill-grand-total" class="restaurant-bill-summary-value">0.00</strong>
                        </div>
                        <div class="restaurant-bill-summary-card">
                            <span class="restaurant-bill-summary-label">Paid</span>
                            <strong id="restaurant-bill-paid" class="restaurant-bill-summary-value">0.00</strong>
                        </div>
                        <div class="restaurant-bill-summary-card">
                            <span class="restaurant-bill-summary-label">Due</span>
                            <strong id="restaurant-bill-due" class="restaurant-bill-summary-value">0.00</strong>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <p class="text-xs text-gray-500">`CashParty` is preselected for walk-in billing. Leave all payment rows blank to create the bill without payment.</p>
                        <button id="restaurant-bill-submit" type="submit" class="inline-flex items-center justify-center rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-indigo-700">Create Bill</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <script>
        (() => {
            function initializeRestaurantDashboard() {
                if (!window.jQuery || !window.jQuery.fn || !window.jQuery.fn.select2 || !window.axios) {
                    return;
                }

                const statusClasses = @json($statusBadgeClasses);
                const orderStatuses = @json($orderStatuses);
                const statusUpdateUrlTemplate = @json(route('restaurant.orders.status.update', ['restaurantOrder' => '__ORDER__']));
                const activeContextOnLoad = @json($activeRestaurantContext);
                const selectedCustomerOnLoad = @json($initialSelectedCustomerId);
                const selectedOnLoad = @json($initialSelectedTableId);
                const csrfToken = @json(csrf_token());
                const canUseSales = @json($canUseSales);
                const billUrlTemplate = @json(route('restaurant.tables.bill.store', ['restaurantTable' => '__TABLE__']));
                const customerBillUrlTemplate = @json(route('restaurant.customers.bill.store', ['restaurantCustomer' => '__CUSTOMER__']));
                const cashPartyId = @json($cashPartyId);
                const defaultCashAccountId = @json($defaultCashAccountId);
                const billingAccounts = @json($billingAccountOptions);
                const hasBillingAccounts = @json($billingAccounts->isNotEmpty());
                const customerState = @json($customerStates);
                const tableState = @json($tableStates);
                const feedbackBox = document.getElementById('restaurant-dashboard-feedback');
                const billModal = document.getElementById('restaurant-bill-modal');
                const billForm = document.getElementById('restaurant-bill-form');
                const billTableName = document.getElementById('restaurant-bill-table-name');
                const billPartySelect = document.getElementById('restaurant-bill-party');
                const billPayments = document.getElementById('restaurant-bill-payments');
                const billAddPaymentButton = document.getElementById('restaurant-bill-add-payment');
                const billPaymentError = document.getElementById('restaurant-bill-payment-error');
                const billSubtotalValue = document.getElementById('restaurant-bill-subtotal');
                const billTipInput = document.getElementById('restaurant-bill-tip');
                const billGrandTotalValue = document.getElementById('restaurant-bill-grand-total');
                const billPaidValue = document.getElementById('restaurant-bill-paid');
                const billDueValue = document.getElementById('restaurant-bill-due');
                const billSubmitButton = document.getElementById('restaurant-bill-submit');
                const itemSelects = window.jQuery('.restaurant-item-select');
                let activeRestaurantContext = activeContextOnLoad === 'tables' ? 'tables' : 'customers';
                let selectedCustomerId = selectedCustomerOnLoad ? String(selectedCustomerOnLoad) : null;
                let selectedTableId = selectedOnLoad ? String(selectedOnLoad) : null;
                let statusContext = null;
                let billContext = null;
                let billPaymentRowSeed = 0;

                if (billModal && billModal.parentElement !== document.body) {
                    document.body.appendChild(billModal);
                }

            function escapeHtml(value) {
                return String(value ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#039;');
            }

            function showFeedback(message, type = 'success') {
                if (!feedbackBox) {
                    return;
                }

                feedbackBox.className = 'px-4 sm:px-6 xl:px-8';
                feedbackBox.innerHTML = `<div class="rounded-lg border px-3 py-2 text-sm ${
                    type === 'error'
                        ? 'border-red-200 bg-red-50 text-red-700'
                        : 'border-green-200 bg-green-50 text-green-700'
                }">${escapeHtml(message)}</div>`;
                feedbackBox.classList.remove('hidden');

                window.clearTimeout(showFeedback.timeoutId);
                showFeedback.timeoutId = window.setTimeout(() => {
                    feedbackBox.classList.add('hidden');
                }, 2400);
            }

            function statusClass(status) {
                return statusClasses[status] || 'bg-gray-100 text-gray-700';
            }

            function formatMoney(value) {
                const amount = Number.parseFloat(value || 0);
                return Number.isFinite(amount) ? amount.toFixed(2) : '0.00';
            }

            function contextKey(type, id) {
                return type === 'customer' ? `customer:${id}` : String(id);
            }

            function updateRestaurantUrl() {
                if (!window.history?.replaceState) {
                    return;
                }

                const url = new URL(window.location.href);
                url.searchParams.set('context', activeRestaurantContext);

                if (activeRestaurantContext === 'customers') {
                    if (selectedCustomerId) {
                        url.searchParams.set('focus_customer', selectedCustomerId);
                    }
                    url.searchParams.delete('focus_table');
                } else {
                    if (selectedTableId) {
                        url.searchParams.set('focus_table', selectedTableId);
                    }
                    url.searchParams.delete('focus_customer');
                }

                window.history.replaceState({}, '', `${url.pathname}${url.search}${url.hash}`);
            }

            function setActiveContext(context, { syncUrl = true } = {}) {
                activeRestaurantContext = context === 'tables' ? 'tables' : 'customers';

                document.querySelectorAll('[data-restaurant-context-trigger]').forEach((trigger) => {
                    const isSelected = String(trigger.dataset.restaurantContextTrigger) === activeRestaurantContext;
                    trigger.classList.toggle('is-active', isSelected);

                    if (isSelected) {
                        trigger.setAttribute('aria-current', 'page');
                    } else {
                        trigger.removeAttribute('aria-current');
                    }
                });

                document.querySelectorAll('[data-restaurant-context-panel]').forEach((panel) => {
                    const isSelected = String(panel.dataset.restaurantContextPanel) === activeRestaurantContext;
                    panel.classList.toggle('is-active', isSelected);
                    panel.hidden = !isSelected;
                });

                document.querySelectorAll('[data-restaurant-context-mobile-tabs]').forEach((tabs) => {
                    tabs.hidden = String(tabs.dataset.restaurantContextMobileTabs) !== activeRestaurantContext;
                });

                closeStatusPicker();
                closeOpenSelectPanels();

                if (activeRestaurantContext === 'customers' && selectedCustomerId) {
                    setSelectedCustomer(selectedCustomerId, { scroll: false, syncUrl: false });
                }

                if (activeRestaurantContext === 'tables' && selectedTableId) {
                    setSelectedTable(selectedTableId, { scroll: false, syncUrl: false });
                }

                if (syncUrl) {
                    updateRestaurantUrl();
                }
            }

            function orderContext(order) {
                if (order.customer_id) {
                    return {
                        type: 'customer',
                        id: String(order.customer_id),
                        key: contextKey('customer', order.customer_id),
                    };
                }

                return {
                    type: 'table',
                    id: String(order.table_id || ''),
                    key: contextKey('table', order.table_id || ''),
                };
            }

            function parseBillTarget(value) {
                const raw = String(value || '');
                if (raw.includes(':')) {
                    const [type, id] = raw.split(':');
                    return {
                        type: type === 'customer' ? 'customer' : 'table',
                        id: String(id || ''),
                    };
                }

                return {
                    type: 'table',
                    id: raw,
                };
            }

            function buildBillAccountOptions(selectedId = '') {
                const options = ['<option value="">Select account</option>'];

                billingAccounts.forEach((account) => {
                    const isSelected = String(selectedId) === String(account.id) ? ' selected' : '';
                    options.push(`<option value="${escapeHtml(account.id)}"${isSelected}>${escapeHtml(account.label)}</option>`);
                });

                return options.join('');
            }

            function buildBillPaymentRow(rowKey, payment = {}) {
                const selectedAccountId = String(payment.account_id ?? '');
                const amountValue = payment.amount === null || payment.amount === undefined || payment.amount === ''
                    ? ''
                    : formatMoney(payment.amount);
                const referenceValue = String(payment.cheque_number ?? '');
                const rowDisabled = hasBillingAccounts ? '' : ' disabled';

                return `
                    <div class="restaurant-bill-payment-row" data-bill-payment-row data-row-key="${rowKey}">
                        <div class="restaurant-bill-payment-grid">
                            <div class="restaurant-bill-payment-field restaurant-bill-payment-field--account">
                                <label class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Payment Account</label>
                                <select name="payments[${rowKey}][account_id]" class="restaurant-bill-payment-control restaurant-bill-payment-account mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200"${rowDisabled}>
                                    ${buildBillAccountOptions(selectedAccountId)}
                                </select>
                            </div>
                            <div class="restaurant-bill-payment-field">
                                <label class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Amount</label>
                                <input name="payments[${rowKey}][amount]" type="number" step="0.01" min="0.01" inputmode="decimal" class="restaurant-bill-payment-control restaurant-bill-payment-amount mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200" placeholder="0.00" value="${escapeHtml(amountValue)}"${rowDisabled}>
                            </div>
                            <div class="restaurant-bill-payment-field restaurant-bill-payment-field--reference">
                                <label class="text-[11px] font-semibold uppercase tracking-wide text-gray-500">Reference / Transaction ID</label>
                                <input name="payments[${rowKey}][cheque_number]" type="text" maxlength="50" class="restaurant-bill-payment-control restaurant-bill-payment-reference mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200" placeholder="Optional reference" value="${escapeHtml(referenceValue)}"${rowDisabled}>
                            </div>
                            <div class="restaurant-bill-payment-action">
                                <button type="button" class="restaurant-bill-payment-remove mt-1 inline-flex w-full items-center justify-center rounded-lg border border-rose-200 px-3 py-2 text-sm font-semibold text-rose-600 transition hover:bg-rose-50" data-remove-bill-payment${rowDisabled}>Remove</button>
                            </div>
                        </div>
                    </div>
                `;
            }

            function addBillPaymentRow(payment = {}, { focusField = 'account' } = {}) {
                if (!billPayments) {
                    return null;
                }

                const rowKey = billPaymentRowSeed++;
                billPayments.insertAdjacentHTML('beforeend', buildBillPaymentRow(rowKey, payment));

                const row = billPayments.querySelector(`[data-row-key="${rowKey}"]`);
                if (row && focusField !== 'none') {
                    const selector = focusField === 'amount'
                        ? '.restaurant-bill-payment-amount'
                        : focusField === 'reference'
                            ? '.restaurant-bill-payment-reference'
                            : '.restaurant-bill-payment-account';

                    window.setTimeout(() => {
                        row.querySelector(selector)?.focus();
                    }, 0);
                }

                return row;
            }

            function resetBillPaymentRows() {
                if (!billPayments) {
                    return;
                }

                billPaymentRowSeed = 0;
                billPayments.innerHTML = '';

                if (hasBillingAccounts) {
                    addBillPaymentRow({
                        account_id: defaultCashAccountId ? String(defaultCashAccountId) : '',
                        amount: '',
                        cheque_number: '',
                    }, { focusField: 'none' });
                }
            }

            function collectBillPayments() {
                if (!billPayments) {
                    return [];
                }

                return Array.from(billPayments.querySelectorAll('[data-bill-payment-row]')).map((row) => ({
                    account_id: String(row.querySelector('.restaurant-bill-payment-account')?.value || ''),
                    amount: String(row.querySelector('.restaurant-bill-payment-amount')?.value || '').trim(),
                    cheque_number: String(row.querySelector('.restaurant-bill-payment-reference')?.value || '').trim(),
                }));
            }

            function setBillValidationState(message = '') {
                if (billPaymentError) {
                    billPaymentError.textContent = message;
                    billPaymentError.classList.toggle('hidden', !message);
                }

                if (billSubmitButton) {
                    if (message) {
                        billSubmitButton.setAttribute('disabled', 'disabled');
                    } else {
                        billSubmitButton.removeAttribute('disabled');
                    }
                }
            }

            function updateSummary(summary) {
                if (!summary) {
                    return;
                }

                const openTables = document.getElementById('restaurant-open-table-count');
                const activeOrders = document.getElementById('restaurant-active-order-count');

                if (openTables) {
                    openTables.textContent = summary.open_table_count;
                }

                if (activeOrders) {
                    activeOrders.textContent = summary.active_order_count;
                }
            }

            function updateTableVisuals(table) {
                if (!table) {
                    return;
                }

                tableState[String(table.id)] = {
                    ...(tableState[String(table.id)] || {}),
                    ...table,
                };

                const headerStatus = document.getElementById(`restaurant-table-status-${table.id}`);
                const headerCount = document.getElementById(`restaurant-table-active-count-${table.id}`);
                const navStatus = document.getElementById(`restaurant-table-nav-status-${table.id}`);
                const navCount = document.getElementById(`restaurant-table-nav-count-${table.id}`);
                const mobileCount = document.getElementById(`restaurant-mobile-tab-count-${table.id}`);

                if (headerStatus) {
                    headerStatus.textContent = table.status.charAt(0).toUpperCase() + table.status.slice(1);
                    headerStatus.className = `rounded-full px-2.5 py-1 text-[11px] font-semibold ${
                        table.status === 'occupied' ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700'
                    }`;
                }

                if (headerCount) {
                    headerCount.textContent = table.active_order_count;
                }

                if (navStatus) {
                    navStatus.textContent = table.status.charAt(0).toUpperCase() + table.status.slice(1);
                    navStatus.classList.toggle('is-occupied', table.status === 'occupied');
                    navStatus.classList.toggle('is-available', table.status !== 'occupied');
                }

                if (navCount) {
                    navCount.textContent = table.active_order_count;
                }

                if (mobileCount) {
                    mobileCount.textContent = table.active_order_count;
                }

                updateBillAction('table', table.id, table);

                if (billContext && billContext.type === 'table' && String(billContext.id) === String(table.id)) {
                    syncBillSummary();
                }
            }

            function updateCustomerVisuals(customer) {
                if (!customer) {
                    return;
                }

                customerState[String(customer.id)] = {
                    ...(customerState[String(customer.id)] || {}),
                    ...customer,
                };

                const headerCount = document.getElementById(`restaurant-customer-active-count-${customer.id}`);
                const navCount = document.getElementById(`restaurant-customer-nav-count-${customer.id}`);
                const mobileCount = document.getElementById(`restaurant-mobile-customer-tab-count-${customer.id}`);

                if (headerCount) {
                    headerCount.textContent = customer.active_order_count;
                }

                if (navCount) {
                    navCount.textContent = customer.active_order_count;
                }

                if (mobileCount) {
                    mobileCount.textContent = customer.active_order_count;
                }

                updateBillAction('customer', customer.id, customer);

                if (billContext && billContext.type === 'customer' && String(billContext.id) === String(customer.id)) {
                    syncBillSummary();
                }
            }

            function updateBillAction(contextType, contextId, state) {
                const key = contextKey(contextType, contextId);
                const canBill = Boolean(state.can_bill);
                const helperMessage = String(state.billing_disabled_reason || '');

                document.querySelectorAll('[data-bill-action]').forEach((button) => {
                    if (String(button.dataset.billAction || '') !== key) {
                        return;
                    }

                    button.disabled = !canBill;
                    button.classList.toggle('border-emerald-200', canBill);
                    button.classList.toggle('text-emerald-700', canBill);
                    button.classList.toggle('hover:bg-emerald-50', canBill);
                    button.classList.toggle('cursor-not-allowed', !canBill);
                    button.classList.toggle('border-gray-200', !canBill);
                    button.classList.toggle('bg-gray-50', !canBill);
                    button.classList.toggle('text-gray-400', !canBill);
                });

                document.querySelectorAll('[data-bill-helper]').forEach((helper) => {
                    if (String(helper.dataset.billHelper || '') !== key) {
                        return;
                    }

                    helper.textContent = helperMessage;
                    helper.classList.toggle('hidden', canBill || helperMessage === '');
                });
            }

            function ensureEmptyState(contextType, contextId) {
                const key = contextKey(contextType, contextId);
                const container = contextType === 'customer'
                    ? document.getElementById(`restaurant-customer-orders-body-${contextId}`)
                    : document.getElementById(`restaurant-orders-body-${contextId}`);
                if (!container) {
                    return;
                }

                const rows = container.querySelectorAll('[data-restaurant-order-row]');
                let emptyRow = container.querySelector(`[data-restaurant-empty-row="${key}"]`);

                if (rows.length === 0 && !emptyRow) {
                    emptyRow = document.createElement('div');
                    emptyRow.setAttribute('data-restaurant-empty-row', key);
                    emptyRow.className = 'restaurant-order-empty';
                    emptyRow.textContent = contextType === 'customer'
                        ? 'No active orders for this customer.'
                        : 'No active orders for this table.';
                    container.appendChild(emptyRow);
                }

                if (rows.length > 0 && emptyRow) {
                    emptyRow.remove();
                }
            }

            function buildOrderCard(order) {
                const context = orderContext(order);

                return `
                    <article id="restaurant-order-row-${order.id}" class="restaurant-ticket-card" data-restaurant-order-row="${order.id}" data-context-type="${context.type}" data-table-id="${order.table_id || ''}" data-customer-id="${order.customer_id || ''}">
                        <div class="restaurant-ticket-layout">
                            <div class="restaurant-ticket-summary restaurant-ticket-summary--table">
                                <div class="restaurant-ticket-field restaurant-ticket-field--wide">
                                    <span class="restaurant-ticket-label">Item</span>
                                    <span class="restaurant-ticket-value">${escapeHtml(order.item_name)}</span>
                                </div>
                                <div class="restaurant-ticket-field">
                                    <span class="restaurant-ticket-label">Qty</span>
                                    <span class="restaurant-ticket-value is-mono">${escapeHtml(order.qty_display)}</span>
                                </div>
                                <div class="restaurant-ticket-field restaurant-ticket-field--wide">
                                    <span class="restaurant-ticket-label">Note</span>
                                    <span class="restaurant-ticket-value is-muted">${order.notes ? escapeHtml(order.notes) : '-'}</span>
                                </div>
                            </div>
                            <div class="restaurant-ticket-actions">
                                <button
                                    type="button"
                                    class="restaurant-status-button restaurant-status-toggle rounded-full px-3 py-2 text-sm font-semibold ${statusClass(order.status)}"
                                    data-status-trigger
                                    data-order-id="${order.id}"
                                    data-context-type="${context.type}"
                                    data-table-id="${order.table_id || ''}"
                                    data-customer-id="${order.customer_id || ''}"
                                    data-current-status="${escapeHtml(order.status)}"
                                    aria-expanded="false"
                                    aria-controls="restaurant-status-panel-${order.id}"
                                >
                                    ${escapeHtml(order.status_label)}
                                </button>
                                <div id="restaurant-status-panel-${order.id}" class="restaurant-status-inline-panel" data-restaurant-status-panel="${order.id}" hidden>
                                    <p class="restaurant-status-inline-title">Update Status</p>
                                    <div class="restaurant-status-inline-grid" data-restaurant-status-options="${order.id}"></div>
                                </div>
                            </div>
                        </div>
                    </article>
                `;
            }

            function prependOrder(order) {
                const context = orderContext(order);
                const container = context.type === 'customer'
                    ? document.getElementById(`restaurant-customer-orders-body-${context.id}`)
                    : document.getElementById(`restaurant-orders-body-${context.id}`);
                if (!container) {
                    return;
                }

                const existing = document.getElementById(`restaurant-order-row-${order.id}`);
                existing?.remove();
                container.querySelector(`[data-restaurant-empty-row="${context.key}"]`)?.remove();
                container.insertAdjacentHTML('afterbegin', buildOrderCard(order));
                ensureEmptyState(context.type, context.id);
            }

            function applyOrderStatus(order) {
                const row = document.getElementById(`restaurant-order-row-${order.id}`);
                const context = orderContext(order);

                if (!order.is_active) {
                    row?.remove();
                    ensureEmptyState(context.type, context.id);
                    return;
                }

                if (!row) {
                    return;
                }

                const trigger = row.querySelector('[data-status-trigger]');
                if (!trigger) {
                    return;
                }

                trigger.dataset.currentStatus = order.status;
                trigger.className = `restaurant-status-button restaurant-status-toggle rounded-full px-3 py-2 text-sm font-semibold ${statusClass(order.status)}`;
                trigger.textContent = order.status_label;
            }

            function setSelectedTable(tableId, { scroll = true, syncUrl = true } = {}) {
                selectedTableId = String(tableId);

                document.querySelectorAll('[data-table-trigger]').forEach((trigger) => {
                    const isSelected = String(trigger.dataset.tableTrigger) === selectedTableId;
                    trigger.classList.toggle('is-active', isSelected);
                    if (isSelected && scroll) {
                        trigger.scrollIntoView({
                            behavior: 'smooth',
                            block: 'nearest',
                            inline: 'center',
                        });
                    }
                });

                document.querySelectorAll('[data-table-section]').forEach((section) => {
                    const isSelected = String(section.dataset.tableSection) === selectedTableId;
                    section.classList.toggle('is-selected', isSelected);
                    section.classList.toggle('is-hidden', !isSelected);
                    section.hidden = !isSelected;
                    section.setAttribute('aria-hidden', isSelected ? 'false' : 'true');
                });

                if (syncUrl && activeRestaurantContext === 'tables') {
                    updateRestaurantUrl();
                }
            }

            function setSelectedCustomer(customerId, { scroll = true, syncUrl = true } = {}) {
                selectedCustomerId = String(customerId);

                document.querySelectorAll('[data-customer-trigger]').forEach((trigger) => {
                    const isSelected = String(trigger.dataset.customerTrigger) === selectedCustomerId;
                    trigger.classList.toggle('is-active', isSelected);
                    if (isSelected && scroll) {
                        trigger.scrollIntoView({
                            behavior: 'smooth',
                            block: 'nearest',
                            inline: 'center',
                        });
                    }
                });

                document.querySelectorAll('[data-customer-section]').forEach((section) => {
                    const isSelected = String(section.dataset.customerSection) === selectedCustomerId;
                    section.classList.toggle('is-selected', isSelected);
                    section.classList.toggle('is-hidden', !isSelected);
                    section.hidden = !isSelected;
                    section.setAttribute('aria-hidden', isSelected ? 'false' : 'true');
                });

                if (syncUrl && activeRestaurantContext === 'customers') {
                    updateRestaurantUrl();
                }
            }

            function openBillModal(targetValue) {
                if (!canUseSales || !billModal || !billForm) {
                    return;
                }

                closeStatusPicker();
                closeOpenSelectPanels();

                const target = parseBillTarget(targetValue);
                if (!target.id) {
                    return;
                }

                billContext = {
                    type: target.type,
                    id: String(target.id),
                };

                const currentContext = target.type === 'customer'
                    ? (customerState[String(target.id)] || {})
                    : (tableState[String(target.id)] || {});

                if (!currentContext.can_bill) {
                    showFeedback(currentContext.billing_disabled_reason || 'Billing is not available for this order context yet.', 'error');
                    return;
                }

                billForm.reset();

                if (billTableName) {
                    billTableName.textContent = currentContext.display_name || 'Selected order context';
                }

                if (billPartySelect) {
                    billPartySelect.value = cashPartyId ? String(cashPartyId) : '';
                }

                resetBillPaymentRows();
                syncBillSummary();
                billModal.hidden = false;
                billModal.classList.add('is-open');
                billModal.setAttribute('aria-hidden', 'false');
                document.body.classList.add('restaurant-bill-modal-open');
                window.setTimeout(() => billPartySelect?.focus(), 0);
            }

            function closeBillModal() {
                if (!billModal) {
                    return;
                }

                billContext = null;
                billModal.classList.remove('is-open');
                billModal.hidden = true;
                billModal.setAttribute('aria-hidden', 'true');
                document.body.classList.remove('restaurant-bill-modal-open');
                setBillValidationState('');
            }

            function closeOpenSelectPanels() {
                if (!window.jQuery || !window.jQuery.fn || !window.jQuery.fn.select2) {
                    return;
                }

                window.jQuery('.select2-hidden-accessible').each(function () {
                    const $select = window.jQuery(this);

                    if ($select.data('select2')) {
                        $select.select2('close');
                    }
                });
            }

            function syncBillSummary() {
                if (!billContext) {
                    return { paid: 0, message: '' };
                }

                const currentContext = billContext.type === 'customer'
                    ? (customerState[String(billContext.id)] || {})
                    : (tableState[String(billContext.id)] || {});
                const subtotal = Number.parseFloat(currentContext.billable_subtotal ?? currentContext.running_total ?? 0);
                const rawTip = String(billTipInput?.value || '').trim();
                const tip = rawTip === '' ? 0 : Number.parseFloat(rawTip);
                const payments = collectBillPayments();
                let paid = 0;
                let message = '';

                if (!currentContext.can_bill) {
                    message = currentContext.billing_disabled_reason || 'Billing is not available for this order context yet.';
                }

                if (!message && (!Number.isFinite(tip) || tip < 0)) {
                    message = 'Tip amount cannot be negative.';
                }

                payments.forEach((payment) => {
                    const hasAmount = payment.amount !== '';
                    const hasReference = payment.cheque_number !== '';

                    if (!hasAmount && !hasReference) {
                        return;
                    }

                    if (!hasAmount) {
                        message = message || 'Enter an amount for each payment method you use.';
                        return;
                    }

                    const amount = Number.parseFloat(payment.amount);
                    if (!Number.isFinite(amount) || amount <= 0) {
                        message = message || 'Payment amounts must be greater than zero.';
                        return;
                    }

                    if (!payment.account_id) {
                        message = message || 'Select a payment account for each payment amount.';
                        return;
                    }

                    paid += amount;
                });

                let normalizedTip = Number.isFinite(tip) ? tip : 0;
                const paidTip = Math.max(0, paid - subtotal);
                if (!message && paidTip - normalizedTip > 0.0001) {
                    normalizedTip = paidTip;

                    if (billTipInput) {
                        billTipInput.value = normalizedTip.toFixed(2);
                    }
                }

                const grandTotal = subtotal + normalizedTip;
                const normalizedPaid = Number.isFinite(paid) ? paid : 0;
                const due = Math.max(subtotal - normalizedPaid, 0);

                if (billSubtotalValue) {
                    billSubtotalValue.textContent = formatMoney(subtotal);
                }

                if (billGrandTotalValue) {
                    billGrandTotalValue.textContent = formatMoney(grandTotal);
                }

                if (billPaidValue) {
                    billPaidValue.textContent = formatMoney(normalizedPaid);
                }

                if (billDueValue) {
                    billDueValue.textContent = formatMoney(due);
                }

                setBillValidationState(message);

                return {
                    paid: normalizedPaid,
                    due,
                    subtotal,
                    tip: normalizedTip,
                    grandTotal,
                    message,
                };
            }

            function closeStatusPicker() {
                if (statusContext?.trigger) {
                    statusContext.trigger.setAttribute('aria-expanded', 'false');
                }

                document.querySelectorAll('[data-restaurant-status-panel]').forEach((panel) => {
                    panel.hidden = true;
                    panel.querySelector('[data-restaurant-status-options]')?.replaceChildren();
                });

                statusContext = null;
            }

            function renderStatusOptions(container) {
                container.innerHTML = '';

                orderStatuses.forEach((status) => {
                    const option = document.createElement('button');
                    option.type = 'button';
                    option.className = `restaurant-status-option ${status === statusContext.currentStatus ? 'is-current' : ''}`;
                    option.textContent = status.charAt(0).toUpperCase() + status.slice(1);
                    option.disabled = status === statusContext.currentStatus;
                    option.addEventListener('click', () => updateStatus(status));
                    container.appendChild(option);
                });
            }

            function openStatusPicker(trigger) {
                const orderId = String(trigger.dataset.orderId || '');
                const contextType = String(trigger.dataset.contextType || (trigger.dataset.customerId ? 'customer' : 'table'));
                const contextId = contextType === 'customer'
                    ? String(trigger.dataset.customerId || '')
                    : String(trigger.dataset.tableId || '');
                const panel = document.querySelector(`[data-restaurant-status-panel="${orderId}"]`);
                const optionsContainer = panel?.querySelector(`[data-restaurant-status-options="${orderId}"]`);
                const alreadyOpen = statusContext?.orderId === orderId && panel && !panel.hidden;

                closeStatusPicker();

                if (alreadyOpen || !orderId || !panel || !optionsContainer) {
                    return;
                }

                statusContext = {
                    orderId,
                    contextType,
                    contextId,
                    currentStatus: String(trigger.dataset.currentStatus || ''),
                    trigger,
                };

                renderStatusOptions(optionsContainer);
                panel.hidden = false;
                trigger.setAttribute('aria-expanded', 'true');
                panel.scrollIntoView({ block: 'nearest' });
            }

            async function submitBill() {
                if (!billContext || !billForm) {
                    return;
                }

                const validation = syncBillSummary();
                if (validation.message) {
                    return;
                }

                const contextType = billContext.type === 'customer' ? 'customer' : 'table';
                const contextId = String(billContext.id);
                const url = contextType === 'customer'
                    ? customerBillUrlTemplate.replace('__CUSTOMER__', contextId)
                    : billUrlTemplate.replace('__TABLE__', contextId);

                try {
                    billSubmitButton?.setAttribute('disabled', 'disabled');

                    const response = await window.axios.post(url, new FormData(billForm), {
                        headers: {
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                    });

                    (response.data.cleared_order_ids || []).forEach((orderId) => {
                        document.getElementById(`restaurant-order-row-${orderId}`)?.remove();
                    });

                    ensureEmptyState(contextType, contextId);
                    updateTableVisuals(response.data.table);
                    updateCustomerVisuals(response.data.customer);
                    updateSummary(response.data.summary);
                    if (contextType === 'customer') {
                        setSelectedCustomer(contextId);
                    } else {
                        setSelectedTable(contextId);
                    }
                    closeBillModal();
                    showFeedback(response.data.message || 'Orders billed successfully.');
                } catch (error) {
                    let message = error?.response?.data?.message || 'Could not bill these orders.';
                    const firstError = Object.values(error?.response?.data?.errors || {})[0];
                    if (Array.isArray(firstError) && firstError[0]) {
                        message = firstError[0];
                    }
                    showFeedback(message, 'error');
                } finally {
                    billSubmitButton?.removeAttribute('disabled');
                }
            }

            async function updateStatus(status) {
                if (!statusContext) {
                    return;
                }

                const url = statusUpdateUrlTemplate.replace('__ORDER__', statusContext.orderId);

                try {
                    statusContext.trigger?.setAttribute('disabled', 'disabled');

                    const response = await window.axios.post(url, {
                        status,
                    }, {
                        headers: {
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                    });

                    applyOrderStatus(response.data.order);
                    updateTableVisuals(response.data.table);
                    updateCustomerVisuals(response.data.customer);
                    updateSummary(response.data.summary);
                    closeStatusPicker();
                    showFeedback(response.data.message || 'Restaurant order status updated successfully.');
                } catch (error) {
                    showFeedback(error?.response?.data?.message || 'Could not update restaurant order status.', 'error');
                } finally {
                    statusContext?.trigger?.removeAttribute('disabled');
                }
            }

            async function submitOrder(form) {
                const contextType = String(form.dataset.contextType || (form.dataset.customerId ? 'customer' : 'table'));
                const contextId = String(form.dataset.contextId || form.dataset.customerId || form.dataset.tableId || '');
                const itemSelect = form.querySelector('.restaurant-item-select');
                const qtyInput = form.querySelector('.restaurant-qty-input');
                const noteInput = form.querySelector('textarea[name="notes"]');
                const submitButton = form.querySelector('button[type="submit"]');

                try {
                    submitButton?.setAttribute('disabled', 'disabled');

                    const response = await window.axios.post(form.action, new FormData(form), {
                        headers: {
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                    });

                    prependOrder(response.data.order);
                    updateTableVisuals(response.data.table);
                    updateCustomerVisuals(response.data.customer);
                    updateSummary(response.data.summary);
                    if (contextType === 'customer') {
                        setSelectedCustomer(contextId);
                    } else {
                        setSelectedTable(contextId);
                    }
                    showFeedback(response.data.message || 'Order added successfully.');

                    if (qtyInput) {
                        qtyInput.value = '1';
                    }

                    if (noteInput) {
                        noteInput.value = '';
                    }

                    if (itemSelect) {
                        const $item = window.jQuery(itemSelect);
                        $item.val('').trigger('change.select2');
                        window.setTimeout(() => $item.select2('open'), 0);
                    }
                } catch (error) {
                    let message = error?.response?.data?.message || 'Could not add order.';
                    const firstError = Object.values(error?.response?.data?.errors || {})[0];
                    if (Array.isArray(firstError) && firstError[0]) {
                        message = firstError[0];
                    }
                    showFeedback(message, 'error');
                } finally {
                    submitButton?.removeAttribute('disabled');
                }
            }

            itemSelects.each(function () {
                const $select = window.jQuery(this);
                const contextType = String($select.data('context-type') || ($select.data('customer-id') ? 'customer' : 'table'));
                const contextId = String($select.data('context-id') || $select.data('customer-id') || $select.data('table-id') || '');
                const qtyInput = document.querySelector(`.restaurant-qty-input[data-context-type="${contextType}"][data-context-id="${contextId}"]`);

                $select.select2({
                    width: '100%',
                    placeholder: 'Select item',
                    dropdownParent: window.jQuery(document.body),
                });

                $select.on('select2:select', () => {
                    if (contextType === 'customer') {
                        setSelectedCustomer(contextId);
                    } else {
                        setSelectedTable(contextId);
                    }
                    qtyInput?.focus();
                    qtyInput?.select();
                });
            });

            document.querySelectorAll('.restaurant-qty-input').forEach((input) => {
                input.addEventListener('focus', () => input.select());
                input.addEventListener('keydown', (event) => {
                    if (event.key !== 'Enter') {
                        return;
                    }

                    event.preventDefault();
                    const form = input.closest('[data-restaurant-order-form]');
                    if (form) {
                        submitOrder(form);
                    }
                });
            });

            document.querySelectorAll('[data-restaurant-order-form]').forEach((form) => {
                form.addEventListener('submit', (event) => {
                    event.preventDefault();
                    submitOrder(form);
                });
            });

            document.querySelectorAll('[data-restaurant-context-trigger]').forEach((trigger) => {
                trigger.addEventListener('click', (event) => {
                    event.preventDefault();
                    const context = trigger.dataset.restaurantContextTrigger;
                    if (context) {
                        setActiveContext(context);
                    }
                });
            });

            document.querySelectorAll('[data-table-trigger]').forEach((trigger) => {
                trigger.addEventListener('click', (event) => {
                    event.preventDefault();
                    const tableId = trigger.dataset.tableTrigger;
                    if (tableId) {
                        setActiveContext('tables', { syncUrl: false });
                        setSelectedTable(tableId);
                    }
                });
            });

            document.querySelectorAll('[data-customer-trigger]').forEach((trigger) => {
                trigger.addEventListener('click', (event) => {
                    event.preventDefault();
                    const customerId = trigger.dataset.customerTrigger;
                    if (customerId) {
                        setActiveContext('customers', { syncUrl: false });
                        setSelectedCustomer(customerId);
                    }
                });
            });

            document.querySelectorAll('[data-open-bill-modal]').forEach((trigger) => {
                trigger.addEventListener('click', () => {
                    const target = parseBillTarget(trigger.dataset.openBillModal);
                    if (target.id) {
                        if (target.type === 'customer') {
                            setSelectedCustomer(target.id);
                        } else {
                            setSelectedTable(target.id);
                        }
                        openBillModal(trigger.dataset.openBillModal);
                    }
                });
            });

            billAddPaymentButton?.addEventListener('click', () => {
                addBillPaymentRow({
                    account_id: '',
                    amount: '',
                    cheque_number: '',
                });
                syncBillSummary();
            });

            billPayments?.addEventListener('input', (event) => {
                if (event.target.closest('.restaurant-bill-payment-control')) {
                    syncBillSummary();
                }
            });

            billPayments?.addEventListener('change', (event) => {
                if (event.target.closest('.restaurant-bill-payment-control')) {
                    syncBillSummary();
                }
            });

            billTipInput?.addEventListener('input', () => {
                syncBillSummary();
            });

            billPayments?.addEventListener('click', (event) => {
                const removeButton = event.target.closest('[data-remove-bill-payment]');
                if (!removeButton) {
                    return;
                }

                removeButton.closest('[data-bill-payment-row]')?.remove();
                syncBillSummary();
            });

            billForm?.addEventListener('submit', (event) => {
                event.preventDefault();
                submitBill();
            });

            document.addEventListener('click', (event) => {
                const statusTrigger = event.target.closest('[data-status-trigger]');
                if (statusTrigger) {
                    event.preventDefault();
                    openStatusPicker(statusTrigger);
                    return;
                }

                if (event.target.closest('[data-bill-modal-close]')) {
                    closeBillModal();
                    return;
                }

                if (statusContext && !event.target.closest('[data-restaurant-status-panel]')) {
                    closeStatusPicker();
                }
            });

            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') {
                    closeStatusPicker();
                    closeBillModal();
                }
            });

                if (selectedCustomerId) {
                    setSelectedCustomer(selectedCustomerId);
                }

                if (selectedTableId) {
                    setSelectedTable(selectedTableId);
                }
            }

            function bootstrapRestaurantDashboard() {
                initializeRestaurantDashboard();
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', bootstrapRestaurantDashboard, { once: true });
            } else {
                bootstrapRestaurantDashboard();
            }
        })();
    </script>
@endsection
