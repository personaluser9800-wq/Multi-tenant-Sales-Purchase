@extends('super-admin.layout')

@section('page_kicker', 'Billing')
@section('page_title', 'Billing Settings')
@section('page_subtitle', 'Manage subscription pricing, module add-ons, and the QR/account payment methods tenants use for manual renewals.')

@section('page_actions')
    <a href="{{ route('super-admin.dashboard') }}" class="sa-button sa-button-secondary">Dashboard</a>
    <a href="{{ route('super-admin.tenants.index') }}" class="sa-button sa-button-primary">Tenants</a>
@endsection

@section('content')
    <div class="space-y-6">
        <section class="grid gap-4 lg:grid-cols-3">
            <div class="sa-panel rounded-2xl p-5">
                <p class="text-xs font-bold uppercase tracking-wide text-slate-400">Base Monthly Price</p>
                <p class="mt-3 font-mono text-3xl font-semibold text-slate-950">{{ number_format((float) $billingSettings->base_monthly_price, 2) }}</p>
                <p class="mt-2 text-sm text-slate-500">Prorated by requested renewal days.</p>
            </div>
            <div class="sa-panel rounded-2xl p-5">
                <p class="text-xs font-bold uppercase tracking-wide text-slate-400">Module Add-ons</p>
                <p class="mt-3 font-mono text-3xl font-semibold text-slate-950">{{ number_format(count($modules)) }}</p>
                <p class="mt-2 text-sm text-slate-500">Priced per month and billed as add-ons.</p>
            </div>
            <div class="sa-panel rounded-2xl p-5">
                <p class="text-xs font-bold uppercase tracking-wide text-slate-400">Payment Methods</p>
                <p class="mt-3 font-mono text-3xl font-semibold text-slate-950">{{ number_format($paymentMethods->count()) }}</p>
                <p class="mt-2 text-sm text-slate-500">{{ number_format($paymentMethods->where('is_active', true)->count()) }} active methods.</p>
            </div>
        </section>

        <section class="sa-panel rounded-2xl p-5">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h2 class="text-base font-semibold text-slate-950">Monthly Pricing</h2>
                    <p class="mt-1 text-sm text-slate-500">Set the base subscription price and per-module monthly add-on prices.</p>
                </div>
            </div>

            <form method="POST" action="{{ route('super-admin.billing.pricing.update') }}" class="mt-5 space-y-5">
                @csrf
                @method('PATCH')
                <div class="max-w-sm">
                    <label for="base_monthly_price" class="block text-sm font-semibold text-slate-700">Base Monthly Price</label>
                    <input id="base_monthly_price" name="base_monthly_price" type="number" step="0.01" min="0" value="{{ old('base_monthly_price', $billingSettings->base_monthly_price) }}" class="sa-control mt-1 w-full">
                </div>
                <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($modules as $moduleKey => $module)
                        <div>
                            <label for="module_price_{{ $moduleKey }}" class="block text-sm font-semibold text-slate-700">{{ $module['label'] }}</label>
                            <p class="mt-1 min-h-10 text-xs leading-5 text-slate-500">{{ $module['description'] }}</p>
                            <input id="module_price_{{ $moduleKey }}" name="module_prices[{{ $moduleKey }}]" type="number" step="0.01" min="0" value="{{ old("module_prices.$moduleKey", $modulePrices[$moduleKey] ?? 0) }}" class="sa-control mt-2 w-full">
                        </div>
                    @endforeach
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="sa-button sa-button-primary">Save Prices</button>
                </div>
            </form>
        </section>

        <section class="grid gap-6 xl:grid-cols-[minmax(0,460px)_1fr]">
            <div class="sa-panel rounded-2xl p-5">
                <h2 class="text-base font-semibold text-slate-950">Add Payment Method</h2>
                <p class="mt-1 text-sm text-slate-500">Upload a QR image or add account details tenants can use for manual payment.</p>
                <form method="POST" action="{{ route('super-admin.billing.payment-methods.store') }}" enctype="multipart/form-data" class="mt-5 space-y-4">
                    @csrf
                    <div>
                        <label class="block text-sm font-semibold text-slate-700">Name</label>
                        <input name="name" value="{{ old('name') }}" required maxlength="120" class="sa-control mt-1 w-full" placeholder="eSewa, Bank Account, Khalti">
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="block text-sm font-semibold text-slate-700">Account Name</label>
                            <input name="account_name" value="{{ old('account_name') }}" maxlength="160" class="sa-control mt-1 w-full">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-slate-700">Account Number</label>
                            <input name="account_number" value="{{ old('account_number') }}" maxlength="160" class="sa-control mt-1 w-full">
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-slate-700">QR Image</label>
                        <input name="qr" type="file" accept="image/*" class="sa-control mt-1 w-full">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-slate-700">Instructions</label>
                        <textarea name="instructions" rows="3" maxlength="1000" class="sa-control mt-1 w-full" placeholder="Tell tenants what remarks/reference to use.">{{ old('instructions') }}</textarea>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                            <input type="checkbox" name="is_active" value="1" checked class="h-4 w-4 rounded border-slate-300 text-indigo-600">
                            Active
                        </label>
                        <input name="sort_order" type="number" min="0" value="{{ old('sort_order', 0) }}" class="sa-control w-28" aria-label="Sort order">
                    </div>
                    <button type="submit" class="sa-button sa-button-primary w-full">Add Method</button>
                </form>
            </div>

            <div class="sa-panel overflow-hidden rounded-2xl">
                <div class="border-b border-slate-200 px-5 py-4">
                    <h2 class="text-base font-semibold text-slate-950">Payment Methods</h2>
                    <p class="mt-1 text-sm text-slate-500">Keep QR/account details current for tenants buying renewal days.</p>
                </div>

                <div class="divide-y divide-slate-100">
                    @forelse ($paymentMethods as $method)
                        <form method="POST" action="{{ route('super-admin.billing.payment-methods.update', $method) }}" enctype="multipart/form-data" class="grid gap-4 px-5 py-5 2xl:grid-cols-[140px_minmax(0,1fr)]">
                            @csrf
                            @method('PATCH')
                            <div>
                                @if ($method->qr_path)
                                    <img src="{{ asset('storage/'.$method->qr_path) }}" alt="{{ $method->name }} QR" class="h-32 w-32 rounded-xl border border-slate-200 object-cover">
                                @else
                                    <div class="flex h-32 w-32 items-center justify-center rounded-xl border border-dashed border-slate-300 bg-slate-50 text-xs font-semibold text-slate-400">No QR</div>
                                @endif
                            </div>
                            <div class="space-y-4">
                                <div class="grid gap-4 lg:grid-cols-2">
                                    <div>
                                        <label class="block text-sm font-semibold text-slate-700">Name</label>
                                        <input name="name" value="{{ old('name', $method->name) }}" required maxlength="120" class="sa-control mt-1 w-full">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-slate-700">Account Name</label>
                                        <input name="account_name" value="{{ old('account_name', $method->account_name) }}" maxlength="160" class="sa-control mt-1 w-full">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-slate-700">Account Number</label>
                                        <input name="account_number" value="{{ old('account_number', $method->account_number) }}" maxlength="160" class="sa-control mt-1 w-full">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-semibold text-slate-700">Replace QR</label>
                                        <input name="qr" type="file" accept="image/*" class="sa-control mt-1 w-full">
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-sm font-semibold text-slate-700">Instructions</label>
                                    <textarea name="instructions" rows="2" maxlength="1000" class="sa-control mt-1 w-full">{{ old('instructions', $method->instructions) }}</textarea>
                                </div>
                                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                    <div class="flex items-center gap-4">
                                        <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                                            <input type="checkbox" name="is_active" value="1" @checked($method->is_active) class="h-4 w-4 rounded border-slate-300 text-indigo-600">
                                            Active
                                        </label>
                                        <input name="sort_order" type="number" min="0" value="{{ old('sort_order', $method->sort_order) }}" class="sa-control w-28" aria-label="Sort order">
                                    </div>
                                    <button type="submit" class="sa-button sa-button-primary">Save Method</button>
                                </div>
                            </div>
                        </form>
                    @empty
                        <p class="px-5 py-8 text-sm text-slate-500">No payment methods configured yet.</p>
                    @endforelse
                </div>
            </div>
        </section>
    </div>
@endsection
