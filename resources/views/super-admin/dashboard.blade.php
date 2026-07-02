@extends('super-admin.layout')

@section('page_kicker', 'Operations')
@section('page_title', 'Super Admin Dashboard')
@section('page_subtitle', 'Monitor tenant health, expiring subscriptions, blocked workspaces, and pending manual payment approvals.')

@section('page_actions')
    <a href="{{ route('super-admin.tenants.index') }}" class="sa-button sa-button-secondary">View Tenants</a>
    <a href="{{ route('super-admin.billing.index') }}" class="sa-button sa-button-primary">Billing Settings</a>
@endsection

@section('content')
    <div class="space-y-6">
        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ([
                ['label' => 'Total Tenants', 'value' => $tenantCount, 'hint' => 'All workspaces'],
                ['label' => 'Active', 'value' => $activeCount, 'hint' => 'Currently usable'],
                ['label' => 'Grace / Locked', 'value' => $graceCount + $lockedCount, 'hint' => "{$graceCount} grace, {$lockedCount} locked"],
                ['label' => 'Pending Payments', 'value' => $pendingPaymentCount, 'hint' => number_format($pendingInvoiceAmount, 2).' pending invoice value'],
            ] as $metric)
                <div class="sa-panel rounded-2xl p-5">
                    <p class="text-xs font-bold uppercase tracking-wide text-slate-400">{{ $metric['label'] }}</p>
                    <p class="mt-3 font-mono text-3xl font-semibold text-slate-950">{{ number_format($metric['value']) }}</p>
                    <p class="mt-2 text-sm text-slate-500">{{ $metric['hint'] }}</p>
                </div>
            @endforeach
        </section>

        <section class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_380px]">
            <div class="sa-panel rounded-2xl">
                <div class="border-b border-slate-200 px-5 py-4">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <h2 class="text-base font-semibold text-slate-950">Pending Payment Approvals</h2>
                            <p class="mt-1 text-sm text-slate-500">Manual payments waiting for review.</p>
                        </div>
                        @include('super-admin.partials.status-badge', ['status' => 'pending_payment', 'badgeLabel' => 'Pending Payment'])
                    </div>
                </div>
                <div class="divide-y divide-slate-100">
                    @forelse ($pendingPayments as $submission)
                        <div class="flex flex-col gap-3 px-5 py-4 lg:flex-row lg:items-center lg:justify-between">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-semibold text-slate-950">{{ $submission->tenant?->name ?? 'Unknown tenant' }}</p>
                                <p class="mt-1 text-xs text-slate-500">
                                    {{ $submission->invoice?->invoice_number ?? 'No invoice' }} · {{ $submission->paymentMethod?->name ?? 'No method' }} · {{ $submission->reference ?: 'No reference' }}
                                </p>
                            </div>
                            <div class="flex items-center gap-3 lg:justify-end">
                                <span class="font-mono text-sm font-semibold text-slate-900">{{ number_format((float) $submission->amount, 2) }}</span>
                                @if ($submission->tenant)
                                    <a href="{{ route('super-admin.tenants.edit', $submission->tenant) }}" class="sa-button sa-button-secondary py-2">Review</a>
                                @endif
                            </div>
                        </div>
                    @empty
                        <p class="px-5 py-8 text-sm text-slate-500">No pending payment approvals.</p>
                    @endforelse
                </div>
            </div>

            <aside class="space-y-6">
                <div class="sa-panel rounded-2xl p-5">
                    <h2 class="text-base font-semibold text-slate-950">Tenant Health</h2>
                    <div class="mt-4 space-y-3">
                        @foreach ([
                            ['label' => 'Active', 'value' => $activeCount, 'status' => 'active'],
                            ['label' => 'Grace', 'value' => $graceCount, 'status' => 'grace'],
                            ['label' => 'Locked', 'value' => $lockedCount, 'status' => 'locked'],
                            ['label' => 'Blocked', 'value' => $blockedCount, 'status' => 'blocked'],
                        ] as $row)
                            <div class="flex items-center justify-between gap-3">
                                @include('super-admin.partials.status-badge', ['status' => $row['status'], 'badgeLabel' => $row['label']])
                                <span class="font-mono text-sm font-semibold text-slate-900">{{ number_format($row['value']) }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="sa-panel rounded-2xl p-5">
                    <h2 class="text-base font-semibold text-slate-950">Recent Tenants</h2>
                    <div class="mt-4 space-y-3">
                        @forelse ($recentTenants as $tenant)
                            <a href="{{ route('super-admin.tenants.edit', $tenant) }}" class="block rounded-xl border border-slate-100 px-3 py-2 hover:bg-slate-50">
                                <span class="block truncate text-sm font-semibold text-slate-900">{{ $tenant->name }}</span>
                                <span class="mt-0.5 block text-xs text-slate-500">{{ $tenant->created_at?->format('d M Y') ?? 'No date' }}</span>
                            </a>
                        @empty
                            <p class="text-sm text-slate-500">No tenants yet.</p>
                        @endforelse
                    </div>
                </div>
            </aside>
        </section>

        <section class="grid gap-6 xl:grid-cols-2">
            <div class="sa-panel rounded-2xl">
                <div class="border-b border-slate-200 px-5 py-4">
                    <h2 class="text-base font-semibold text-slate-950">Expiring Soon</h2>
                    <p class="mt-1 text-sm text-slate-500">Active tenants expiring in the next 14 days.</p>
                </div>
                <div class="divide-y divide-slate-100">
                    @forelse ($expiringSoon as $tenant)
                        <a href="{{ route('super-admin.tenants.edit', $tenant) }}" class="flex items-center justify-between gap-3 px-5 py-4 hover:bg-slate-50">
                            <span class="min-w-0">
                                <span class="block truncate text-sm font-semibold text-slate-950">{{ $tenant->name }}</span>
                                <span class="mt-1 block text-xs text-slate-500">{{ $tenant->code }}</span>
                            </span>
                            <span class="text-right text-sm text-slate-600">
                                {{ $tenant->expires_at?->format('d M Y') }}
                                <span class="block text-xs text-slate-400">{{ $tenant->remainingDays() }} days</span>
                            </span>
                        </a>
                    @empty
                        <p class="px-5 py-8 text-sm text-slate-500">No tenants expiring in the next 14 days.</p>
                    @endforelse
                </div>
            </div>

            <div class="sa-panel rounded-2xl">
                <div class="border-b border-slate-200 px-5 py-4">
                    <h2 class="text-base font-semibold text-slate-950">Needs Attention</h2>
                    <p class="mt-1 text-sm text-slate-500">Grace, locked, and blocked tenant workspaces.</p>
                </div>
                <div class="divide-y divide-slate-100">
                    @forelse ($attentionTenants as $tenant)
                        <a href="{{ route('super-admin.tenants.edit', $tenant) }}" class="flex items-center justify-between gap-3 px-5 py-4 hover:bg-slate-50">
                            <span class="min-w-0">
                                <span class="block truncate text-sm font-semibold text-slate-950">{{ $tenant->name }}</span>
                                <span class="mt-1 block text-xs text-slate-500">{{ $tenant->expires_at?->format('d M Y') ?? 'No expiry' }}</span>
                            </span>
                            @include('super-admin.partials.status-badge', ['status' => $tenant->subscriptionStatus()])
                        </a>
                    @empty
                        <p class="px-5 py-8 text-sm text-slate-500">No tenants need attention.</p>
                    @endforelse
                </div>
            </div>
        </section>
    </div>
@endsection
