<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Super Admin Login | LedgerApp</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="{{ asset('css/layout.css') }}" rel="stylesheet" />
    <script src="{{ asset('js/layout.js') }}" defer></script>
</head>
<body class="min-h-screen bg-slate-50 text-slate-800">
    <main class="grid min-h-screen lg:grid-cols-[minmax(0,1fr)_480px]">
        <section class="hidden border-r border-slate-200 bg-white px-10 py-12 lg:flex lg:flex-col lg:justify-between">
            <div>
                <div class="flex items-center gap-3">
                    <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-indigo-600 text-sm font-bold text-white">LA</span>
                    <div>
                        <p class="text-lg font-semibold text-slate-950">LedgerApp</p>
                        <p class="text-sm text-slate-500">Platform Operations</p>
                    </div>
                </div>
                <div class="mt-20 max-w-xl">
                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-indigo-600">Super Admin Console</p>
                    <h1 class="mt-4 text-4xl font-semibold leading-tight tracking-tight text-slate-950">Manage tenant health, billing approvals, and access control.</h1>
                    <p class="mt-5 text-base leading-7 text-slate-600">A focused workspace for platform owners to monitor tenant status, subscription expiry, modules, and payment operations.</p>
                </div>
            </div>

            <div class="grid max-w-2xl grid-cols-3 gap-3">
                <div class="rounded-2xl border border-slate-200 p-4">
                    <p class="text-xs font-bold uppercase tracking-wide text-slate-400">Tenants</p>
                    <p class="mt-2 text-sm font-semibold text-slate-900">Status control</p>
                </div>
                <div class="rounded-2xl border border-slate-200 p-4">
                    <p class="text-xs font-bold uppercase tracking-wide text-slate-400">Billing</p>
                    <p class="mt-2 text-sm font-semibold text-slate-900">Manual approval</p>
                </div>
                <div class="rounded-2xl border border-slate-200 p-4">
                    <p class="text-xs font-bold uppercase tracking-wide text-slate-400">Modules</p>
                    <p class="mt-2 text-sm font-semibold text-slate-900">Access gating</p>
                </div>
            </div>
        </section>

        <section class="flex min-h-screen items-center justify-center px-4 py-10 sm:px-6">
            <div class="w-full max-w-md">
                <div class="mb-8 lg:hidden">
                    <div class="flex items-center gap-3">
                        <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-indigo-600 text-sm font-bold text-white">LA</span>
                        <div>
                            <p class="text-base font-semibold text-slate-950">LedgerApp</p>
                            <p class="text-xs text-slate-500">Super Admin</p>
                        </div>
                    </div>
                </div>

                <div class="rounded-2xl border border-slate-200 bg-white p-7 shadow-sm">
                    <p class="text-xs font-bold uppercase tracking-[0.18em] text-indigo-600">Secure Access</p>
                    <h2 class="mt-3 text-2xl font-semibold tracking-tight text-slate-950">Super Admin Login</h2>
                    <p class="mt-2 text-sm leading-6 text-slate-500">Sign in to manage platform tenants, billing, modules, and access controls.</p>

                    @if ($errors->any())
                        <div class="mt-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                            {{ $errors->first() }}
                        </div>
                    @endif

                    <form method="POST" action="{{ route('super-admin.login.store') }}" class="mt-6 space-y-5">
                        @csrf
                        <div>
                            <label for="email" class="mb-2 block text-sm font-semibold text-slate-700">Email</label>
                            <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus class="w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200">
                        </div>

                        <div>
                            <label for="password" class="mb-2 block text-sm font-semibold text-slate-700">Password</label>
                            @include('partials.password-input', [
                                'id' => 'password',
                                'name' => 'password',
                                'inputClass' => 'w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm outline-none transition focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200',
                                'inputAttributes' => [
                                    'required' => true,
                                    'autocomplete' => 'current-password',
                                ],
                            ])
                        </div>

                        <label class="flex items-center gap-2 text-sm font-medium text-slate-600">
                            <input type="checkbox" name="remember" value="1" class="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                            Remember me
                        </label>

                        <button type="submit" class="flex w-full items-center justify-center rounded-xl bg-indigo-600 px-4 py-3 text-sm font-bold text-white transition hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-300">Login</button>
                    </form>
                </div>
            </div>
        </section>
    </main>
</body>
</html>
