@extends('layouts.app')

@section('content')
    <div class="app-page space-y-6">
        <div class="app-page-header">
            <div class="app-page-heading">
                <h1 class="app-page-title text-2xl font-semibold text-gray-900 sm:text-3xl">Customers</h1>
                <p class="app-page-subtitle text-sm text-gray-500">Create, update, and remove restaurant-only customer labels for quick order handling.</p>
            </div>
        </div>

        <section class="app-panel rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="app-panel-header mb-4 flex items-center justify-between gap-4">
                <div>
                    <p class="app-panel-kicker">Restaurant Setup</p>
                    <h2 class="app-panel-title text-lg font-semibold text-gray-900">Restaurant Customers</h2>
                    <p class="app-panel-subtitle text-sm text-gray-500">Customers are used only inside restaurant ordering and stay separate from ledger parties.</p>
                </div>
                <span class="text-xs font-semibold uppercase tracking-wide text-gray-400">{{ $customers->count() }} total</span>
            </div>

            <form method="POST" action="{{ route('restaurant.customers.store') }}" class="grid gap-4 rounded-lg border border-gray-200 bg-gray-50 p-4 md:grid-cols-12 md:items-end">
                @csrf
                @include('partials.return-url-input')
                <div class="md:col-span-9">
                    <label for="restaurant_customer_name" class="block text-sm font-medium text-gray-700">Customer Name</label>
                    <input id="restaurant_customer_name" name="name" type="text" maxlength="120" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm" placeholder="Customer name" required>
                </div>
                <div class="md:col-span-3">
                    <button type="submit" class="w-full rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">Add Customer</button>
                </div>
            </form>

            <div class="mt-5 overflow-x-auto">
                <table class="min-w-[720px] w-full text-sm">
                    <thead class="bg-gray-100 text-xs uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-4 py-3 text-left">Customer</th>
                            <th class="px-4 py-3 text-left">Code</th>
                            <th class="px-4 py-3 text-left">Status</th>
                            <th class="px-4 py-3 text-right">Delete</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($customers as $restaurantCustomer)
                            <tr class="border-t border-gray-100">
                                <td class="px-4 py-3">
                                    <form method="POST" action="{{ route('restaurant.customers.update', $restaurantCustomer) }}" class="grid gap-3 md:grid-cols-[minmax(0,1fr)_auto] md:items-end">
                                        @csrf
                                        @method('PATCH')
                                        @include('partials.return-url-input')
                                        <div>
                                            <label class="block text-xs font-semibold uppercase tracking-wide text-gray-500">Name</label>
                                            <input name="name" type="text" value="{{ $restaurantCustomer->name }}" maxlength="120" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm" required>
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <button type="submit" class="rounded-lg border border-gray-300 px-3 py-2 text-xs font-medium text-gray-700 hover:bg-gray-50">Update</button>
                                        </div>
                                    </form>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="font-mono text-xs text-gray-600">{{ $restaurantCustomer->code ?: '-' }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    @if ($restaurantCustomer->is_default)
                                        <span class="rounded-full bg-indigo-100 px-2.5 py-1 text-xs font-semibold text-indigo-700">Default</span>
                                    @else
                                        <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-700">Active</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <form method="POST" action="{{ route('restaurant.customers.destroy', $restaurantCustomer) }}" onsubmit="return confirm('Delete this restaurant customer?');">
                                        @csrf
                                        @method('DELETE')
                                        @include('partials.return-url-input')
                                        <button type="submit" @disabled($restaurantCustomer->is_default) class="rounded-lg border border-red-300 px-3 py-2 text-xs font-medium text-red-700 hover:bg-red-50 disabled:cursor-not-allowed disabled:border-gray-200 disabled:text-gray-400 disabled:hover:bg-transparent">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-8 text-center text-gray-500">No restaurant customers added yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection
