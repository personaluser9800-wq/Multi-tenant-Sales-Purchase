@extends('layouts.app')

@section('content')
    <div class="app-page space-y-6">
        <div class="app-panel rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            <div class="flex flex-col gap-4 md:flex-row md:items-start md:justify-between">
                <div>
                    <h1 class="app-page-title text-2xl font-semibold text-gray-900">{{ $party->name }}</h1>
                    <p class="app-page-subtitle mt-1 text-sm text-gray-500">Phone: {{ $party->phone ?: 'Not provided' }}</p>
                    <p class="app-page-subtitle text-sm text-gray-500">Address: {{ $party->address ?: 'Not provided' }}</p>
                </div>
                @include('partials.balance-badge', ['balance' => $balance])
            </div>
            <div class="mt-6 grid gap-4 sm:grid-cols-3">
                <div class="app-stat-card rounded-lg bg-gray-50 p-4">
                    <p class="app-stat-label text-sm text-gray-500">Sales</p>
                    <p class="app-stat-value mt-1 text-xl font-semibold">{{ $party->sales_count }}</p>
                </div>
                <div class="app-stat-card rounded-lg bg-gray-50 p-4">
                    <p class="app-stat-label text-sm text-gray-500">Purchases</p>
                    <p class="app-stat-value mt-1 text-xl font-semibold">{{ $party->purchases_count }}</p>
                </div>
                <div class="app-stat-card rounded-lg bg-gray-50 p-4">
                    <p class="app-stat-label text-sm text-gray-500">Payments</p>
                    <p class="app-stat-value mt-1 text-xl font-semibold">{{ $party->payments_count }}</p>
                </div>
            </div>
            <div class="app-stat-card mt-4 rounded-lg bg-gray-50 p-4">
                <p class="app-stat-label text-sm text-gray-500">Opening Balance</p>
                <p class="app-stat-value mt-1 text-xl font-semibold {{ $openingBalanceSigned >= 0 ? 'text-green-600' : 'text-red-500' }}">
                    {{ number_format(abs($openingBalanceSigned), 2) }} {{ $openingBalanceSigned >= 0 ? 'Receivable' : 'Payable' }}
                </p>
            </div>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div class="app-stat-card rounded-lg bg-gray-50 p-4">
                    <p class="app-stat-label text-sm text-gray-500">Open Bad Debt</p>
                    <p class="app-stat-value mt-1 text-xl font-semibold {{ $open_bad_debt_amount > 0 ? 'text-red-600' : 'text-gray-900' }}">
                        {{ number_format($open_bad_debt_amount, 2) }}
                    </p>
                    <p class="mt-2 text-xs text-gray-500">Receivable written off and still unrecovered.</p>
                </div>
                <div class="app-stat-card rounded-lg bg-gray-50 p-4">
                    <p class="app-stat-label text-sm text-gray-500">Recovered Bad Debt</p>
                    <p class="app-stat-value mt-1 text-xl font-semibold {{ $recovered_bad_debt_amount > 0 ? 'text-emerald-600' : 'text-gray-900' }}">
                        {{ number_format($recovered_bad_debt_amount, 2) }}
                    </p>
                    <p class="mt-2 text-xs text-gray-500">Collections recorded after a write-off.</p>
                </div>
            </div>
            <form method="POST" action="{{ route('parties.opening-balance.update', $party) }}" class="app-filter-card mt-4 rounded-lg border border-gray-200 p-4">
                @csrf
                @method('PATCH')
                @include('partials.return-url-input')
                <h2 class="text-sm font-semibold text-gray-800">Manage Opening Balance</h2>
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    <div>
                        <label for="opening_balance" class="block text-xs font-medium text-gray-600">Amount</label>
                        <input id="opening_balance" name="opening_balance" type="number" min="0" step="0.01" value="{{ old('opening_balance', $party->opening_balance ?? 0) }}" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm">
                    </div>
                    <div>
                        <label for="opening_balance_side" class="block text-xs font-medium text-gray-600">Balance Type</label>
                        <select id="opening_balance_side" name="opening_balance_side" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm">
                            <option value="dr" @selected(old('opening_balance_side', $party->opening_balance_side ?? 'dr') === 'dr')>Receivable</option>
                            <option value="cr" @selected(old('opening_balance_side', $party->opening_balance_side ?? 'dr') === 'cr')>Payable</option>
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        @include('partials.bs-date-selector', ['name' => 'opening_balance_date_bs', 'label' => 'Opening BS Date', 'value' => old('opening_balance_date_bs', \App\Helpers\DateHelper::fromDateInt((int) ($party->opening_balance_date ?? \App\Helpers\DateHelper::currentBsInt())))])
                    </div>
                </div>
                <button type="submit" class="mt-3 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">Update Opening Balance</button>
            </form>
            <div class="mt-6 flex flex-wrap gap-3">
                <a href="{{ route('parties.ledger', ['party' => $party, 'return_url' => request('return_url', request()->fullUrl())]) }}" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">View Ledger Statement</a>
                <a href="{{ route('parties.ledger', ['party' => $party, 'return_url' => request('return_url', request()->fullUrl())]) }}#party-bad-debt-records" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Manage Bad Debt</a>
            </div>
        </div>
    </div>
@endsection
