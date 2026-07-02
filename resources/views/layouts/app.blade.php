<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=0">
    <title>{{ $title ?? 'Sales, Purchase & Ledger System' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script>
        window.bsDateConfig = @json($bsDateConfig ?? ['years' => [], 'months' => [], 'monthMap' => []]);
    </script>
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <link href="{{ asset('css/layout.css') }}?v={{ filemtime(public_path('css/layout.css')) }}" rel="stylesheet" />
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="{{ asset('js/layout.js') }}" defer></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>
<body class="min-h-screen bg-gray-50 text-gray-800" x-data="{ sidebarOpen: false }">
    @php
        $featureService = app(\App\Services\TenantFeatureService::class);
        $tenantAuthUser = auth()->user();
        $navigationItems = [
            ['label' => 'Dashboard', 'route' => 'dashboard', 'active' => 'dashboard', 'icon' => 'dashboard', 'section' => 'main'],
            ['label' => 'Procurement', 'route' => 'procurement.index', 'active' => 'procurement.*', 'icon' => 'procurement', 'section' => 'main', 'modules' => ['procurement_news']],
            ['label' => 'Parties', 'route' => 'parties.index', 'active' => 'parties.*', 'icon' => 'parties', 'section' => 'main', 'modules' => ['master_data']],
            ['label' => 'Accounts', 'route' => 'accounts.index', 'active' => 'accounts.*', 'icon' => 'accounts', 'section' => 'main', 'modules' => ['master_data']],
            ['label' => 'Employees', 'route' => 'employees.index', 'active' => 'employees.*', 'icon' => 'employees', 'section' => 'main', 'modules' => ['hr_payroll']],
            [
                'label' => 'Sales',
                'icon' => 'sales',
                'section' => 'main',
                'modules' => ['sales'],
                'group_key' => 'sales',
                'children' => [
                    ['label' => 'Add Sale', 'route' => 'sales.create', 'active' => ['sales.create']],
                    ['label' => 'Sales List', 'route' => 'sales.index', 'active' => ['sales.index', 'sales.show']],
                ],
            ],
            [
                'label' => 'Purchases',
                'icon' => 'purchases',
                'section' => 'main',
                'modules' => ['purchases'],
                'group_key' => 'purchases',
                'children' => [
                    ['label' => 'Quick Expense', 'route' => 'quick-expenses.create', 'active' => ['quick-expenses.*'], 'modules' => ['payments']],
                    ['label' => 'Add Purchase', 'route' => 'purchases.create', 'active' => ['purchases.create']],
                    ['label' => 'Purchase List', 'route' => 'purchases.index', 'active' => ['purchases.index', 'purchases.show']],
                ],
            ],
            ['label' => 'Payments', 'route' => 'payments.index', 'active' => 'payments.*', 'icon' => 'payments', 'section' => 'main', 'modules' => ['payments']],
            ['label' => 'Employee Salary', 'route' => 'employee-salaries.index', 'active' => 'employee-salaries.*', 'icon' => 'employee-salaries', 'section' => 'main', 'modules' => ['hr_payroll']],
            ['label' => 'Restaurant', 'route' => 'restaurant.index', 'active' => ['restaurant.index'], 'icon' => 'restaurant', 'section' => 'restaurant', 'modules' => ['restaurant']],
            ['label' => 'Customers', 'route' => 'restaurant.customers.index', 'active' => ['restaurant.customers.index'], 'icon' => 'parties', 'section' => 'restaurant', 'modules' => ['restaurant']],
            ['label' => 'Manage Tables', 'route' => 'restaurant.tables.index', 'active' => ['restaurant.tables.index'], 'icon' => 'restaurant', 'section' => 'restaurant', 'modules' => ['restaurant']],
            ['label' => 'Kitchen', 'route' => 'restaurant.kitchen', 'active' => ['restaurant.kitchen'], 'icon' => 'kitchen', 'section' => 'restaurant', 'modules' => ['restaurant']],
            ['label' => 'Sales Report', 'route' => 'reports.sales', 'active' => 'reports.sales', 'icon' => 'sales', 'section' => 'reports', 'modules' => ['ledger_reports']],
            ['label' => 'Purchase Report', 'route' => 'reports.purchases', 'active' => 'reports.purchases', 'icon' => 'purchases', 'section' => 'reports', 'modules' => ['ledger_reports']],
            ['label' => 'Expense Report', 'route' => 'reports.expenses', 'active' => 'reports.expenses', 'icon' => 'expense-categories', 'section' => 'reports', 'modules' => ['ledger_reports']],
            ['label' => 'Stock FIFO', 'route' => 'reports.stock-ledger', 'active' => 'reports.stock-ledger', 'icon' => 'items', 'section' => 'reports', 'modules' => ['inventory']],
            ['label' => 'Cashbook', 'route' => 'reports.cashbook', 'active' => 'reports.cashbook', 'icon' => 'cashbook', 'section' => 'reports', 'modules' => ['ledger_reports']],
            ['label' => 'Profit / Loss', 'route' => 'reports.profit-loss', 'active' => 'reports.profit-loss', 'icon' => 'profit-loss', 'section' => 'reports', 'modules' => ['ledger_reports']],
            ['label' => 'Billing', 'route' => 'billing.index', 'active' => 'billing.*', 'icon' => 'payments', 'section' => 'settings'],
            ['label' => 'Items', 'route' => 'items.index', 'active' => 'items.*', 'icon' => 'items', 'section' => 'settings', 'modules' => ['inventory']],
            ['label' => 'Expense Categories', 'route' => 'expense-categories.index', 'active' => 'expense-categories.*', 'icon' => 'expense-categories', 'section' => 'settings', 'modules' => ['master_data']],
        ];

        if ($tenantAuthUser?->isAdmin()) {
            $navigationItems[] = ['label' => 'Settings', 'route' => 'settings.index', 'active' => 'settings.*', 'icon' => 'settings', 'section' => 'settings', 'modules' => ['master_data', 'inventory', 'hr_payroll']];
        }

        $navigationItems = collect($navigationItems)
            ->map(function (array $item) use ($featureService, $tenantAuthUser) {
                $requiredModules = $item['modules'] ?? [];
                if ($requiredModules !== [] && ! $featureService->tenantHasAny($tenantAuthUser, $requiredModules)) {
                    return null;
                }

                if (isset($item['children'])) {
                    $children = collect($item['children'])
                        ->map(function (array $child) use ($featureService, $tenantAuthUser) {
                            $requiredChildModules = $child['modules'] ?? [];

                            if ($requiredChildModules !== [] && ! $featureService->tenantHasAny($tenantAuthUser, $requiredChildModules)) {
                                return null;
                            }

                            return $child;
                        })
                        ->filter()
                        ->values()
                        ->all();

                    if ($children === []) {
                        return null;
                    }

                    $item['children'] = $children;
                }

                return $item;
            })
            ->filter()
            ->values()
            ->all();

        $flatNavigationItems = collect($navigationItems)
            ->flatMap(function (array $item) {
                if (isset($item['children'])) {
                    return collect($item['children'])->map(function (array $child) use ($item) {
                        $child['section'] = $item['section'] ?? 'main';
                        $child['icon'] = $child['icon'] ?? ($item['icon'] ?? 'dashboard');

                        return $child;
                    });
                }

                return [$item];
            })
            ->values();

        $currentNav = $flatNavigationItems
            ->first(fn (array $item) => request()->routeIs($item['active']));

        if (! $currentNav) {
            if (request()->routeIs('parties.ledger') && $featureService->tenantHasAny($tenantAuthUser, ['master_data'])) {
                $currentNav = ['label' => 'Parties', 'route' => 'parties.index'];
            } elseif (request()->routeIs('accounts.ledger') && $featureService->tenantHasAny($tenantAuthUser, ['master_data'])) {
                $currentNav = ['label' => 'Accounts', 'route' => 'accounts.index'];
            }
        }

        $routeName = request()->route()?->getName();
        $routeSegments = $routeName ? explode('.', $routeName) : [];

        $breadcrumbs = [
            ['label' => 'Dashboard', 'url' => route('dashboard')],
        ];

        if ($routeName === 'accounts.ledger' && ($ledgerAccount = request()->route('account'))) {
            $breadcrumbs[] = ['label' => 'Accounts', 'url' => route('accounts.index')];
            $breadcrumbs[] = ['label' => $ledgerAccount->name, 'url' => route('accounts.show', $ledgerAccount)];
            $breadcrumbs[] = ['label' => 'Ledger', 'url' => null];
        } elseif ($routeName === 'parties.ledger' && ($ledgerParty = request()->route('party'))) {
            $breadcrumbs[] = ['label' => 'Parties', 'url' => route('parties.index')];
            $breadcrumbs[] = ['label' => $ledgerParty->name, 'url' => route('parties.show', $ledgerParty)];
            $breadcrumbs[] = ['label' => 'Ledger', 'url' => null];
        } elseif (! empty($routeSegments) && $routeSegments[0] !== 'dashboard') {
            $resourceLabel = $currentNav['label'] ?? ucfirst(str_replace('_', ' ', $routeSegments[0]));
            $resourceRoute = $currentNav['route'] ?? 'dashboard';

            $breadcrumbs[] = ['label' => $resourceLabel, 'url' => route($resourceRoute)];

            $action = $routeSegments[1] ?? null;
            if ($action === 'create') {
                $breadcrumbs[] = ['label' => "New {$resourceLabel}", 'url' => null];
            } elseif ($action === 'edit') {
                $breadcrumbs[] = ['label' => "Edit {$resourceLabel}", 'url' => null];
            } elseif ($action === 'show') {
                $breadcrumbs[] = ['label' => "{$resourceLabel} Detail", 'url' => null];
            }
        }
    @endphp

    <div class="app-shell flex min-h-screen">
        <aside class="hidden w-72 shrink-0 overflow-hidden border-r border-gray-200 bg-white lg:flex lg:flex-col lg:sticky lg:top-0 lg:h-screen">
            <div class="border-b border-gray-200 px-6 py-6">
                <a href="{{ route('dashboard') }}" class="text-2xl font-semibold text-indigo-600">LedgerApp</a>
                <p class="mt-2 text-sm text-gray-500">Sales, purchase, and ledger control in one place.</p>
            </div>
            <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain pb-24">
                @include('partials.navigation-links', ['items' => $navigationItems, 'variant' => 'vertical'])
                @auth
                    <div class="border-t border-gray-200 px-6 py-4">
                        <p class="text-sm font-semibold text-gray-800">{{ auth()->user()->name }}</p>
                        <p class="mt-0.5 text-xs text-gray-500">{{ auth()->user()->email }}</p>
                        <form method="POST" action="{{ route('logout') }}" class="mt-3">
                            @csrf
                            <button type="submit" class="w-full rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 transition hover:border-red-300 hover:text-red-600">Logout</button>
                        </form>
                    </div>
                @endauth
            </div>
        </aside>

        <div class="fixed inset-0 z-40 bg-gray-900/40 lg:hidden" x-show="sidebarOpen" x-transition.opacity @click="sidebarOpen = false"></div>
        <aside class="fixed inset-y-0 left-0 z-50 flex w-72 max-w-[85vw] -translate-x-full flex-col overflow-hidden border-r border-gray-200 bg-white transition-transform duration-200 lg:hidden" :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'">
            <div class="flex items-start justify-between border-b border-gray-200 px-5 py-5">
                <div>
                    <a href="{{ route('dashboard') }}" class="ledger-brand-pill">LedgerApp</a>
                    <p class="mt-2 text-sm text-gray-500">Sales, purchase, and ledger control.</p>
                </div>
                <button type="button" class="rounded-lg p-2 text-gray-400 hover:bg-gray-100" @click="sidebarOpen = false" aria-label="Close menu">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-6 h-6">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain pb-24">
                @include('partials.navigation-links', ['items' => $navigationItems, 'variant' => 'vertical'])
                @auth
                    <div class="border-t border-gray-200 px-5 py-4">
                        <p class="text-sm font-semibold text-gray-800">{{ auth()->user()->name }}</p>
                        <p class="mt-0.5 text-xs text-gray-500">{{ auth()->user()->email }}</p>
                        <form method="POST" action="{{ route('logout') }}" class="mt-3">
                            @csrf
                            <button type="submit" class="w-full rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 transition hover:border-red-300 hover:text-red-600">Logout</button>
                        </form>
                    </div>
                @endauth
            </div>
        </aside>

        <div class="min-w-0 flex-1">
            <header class="app-mobile-header sticky top-0 z-30 lg:hidden">
                <div class="app-mobile-header-bar">
                    <div class="app-mobile-brand">
                        <a href="{{ route('dashboard') }}" class="app-mobile-brand-title">LedgerApp</a>
                        <p class="app-mobile-brand-copy">Sales, Purchase & Ledger System</p>
                    </div>
                    <div class="app-mobile-actions">
                        @auth
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="app-mobile-action app-mobile-action-secondary">Logout</button>
                            </form>
                        @endauth
                        <button type="button" class="app-mobile-action app-mobile-action-primary" @click="sidebarOpen = true">Menu</button>
                    </div>
                </div>
            </header>

            <main class="app-main-shell mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 sm:py-8 xl:px-8">
                <div class="app-breadcrumb-card mb-5 rounded-lg border border-gray-200 bg-white px-4 py-3 text-sm text-gray-600">
                    <nav class="flex flex-wrap items-center gap-2" aria-label="Breadcrumb">
                        @foreach ($breadcrumbs as $breadcrumb)
                            @if ($loop->index > 0)
                                <span class="text-gray-400">/</span>
                            @endif

                            @if ($breadcrumb['url'])
                                <a href="{{ $breadcrumb['url'] }}" class="font-medium text-indigo-600 hover:text-indigo-700">{{ $breadcrumb['label'] }}</a>
                            @else
                                <span class="font-semibold text-gray-800">{{ $breadcrumb['label'] }}</span>
                            @endif
                        @endforeach
                    </nav>
                </div>

                @if (session('success'))
                    <div class="mb-6 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700">{{ session('success') }}</div>
                @endif
                @if (session('error'))
                    <div class="mb-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ session('error') }}</div>
                @endif
                @if (($tenant = auth()->user()?->tenant) && $tenant->expires_at)
                    @php($subscriptionStatus = $tenant->subscriptionStatus())
                    <div @class([
                        'mb-6 rounded-lg border px-4 py-3 text-sm',
                        'border-green-200 bg-green-50 text-green-700' => $subscriptionStatus === 'active',
                        'border-amber-200 bg-amber-50 text-amber-800' => $subscriptionStatus === 'grace',
                        'border-red-200 bg-red-50 text-red-700' => in_array($subscriptionStatus, ['locked', 'blocked'], true),
                    ])>
                        @if ($subscriptionStatus === 'active')
                            {{ $tenant->remainingDays() }} days remaining in this tenant subscription.
                        @elseif ($subscriptionStatus === 'grace')
                            Subscription expired. {{ $tenant->graceDaysRemaining() }} grace days remain for sales and purchase bill entry only.
                        @elseif ($subscriptionStatus === 'blocked')
                            {{ $tenant->block_message ?: 'This tenant has been blocked. Please contact support.' }}
                        @else
                            Subscription expired more than 30 days ago. Renew to continue.
                        @endif
                        <a href="{{ route('billing.index') }}" class="ml-2 font-semibold underline">Billing</a>
                    </div>
                @endif
                @if ($errors->any())
                    <div class="mb-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                        <p class="font-semibold">Please fix the following issues:</p>
                        <ul class="mt-2 list-disc pl-5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                @yield('content')
            </main>
        </div>
    </div>

    @include('partials.quick-party-entry')
    @include('partials.quick-item-entry')
    @stack('scripts')
</body>
</html>
