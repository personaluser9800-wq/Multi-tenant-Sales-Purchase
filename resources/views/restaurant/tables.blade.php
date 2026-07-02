@extends('layouts.app')

@section('content')
    <div class="app-page space-y-6">
        <div class="app-page-header">
            <div class="app-page-heading">
                <h1 class="app-page-title text-2xl font-semibold text-gray-900 sm:text-3xl">Manage Tables</h1>
                <p class="app-page-subtitle text-sm text-gray-500">Create, update, and remove restaurant tables from one dedicated page.</p>
            </div>
        </div>

        <section class="app-panel rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="app-panel-header mb-4 flex items-center justify-between">
                <div>
                    <p class="app-panel-kicker">Restaurant Setup</p>
                    <h2 class="app-panel-title text-lg font-semibold text-gray-900">Restaurant Tables</h2>
                    <p class="app-panel-subtitle text-sm text-gray-500">Use this page to keep dine-in table names and codes up to date.</p>
                </div>
                <span class="text-xs font-semibold uppercase tracking-wide text-gray-400">{{ $tables->count() }} total</span>
            </div>

            <form method="POST" action="{{ route('restaurant.tables.store') }}" class="grid gap-4 rounded-lg border border-gray-200 bg-gray-50 p-4 md:grid-cols-12 md:items-end">
                @csrf
                @include('partials.return-url-input')
                <div class="md:col-span-5">
                    <label for="restaurant_table_name" class="block text-sm font-medium text-gray-700">Table Name</label>
                    <input id="restaurant_table_name" name="name" type="text" maxlength="120" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm" placeholder="Table 1" required>
                </div>
                <div class="md:col-span-4">
                    <label for="restaurant_table_code" class="block text-sm font-medium text-gray-700">Code</label>
                    <input id="restaurant_table_code" name="code" type="text" maxlength="60" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm" placeholder="T1">
                </div>
                <div class="md:col-span-3">
                    <button type="submit" class="w-full rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">Add Table</button>
                </div>
            </form>

            <div class="mt-5 overflow-x-auto">
                <table class="min-w-[760px] w-full text-sm">
                    <thead class="bg-gray-100 text-xs uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-4 py-3 text-left">Table</th>
                            <th class="px-4 py-3 text-left">Status</th>
                            <th class="px-4 py-3 text-right">Delete</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($tables as $restaurantTable)
                            <tr class="border-t border-gray-100">
                                <td class="px-4 py-3">
                                    <form method="POST" action="{{ route('restaurant.tables.update', $restaurantTable) }}" class="grid gap-3 md:grid-cols-[minmax(0,1fr)_180px_auto] md:items-end">
                                        @csrf
                                        @method('PATCH')
                                        @include('partials.return-url-input')
                                        <div>
                                            <label class="block text-xs font-semibold uppercase tracking-wide text-gray-500">Name</label>
                                            <input name="name" type="text" value="{{ $restaurantTable->name }}" maxlength="120" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm" required>
                                        </div>
                                        <div>
                                            <label class="block text-xs font-semibold uppercase tracking-wide text-gray-500">Code</label>
                                            <input name="code" type="text" value="{{ $restaurantTable->code }}" maxlength="60" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm">
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <button type="submit" class="rounded-lg border border-gray-300 px-3 py-2 text-xs font-medium text-gray-700 hover:bg-gray-50">Update</button>
                                        </div>
                                    </form>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $restaurantTable->status === \App\Models\RestaurantTable::STATUS_OCCUPIED ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700' }}">
                                        {{ ucfirst($restaurantTable->status) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <form method="POST" action="{{ route('restaurant.tables.destroy', $restaurantTable) }}" onsubmit="return confirm('Delete this restaurant table?');">
                                        @csrf
                                        @method('DELETE')
                                        @include('partials.return-url-input')
                                        <button type="submit" class="rounded-lg border border-red-300 px-3 py-2 text-xs font-medium text-red-700 hover:bg-red-50">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="px-4 py-8 text-center text-gray-500">No restaurant tables added yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection
