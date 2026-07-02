@extends('layouts.app')

@section('content')
    <div class="space-y-5">
        <div class="mobile-page-heading flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h1 class="text-2xl font-semibold text-gray-900">Expense Report</h1>
                <p class="text-sm text-gray-500">Expense-type purchase bill lines with quick expense source tracking.</p>
            </div>
            <a href="{{ route('quick-expenses.create') }}" class="inline-flex items-center justify-center rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Quick Expense</a>
        </div>

        <section class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <form method="GET" action="{{ route('reports.expenses') }}" class="grid gap-3 md:grid-cols-12 md:items-end">
                <div class="md:col-span-3">
                    @include('partials.bs-date-selector', ['name' => 'from_date_bs', 'label' => 'From BS Date', 'value' => $filters['from_date_bs']])
                </div>
                <div class="md:col-span-3">
                    @include('partials.bs-date-selector', ['name' => 'to_date_bs', 'label' => 'To BS Date', 'value' => $filters['to_date_bs']])
                </div>
                <div class="md:col-span-3">
                    <label for="expense_category_id" class="block text-sm font-semibold text-gray-700">Expense Category</label>
                    <select id="expense_category_id" name="expense_category_id" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200">
                        <option value="">All categories</option>
                        @foreach ($expenseCategories as $category)
                            <option value="{{ $category->id }}" @selected((string) $filters['expense_category_id'] === (string) $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="md:col-span-2">
                    <label for="source" class="block text-sm font-semibold text-gray-700">Source</label>
                    <select id="source" name="source" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200">
                        <option value="all" @selected($filters['source'] === 'all')>All</option>
                        <option value="quick" @selected($filters['source'] === 'quick')>Quick only</option>
                        <option value="purchase" @selected($filters['source'] === 'purchase')>Purchase entry only</option>
                    </select>
                </div>
                <div class="flex gap-2 md:col-span-1">
                    <button type="submit" class="w-full rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Filter</button>
                </div>
            </form>
        </section>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-gray-500">Total Expense</p>
                <p class="mt-2 font-mono text-2xl font-semibold text-gray-900">{{ number_format($summary['total_amount'], 2) }}</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-gray-500">Quick Expense</p>
                <p class="mt-2 font-mono text-2xl font-semibold text-indigo-700">{{ number_format($summary['quick_amount'], 2) }}</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-gray-500">Entries</p>
                <p class="mt-2 font-mono text-2xl font-semibold text-gray-900">{{ number_format($summary['entry_count']) }}</p>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-gray-500">Categories</p>
                <p class="mt-2 font-mono text-2xl font-semibold text-gray-900">{{ number_format($summary['category_count']) }}</p>
            </div>
        </div>

        <section class="rounded-xl border border-gray-200 bg-white shadow-sm">
            <div class="border-b border-gray-200 px-4 py-3">
                <h2 class="font-semibold text-gray-900">Category Summary</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-4 py-3 text-left">Category</th>
                            <th class="px-4 py-3 text-right">Entries</th>
                            <th class="px-4 py-3 text-right">Quick Amount</th>
                            <th class="px-4 py-3 text-right">Total Amount</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($categoryRows as $row)
                            <tr>
                                <td class="px-4 py-3 font-medium text-gray-900">{{ $row['category_name'] }}</td>
                                <td class="px-4 py-3 text-right font-mono">{{ number_format($row['entry_count']) }}</td>
                                <td class="px-4 py-3 text-right font-mono">{{ number_format($row['quick_amount'], 2) }}</td>
                                <td class="px-4 py-3 text-right font-mono font-semibold">{{ number_format($row['total_amount'], 2) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-6 text-center text-gray-500">No expense rows found for the selected filters.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="rounded-xl border border-gray-200 bg-white shadow-sm">
            <div class="border-b border-gray-200 px-4 py-3">
                <h2 class="font-semibold text-gray-900">Expense Details</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-4 py-3 text-left">Date</th>
                            <th class="px-4 py-3 text-left">Category</th>
                            <th class="px-4 py-3 text-left">Description</th>
                            <th class="px-4 py-3 text-left">Source</th>
                            <th class="px-4 py-3 text-left">Payment Method</th>
                            <th class="px-4 py-3 text-left">Purchase</th>
                            <th class="px-4 py-3 text-right">Amount</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($expenseRows as $row)
                            <tr>
                                <td class="px-4 py-3 font-mono text-gray-700">{{ $row['date_bs'] }}</td>
                                <td class="px-4 py-3 font-medium text-gray-900">{{ $row['category_name'] }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $row['description'] ?: '-' }}</td>
                                <td class="px-4 py-3">
                                    @if ($row['is_quick_expense'])
                                        <span class="inline-flex rounded-full bg-indigo-50 px-2 py-1 text-xs font-semibold text-indigo-700">Quick</span>
                                    @else
                                        <span class="inline-flex rounded-full bg-gray-100 px-2 py-1 text-xs font-semibold text-gray-700">Purchase</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-gray-700">{{ $row['payment_method'] }}</td>
                                <td class="px-4 py-3">
                                    <a href="{{ route('purchases.show', $row['purchase_id']) }}" class="font-semibold text-indigo-600 hover:text-indigo-700">#{{ $row['purchase_id'] }}</a>
                                </td>
                                <td class="px-4 py-3 text-right font-mono font-semibold text-gray-900">{{ number_format($row['amount'], 2) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-6 text-center text-gray-500">No expense rows found for the selected filters.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection
