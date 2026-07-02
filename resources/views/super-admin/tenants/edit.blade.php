@extends('super-admin.layout')

@section('page_kicker', 'Tenant Detail')
@section('page_title', $tenant->name)
@section('page_subtitle')
    {{ $tenant->code }} · Manage subscription, modules, users, access status, and manual payment approvals.
@endsection

@section('page_actions')
    <a href="{{ request('return_url', route('super-admin.tenants.index')) }}" class="sa-button sa-button-secondary">Back</a>
    <a href="{{ route('super-admin.billing.index') }}" class="sa-button sa-button-primary">Billing Settings</a>
@endsection

@section('content')
    <div class="grid gap-6 xl:grid-cols-[320px_minmax(0,1fr)]">
        <aside class="space-y-4 xl:sticky xl:top-24 xl:self-start">
            <section class="sa-panel rounded-2xl p-5">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="truncate text-lg font-semibold text-slate-950">{{ $tenant->name }}</p>
                        <p class="mt-1 font-mono text-xs text-slate-500">{{ $tenant->code }}</p>
                    </div>
                    @include('super-admin.partials.status-badge', ['status' => $tenant->subscriptionStatus()])
                </div>

                <dl class="mt-5 space-y-3 text-sm">
                    <div class="flex justify-between gap-3">
                        <dt class="text-slate-500">Expiry</dt>
                        <dd class="text-right font-medium text-slate-900">{{ $tenant->expires_at?->format('d M Y') ?? 'No expiry' }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-slate-500">Remaining</dt>
                        <dd class="text-right font-medium text-slate-900">
                            @if ($tenant->expires_at && ! $tenant->isExpired())
                                {{ $tenant->remainingDays() }} days
                            @elseif ($tenant->isInGracePeriod())
                                {{ $tenant->graceDaysRemaining() }} grace days
                            @elseif ($tenant->isLockedForExpiry())
                                Locked
                            @else
                                Not set
                            @endif
                        </dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-slate-500">Users</dt>
                        <dd class="font-mono font-semibold text-slate-900">{{ number_format($tenant->users->count()) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-slate-500">Invoices</dt>
                        <dd class="font-mono font-semibold text-slate-900">{{ number_format($tenant->subscriptionInvoices->count()) }}</dd>
                    </div>
                </dl>

                @if ($tenant->isBlocked())
                    <div class="mt-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                        {{ $tenant->block_message }}
                    </div>
                @endif
            </section>

            <section class="sa-panel rounded-2xl p-5">
                <h2 class="text-sm font-bold uppercase tracking-wide text-slate-400">Quick Actions</h2>
                <div class="mt-4 grid gap-2">
                    <a href="#subscription" class="sa-button sa-button-secondary justify-start">Update Expiry</a>
                    <a href="#modules" class="sa-button sa-button-secondary justify-start">Manage Modules</a>
                    <a href="#payments" class="sa-button sa-button-secondary justify-start">Review Payments</a>
                </div>
            </section>
        </aside>

        <div class="space-y-6">
            <section class="sa-panel rounded-2xl p-5">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <div>
                        <h2 class="text-base font-semibold text-slate-950">Data Summary</h2>
                        <p class="mt-1 text-sm text-slate-500">Snapshot of tenant-owned operational records.</p>
                    </div>
                </div>
                <div class="grid gap-3 sm:grid-cols-2 2xl:grid-cols-4">
                    @foreach ($dataSummary as $label => $value)
                        <div class="rounded-xl border border-slate-200 bg-slate-50/50 px-4 py-3">
                            <p class="text-xs font-bold uppercase tracking-wide text-slate-400">{{ $label }}</p>
                            <p class="mt-2 font-mono text-xl font-semibold text-slate-950">
                                {{ is_float($value) ? number_format($value, 2) : number_format($value) }}
                            </p>
                        </div>
                    @endforeach
                </div>
            </section>

            <section id="subscription" class="grid gap-6 lg:grid-cols-2">
                <div class="sa-panel rounded-2xl p-5">
                    <h2 class="text-base font-semibold text-slate-950">Subscription</h2>
                    <p class="mt-1 text-sm text-slate-500">Set or clear the tenant expiry date.</p>
                    <form method="POST" action="{{ route('super-admin.tenants.subscription.update', $tenant) }}" class="mt-5 space-y-4">
                        @csrf
                        @method('PATCH')
                        @include('partials.return-url-input', ['returnUrl' => request('return_url')])
                        <div>
                            <label for="expires_at" class="block text-sm font-semibold text-slate-700">Expiry Date</label>
                            <input id="expires_at" name="expires_at" type="date" value="{{ old('expires_at', $tenant->expires_at?->toDateString()) }}" class="sa-control mt-1 w-full">
                        </div>
                        <button type="submit" class="sa-button sa-button-primary">Update Expiry</button>
                    </form>
                </div>

                <div class="sa-panel rounded-2xl p-5">
                    <h2 class="text-base font-semibold text-slate-950">Access Control</h2>
                    <p class="mt-1 text-sm text-slate-500">Block or restore the tenant workspace with a visible message.</p>
                    @if ($tenant->isBlocked())
                        <form method="POST" action="{{ route('super-admin.tenants.unblock', $tenant) }}" class="mt-5">
                            @csrf
                            @include('partials.return-url-input', ['returnUrl' => request('return_url')])
                            <button type="submit" class="sa-button border border-green-300 bg-white text-green-700 hover:bg-green-50">Unblock Tenant</button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('super-admin.tenants.block', $tenant) }}" class="mt-5 space-y-4">
                            @csrf
                            @include('partials.return-url-input', ['returnUrl' => request('return_url')])
                            <textarea name="block_message" rows="3" required maxlength="1000" class="sa-control w-full" placeholder="Example: Tenant blocked due to transaction of illegal substance.">{{ old('block_message') }}</textarea>
                            <button type="submit" class="sa-button bg-red-600 text-white hover:bg-red-700">Block Tenant</button>
                        </form>
                    @endif
                </div>
            </section>

            <section id="modules" class="sa-panel rounded-2xl p-5">
                <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h2 class="text-base font-semibold text-slate-950">Modules</h2>
                        <p class="mt-1 text-sm text-slate-500">Dependencies are applied automatically on save.</p>
                    </div>
                    @include('super-admin.partials.status-badge', ['status' => 'active', 'badgeLabel' => count($enabledModules).' Enabled'])
                </div>

                <form method="POST" action="{{ route('super-admin.tenants.update', $tenant) }}" class="mt-5">
                    @csrf
                    @method('PATCH')
                    @include('partials.return-url-input', ['returnUrl' => request('return_url')])

                    <div class="grid gap-3 sm:grid-cols-2 2xl:grid-cols-3">
                        @foreach ($modules as $moduleKey => $module)
                            <label class="flex min-h-24 items-start gap-3 rounded-xl border border-slate-200 px-4 py-3 transition hover:border-indigo-200 hover:bg-indigo-50/40">
                                <input type="checkbox" name="modules[]" value="{{ $moduleKey }}" @checked(in_array($moduleKey, old('modules', $enabledModules), true)) class="mt-1 h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                                <span class="min-w-0">
                                    <span class="block text-sm font-semibold text-slate-950">{{ $module['label'] }}</span>
                                    <span class="mt-1 block text-xs leading-5 text-slate-500">{{ $module['description'] }}</span>
                                    @if (! empty($module['dependencies']))
                                        <span class="mt-1 block text-xs font-medium text-amber-700">Requires: {{ implode(', ', $module['dependencies']) }}</span>
                                    @endif
                                </span>
                            </label>
                        @endforeach
                    </div>

                    <div class="mt-5 flex justify-end">
                        <button type="submit" class="sa-button sa-button-primary">Save Modules</button>
                    </div>
                </form>
            </section>

            <section class="sa-panel rounded-2xl p-5">
                <h2 class="text-base font-semibold text-slate-950">Users & Password</h2>
                <p class="mt-1 text-sm text-slate-500">Reset a tenant user password from the platform console.</p>
                <form method="POST" action="{{ route('super-admin.tenants.password.update', $tenant) }}" class="mt-5 grid gap-4 md:grid-cols-2 xl:grid-cols-[minmax(180px,1.2fr)_minmax(150px,1fr)_minmax(150px,1fr)_auto]">
                    @csrf
                    @method('PATCH')
                    @include('partials.return-url-input', ['returnUrl' => request('return_url')])
                    <div x-data="{ focused: false, selectedName: '' }"
                         x-init="if ($refs.select.options.length) selectedName = $refs.select.options[$refs.select.selectedIndex].getAttribute('data-name')"
                         class="relative min-h-12">
                        <select name="user_id" x-ref="select" required
                                @focus="focused = true" @blur="focused = false"
                                @change="selectedName = $event.target.options[$event.target.selectedIndex].getAttribute('data-name')"
                                class="absolute inset-0 z-10 h-full w-full cursor-pointer appearance-none opacity-0">
                            @foreach ($tenant->users as $user)
                                <option value="{{ $user->id }}" data-name="{{ $user->name }}">{{ $user->name }} ({{ $user->phone }})</option>
                            @endforeach
                        </select>
                        <div :class="focused ? 'border-indigo-600 ring-2 ring-indigo-100' : ''" class="sa-control pointer-events-none flex min-h-12 w-full items-center justify-between bg-white text-left">
                            <span x-text="selectedName" class="block truncate"></span>
                            <svg class="ml-3 h-4 w-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                            </svg>
                        </div>
                    </div>
                    <input name="password" type="password" required minlength="8" class="sa-control min-h-12 w-full" placeholder="New password">
                    <input name="password_confirmation" type="password" required minlength="8" class="sa-control min-h-12 w-full" placeholder="Confirm password">
                    <button type="submit" class="sa-button sa-button-primary min-h-12 whitespace-nowrap px-5 leading-normal md:col-span-2">Change Password</button>
                </form>

                <div class="mt-4 rounded-xl border border-slate-200 bg-slate-50/70 px-4 py-4">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-wide text-slate-400">Last Tenant Transaction</p>
                            @if ($latestTransaction)
                                <p class="mt-2 text-sm font-semibold text-slate-950">
                                    {{ $latestTransaction['type'] }} {{ $latestTransaction['reference'] }}
                                </p>
                                <p class="mt-3 text-xs leading-5 text-slate-500">Tenant activity, not per-user attribution.</p>
                            @else
                                <p class="mt-2 text-sm font-semibold text-slate-950">No transaction yet</p>
                                <p class="mt-1 text-xs leading-5 text-slate-500">Sales, purchases, and payments will appear here after this tenant starts transacting.</p>
                            @endif
                        </div>
                        @if ($latestTransaction)
                            <dl class="grid gap-3 text-sm sm:min-w-56 sm:grid-cols-2 sm:text-right">
                                <div>
                                    <dt class="text-xs font-bold uppercase tracking-wide text-slate-400">Date</dt>
                                    <dd class="mt-1 font-medium text-slate-900">{{ $latestTransaction['date'] }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs font-bold uppercase tracking-wide text-slate-400">Amount</dt>
                                    <dd class="mt-1 font-mono font-semibold text-slate-900">{{ number_format($latestTransaction['amount'], 2) }}</dd>
                                </div>
                            </dl>
                        @endif
                    </div>
                </div>
            </section>

            <section id="payments" class="sa-panel overflow-hidden rounded-2xl">
                <div class="border-b border-slate-200 px-5 py-4">
                    <h2 class="text-base font-semibold text-slate-950">Invoices & Payment Submissions</h2>
                    <p class="mt-1 text-sm text-slate-500">Review recent subscription invoices and approve or reject manual payment submissions.</p>
                </div>
                <div class="divide-y divide-slate-100">
                    @forelse ($tenant->subscriptionInvoices as $invoice)
                        <article class="px-5 py-5">
                            <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                                <div>
                                    <p class="font-semibold text-slate-950">{{ $invoice->invoice_number }}</p>
                                    <p class="mt-1 text-sm text-slate-500">{{ $invoice->days }} days · {{ number_format((float) $invoice->total_amount, 2) }}</p>
                                    @if ($invoice->requested_modules)
                                        <p class="mt-1 text-xs text-slate-500">Requested modules: {{ implode(', ', $invoice->requested_modules) }}</p>
                                    @endif
                                </div>
                                @include('super-admin.partials.status-badge', ['status' => $invoice->status])
                            </div>

                            <div class="mt-4 space-y-3">
                                @forelse ($invoice->paymentSubmissions as $submission)
                                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                                        <div class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                                            <div class="text-sm text-slate-600">
                                                <div class="flex flex-wrap items-center gap-2">
                                                    @include('super-admin.partials.status-badge', ['status' => $submission->status])
                                                    <span class="font-mono font-semibold text-slate-900">{{ number_format((float) $submission->amount, 2) }}</span>
                                                </div>
                                                <p class="mt-2">Method: {{ $submission->paymentMethod?->name ?? 'Not selected' }} · Reference: {{ $submission->reference ?: 'Not provided' }}</p>
                                                @if ($submission->proof_path)
                                                    <a href="{{ route('super-admin.tenants.payment-submissions.proof', [$tenant, $submission]) }}" class="mt-2 inline-block font-semibold text-indigo-600 hover:text-indigo-700" target="_blank">View proof</a>
                                                @endif
                                                @if ($submission->tenant_note)
                                                    <p class="mt-2">Tenant note: {{ $submission->tenant_note }}</p>
                                                @endif
                                                @if ($submission->admin_note)
                                                    <p class="mt-2">Admin note: {{ $submission->admin_note }}</p>
                                                @endif
                                            </div>
                                            @if ($submission->status === \App\Models\TenantPaymentSubmission::STATUS_PENDING)
                                                <div class="grid gap-3 sm:grid-cols-2 xl:w-[520px]">
                                                    <form method="POST" action="{{ route('super-admin.tenants.payment-submissions.approve', [$tenant, $submission]) }}" class="space-y-2">
                                                        @csrf
                                                        @include('partials.return-url-input', ['returnUrl' => request('return_url')])
                                                        <input name="admin_note" maxlength="1000" class="sa-control w-full" placeholder="Approval note">
                                                        <button type="submit" class="sa-button w-full border border-green-300 bg-green-600 text-white hover:bg-green-700">Approve</button>
                                                    </form>
                                                    <form method="POST" action="{{ route('super-admin.tenants.payment-submissions.reject', [$tenant, $submission]) }}" class="space-y-2">
                                                        @csrf
                                                        @include('partials.return-url-input', ['returnUrl' => request('return_url')])
                                                        <input name="admin_note" required maxlength="1000" class="sa-control w-full" placeholder="Rejection reason">
                                                        <button type="submit" class="sa-button w-full bg-red-600 text-white hover:bg-red-700">Reject</button>
                                                    </form>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                @empty
                                    <p class="rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-500">No payment submissions for this invoice.</p>
                                @endforelse
                            </div>
                        </article>
                    @empty
                        <p class="px-5 py-8 text-sm text-slate-500">No subscription invoices yet.</p>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
@endsection
