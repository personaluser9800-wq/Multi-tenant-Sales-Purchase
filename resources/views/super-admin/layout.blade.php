<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? trim($__env->yieldContent('page_title', 'Super Admin')).' | LedgerApp' }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>
        [x-cloak] { display: none !important; }
        .sa-shell-link { display: flex; align-items: center; gap: 0.75rem; border-radius: 0.75rem; padding: 0.625rem 0.75rem; font-size: 0.875rem; font-weight: 600; color: rgb(71 85 105); transition: background-color 150ms ease, color 150ms ease; }
        .sa-shell-link:hover { background: rgb(248 250 252); color: rgb(15 23 42); }
        .sa-shell-link-active { background: rgb(238 242 255); color: rgb(67 56 202); }
        .sa-panel { border: 1px solid rgb(226 232 240); background: white; box-shadow: 0 1px 2px rgb(15 23 42 / 0.04); }
        .sa-control { border: 1px solid rgb(203 213 225); border-radius: 0.75rem; padding: 0.625rem 0.75rem; font-size: 0.875rem; outline: none; }
        .sa-control:focus { border-color: rgb(99 102 241); box-shadow: 0 0 0 3px rgb(199 210 254 / 0.65); }
        .sa-button { display: inline-flex; align-items: center; justify-content: center; border-radius: 0.75rem; padding: 0.625rem 0.9rem; font-size: 0.875rem; font-weight: 700; transition: background-color 150ms ease, border-color 150ms ease, color 150ms ease; }
        .sa-button-primary { background: rgb(79 70 229); color: white; }
        .sa-button-primary:hover { background: rgb(67 56 202); }
        .sa-button-secondary { border: 1px solid rgb(203 213 225); color: rgb(51 65 85); background: white; }
        .sa-button-secondary:hover { background: rgb(248 250 252); }
        .sa-table-th { padding: 0.75rem 1rem; text-align: left; font-size: 0.7rem; font-weight: 800; letter-spacing: 0.08em; text-transform: uppercase; color: rgb(100 116 139); }
        .sa-table-td { padding: 0.875rem 1rem; vertical-align: top; }
    </style>
</head>
<body class="min-h-screen bg-slate-50 text-slate-800" x-data="{ sidebarOpen: false }">
    @php
        $navItems = [
            ['label' => 'Dashboard', 'route' => 'super-admin.dashboard', 'active' => 'super-admin.dashboard', 'initial' => 'D'],
            ['label' => 'Tenants', 'route' => 'super-admin.tenants.index', 'active' => 'super-admin.tenants.*', 'initial' => 'T'],
            ['label' => 'Billing', 'route' => 'super-admin.billing.index', 'active' => 'super-admin.billing.*', 'initial' => 'B'],
        ];
    @endphp

    <div class="min-h-screen lg:flex">
        <div class="fixed inset-0 z-40 bg-slate-900/40 lg:hidden" x-cloak x-show="sidebarOpen" x-transition.opacity @click="sidebarOpen = false"></div>

        <aside class="fixed inset-y-0 left-0 z-50 flex w-72 -translate-x-full flex-col border-r border-slate-200 bg-white transition-transform duration-200 lg:sticky lg:top-0 lg:h-screen lg:translate-x-0" :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'">
            <div class="border-b border-slate-200 px-5 py-5">
                <a href="{{ route('super-admin.dashboard') }}" class="flex items-center gap-3">
                    <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-indigo-600 text-sm font-bold text-white">LA</span>
                    <span>
                        <span class="block text-base font-semibold text-slate-950">LedgerApp</span>
                        <span class="block text-xs font-medium text-slate-500">Super Admin</span>
                    </span>
                </a>
            </div>

            <nav class="flex-1 space-y-1 px-3 py-4">
                @foreach ($navItems as $item)
                    <a href="{{ route($item['route']) }}" @class(['sa-shell-link', 'sa-shell-link-active' => request()->routeIs($item['active'])])>
                        <span @class([
                            'flex h-8 w-8 items-center justify-center rounded-lg text-xs font-bold',
                            'bg-indigo-100 text-indigo-700' => request()->routeIs($item['active']),
                            'bg-slate-100 text-slate-500' => ! request()->routeIs($item['active']),
                        ])>{{ $item['initial'] }}</span>
                        {{ $item['label'] }}
                    </a>
                @endforeach
            </nav>

            @auth('super_admin')
                <div class="border-t border-slate-200 p-4">
                    <p class="truncate text-sm font-semibold text-slate-900">{{ auth('super_admin')->user()->name }}</p>
                    <p class="mt-0.5 truncate text-xs text-slate-500">{{ auth('super_admin')->user()->email }}</p>
                    <form method="POST" action="{{ route('super-admin.logout') }}" class="mt-3">
                        @csrf
                        <button type="submit" class="sa-button sa-button-secondary w-full">Logout</button>
                    </form>
                </div>
            @endauth
        </aside>

        <div class="min-w-0 flex-1">
            <header class="sticky top-0 z-30 border-b border-slate-200 bg-white/90 backdrop-blur">
                <div class="flex min-h-16 items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
                    <div class="min-w-0">
                        <button type="button" class="sa-button sa-button-secondary mr-3 lg:hidden" @click="sidebarOpen = true">Menu</button>
                        <span class="text-sm font-semibold text-slate-500">@yield('page_kicker', 'Platform')</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <a href="{{ route('super-admin.tenants.index') }}" class="sa-button sa-button-secondary hidden sm:inline-flex">Tenants</a>
                        <a href="{{ route('super-admin.billing.index') }}" class="sa-button sa-button-primary">Billing</a>
                    </div>
                </div>
            </header>

            <main class="px-4 py-6 sm:px-6 lg:px-8">
                <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-[0.18em] text-indigo-600">@yield('page_kicker', 'Super Admin')</p>
                        <h1 class="mt-2 text-2xl font-semibold tracking-tight text-slate-950 sm:text-3xl">@yield('page_title', 'Dashboard')</h1>
                        @hasSection('page_subtitle')
                            <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-500">@yield('page_subtitle')</p>
                        @endif
                    </div>
                    @hasSection('page_actions')
                        <div class="flex flex-wrap gap-2">
                            @yield('page_actions')
                        </div>
                    @endif
                </div>

                @if (session('success'))
                    <div class="mb-5 rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm font-medium text-green-700">{{ session('success') }}</div>
                @endif

                @if (session('error'))
                    <div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">{{ session('error') }}</div>
                @endif

                @if ($errors->any())
                    <div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                        {{ $errors->first() }}
                    </div>
                @endif

                @yield('content')
            </main>
        </div>
    </div>
</body>
</html>
