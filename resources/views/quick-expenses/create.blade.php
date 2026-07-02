@extends('layouts.app')

@section('content')
    @php
        $expenseCategoryCatalog = $expenseCategories
            ->map(fn ($category) => [
                'id' => (string) $category->id,
                'name' => (string) $category->name,
                'parent_id' => filled($category->parent_id) ? (string) $category->parent_id : null,
            ])
            ->values()
            ->all();
    @endphp

    <div class="space-y-5">
        <div class="mobile-page-heading flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h1 class="text-2xl font-semibold text-gray-900">Quick Expense</h1>
                <p class="text-sm text-gray-500">Record a fully paid expense using the Cash Party and a purchase expense line.</p>
            </div>
            <a href="{{ route('reports.expenses') }}" class="inline-flex items-center justify-center rounded-lg border border-indigo-200 px-4 py-2 text-sm font-semibold text-indigo-700 hover:bg-indigo-50">View Expense Report</a>
        </div>

        @unless($hasAccounts)
            @include('partials.account-required-notice')
        @endunless

        <form action="{{ route('quick-expenses.store') }}" method="POST" class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            @csrf

            <div class="grid gap-4 md:grid-cols-12">
                <div class="md:col-span-3">
                    @include('partials.bs-date-selector', ['name' => 'date_bs', 'label' => 'BS Date', 'value' => old('date_bs', $currentBsDate)])
                </div>

                <div class="md:col-span-5">
                    <div class="quick-access-label-row">
                        <label for="expense_category_id" class="text-sm font-semibold text-gray-700">Expense Category</label>
                        <button type="button" data-open-quick-expense-category-entry data-expense-categories='@json($expenseCategoryCatalog)' class="quick-access-trigger text-xs font-semibold text-indigo-600 hover:text-indigo-700">+ Quick Add Category</button>
                    </div>
                    <select id="expense_category_id" name="expense_category_id" required class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200">
                        <option value="">Select expense category</option>
                        @foreach ($expenseCategoryCatalog as $category)
                            <option value="{{ $category['id'] }}" @selected((string) old('expense_category_id') === (string) $category['id'])>{{ $category['name'] }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="md:col-span-4">
                    <label for="amount" class="block text-sm font-semibold text-gray-700">Amount</label>
                    <input id="amount" name="amount" type="number" step="0.01" min="0.01" value="{{ old('amount') }}" required class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-right text-sm font-mono outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200" placeholder="0.00">
                </div>

                <div class="md:col-span-6">
                    <label for="account_id" class="block text-sm font-semibold text-gray-700">Payment Method</label>
                    <select id="account_id" name="account_id" required class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200" @disabled(! $hasAccounts)>
                        @if (! $defaultCashAccountId)
                            <option value="">Select payment account</option>
                        @endif
                        @foreach ($accounts as $account)
                            <option value="{{ $account->id }}" @selected((string) old('account_id', $defaultCashAccountId) === (string) $account->id)>{{ $account->name }} ({{ ucfirst($account->type) }})</option>
                        @endforeach
                    </select>
                </div>

                <div class="md:col-span-6">
                    <label for="cheque_number" class="block text-sm font-semibold text-gray-700">Cheque / Reference Number</label>
                    <input id="cheque_number" name="cheque_number" type="text" maxlength="50" value="{{ old('cheque_number') }}" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200" placeholder="Optional">
                </div>

                <div class="md:col-span-12">
                    <label for="description" class="block text-sm font-semibold text-gray-700">Description</label>
                    <textarea id="description" name="description" rows="3" maxlength="500" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200" placeholder="Optional note for this expense">{{ old('description') }}</textarea>
                </div>
            </div>

            <div class="mt-5 flex flex-col gap-3 border-t border-gray-100 pt-5 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm text-gray-500">This will create a purchase bill and a full payment for the same amount.</p>
                <button type="submit" class="inline-flex items-center justify-center rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700 disabled:cursor-not-allowed disabled:bg-indigo-300" @disabled(! $hasAccounts)>Save Quick Expense</button>
            </div>
        </form>
    </div>

    @include('partials.quick-expense-category-entry')

    <script>
        window.addEventListener('quick-expense-category-created', (event) => {
            const category = event.detail || {};
            const select = document.getElementById('expense_category_id');

            if (!select || !category.id) {
                return;
            }

            const categoryId = String(category.id);
            let option = Array.from(select.options).find((existingOption) => existingOption.value === categoryId);

            if (!option) {
                option = new Option(String(category.name || 'New Category'), categoryId, false, true);
                select.add(option);
            } else {
                option.text = String(category.name || option.text);
            }

            select.value = categoryId;
        });
    </script>
@endsection
