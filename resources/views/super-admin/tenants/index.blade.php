@extends('super-admin.layout')

@section('content')
    <div class="app-page space-y-6">
        <div class="app-page-header flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div class="app-page-heading">
                <h2 class="app-page-title text-2xl font-semibold text-slate-900">Tenants</h2>
                <p class="app-page-subtitle mt-1 text-sm text-slate-500">Manage tenant subscription status, billing, and modules.</p>
            </div>
            <a href="{{ route('super-admin.billing.index') }}" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Billing Settings</a>
        </div>

        <div class="app-table-shell overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="overflow-x-auto">
                <table class="w-full table-fixed text-sm">
                    <thead class="bg-slate-100 text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="w-[17%] px-4 py-3 text-left">Tenant</th>
                            <th class="w-[18%] px-4 py-3 text-left">Code</th>
                            <th class="w-[9%] px-4 py-3 text-left">Status</th>
                            <th class="w-[13%] px-4 py-3 text-left">Expiry</th>
                            <th class="px-4 py-3 text-left">Default Modules</th>
                            <th class="w-40 px-4 py-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($tenants as $tenant)
                            <tr class="border-t border-slate-100">
                                <td class="break-words px-4 py-4 font-semibold text-slate-900">{{ $tenant->name }}</td>
                                <td class="break-words px-4 py-4 text-slate-600">{{ $tenant->code }}</td>
                                <td class="px-4 py-4 text-slate-600 capitalize">{{ $tenant->subscriptionStatus() }}</td>
                                <td class="px-4 py-4 text-slate-600">
                                    @if ($tenant->expires_at)
                                        {{ $tenant->expires_at->format('d M Y') }}
                                        <span class="block text-xs text-slate-400">{{ $tenant->remainingDays() }} days remaining</span>
                                    @else
                                        No expiry
                                    @endif
                                </td>
                                <td class="px-4 py-4 leading-6 text-slate-600">{{ implode(', ', array_map(fn ($module) => $moduleLabels[$module] ?? $module, $defaultModules)) }}</td>
                                <td class="w-40 px-4 py-4 text-right align-middle">
                                    <a href="{{ route('super-admin.tenants.edit', ['tenant' => $tenant, 'return_url' => request()->fullUrl()]) }}" class="inline-flex min-w-28 justify-center whitespace-nowrap rounded-xl bg-indigo-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">Tenant Detail</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
