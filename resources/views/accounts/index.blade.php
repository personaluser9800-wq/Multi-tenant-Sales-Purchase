@extends('layouts.app')

@section('content')
    <div class="app-page space-y-6">
        <div class="app-page-header flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="app-page-heading">
                <h1 class="app-page-title text-2xl font-semibold text-gray-900 sm:text-3xl">Accounts</h1>
                <p class="app-page-subtitle text-sm text-gray-500">Cash and bank balances derived from the ledger.</p>
            </div>
            <div class="app-page-actions">
                <a href="{{ route('accounts.create', ['return_url' => request()->fullUrl()]) }}" class="inline-flex items-center justify-center rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-indigo-700">New Account</a>
            </div>
        </div>

        <form method="GET" action="{{ route('accounts.index') }}" class="app-filter-card grid gap-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm md:grid-cols-[minmax(0,1fr)_auto] md:items-end">
            <div>
                <label class="block text-sm font-medium text-gray-700">Search Accounts</label>
                <input type="text" name="keyword" value="{{ $filters['keyword'] ?? '' }}" placeholder="Account name or type" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm">
            </div>
            <div class="flex items-center gap-3 md:pb-0.5">
                <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">Search</button>
                <a href="{{ route('accounts.index') }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Reset</a>
            </div>
        </form>

        <div class="app-table-shell hidden overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm md:block">
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-100 text-xs uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-5 py-4 text-left">Name</th>
                            <th class="px-5 py-4 text-left">Type</th>
                            <th class="px-5 py-4 text-right">Balance</th>
                            <th class="px-5 py-4 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($accounts as $account)
                            <tr class="border-t border-gray-100 hover:bg-gray-50/80">
                                <td class="px-5 py-4 font-medium text-gray-900">
                                    <a href="{{ route('accounts.show', ['account' => $account, 'return_url' => request()->fullUrl()]) }}" class="hover:text-indigo-600">{{ $account->name }}</a>
                                </td>
                                <td class="px-5 py-4 capitalize text-gray-500">{{ $account->type }}</td>
                                <td class="px-5 py-4 text-right font-mono font-semibold {{ $account->balance >= 0 ? 'text-green-600' : 'text-red-500' }}">
                                    {{ number_format(abs($account->balance), 2) }}
                                </td>
                                <td class="px-5 py-4 text-right">
                                    <div class="flex items-center justify-end gap-3">
                                        <a href="{{ route('accounts.ledger', ['account' => $account, 'return_url' => request()->fullUrl()]) }}" class="text-sm text-indigo-600 hover:text-indigo-700">Ledger</a>
                                        @can('update', $account)
                                            <a href="{{ route('accounts.edit', ['account' => $account, 'return_url' => request()->fullUrl()]) }}" class="text-sm text-indigo-600 hover:text-indigo-700">Edit</a>
                                        @endcan
                                        @can('delete', $account)
                                            <form action="{{ route('accounts.destroy', $account) }}" method="POST" onsubmit="return confirm('Delete this account? This is only allowed when the account has no usage history.')">
                                                @csrf
                                                @method('DELETE')
                                                @include('partials.return-url-input')
                                                <button type="submit" class="text-sm text-red-500 hover:text-red-700">Delete</button>
                                            </form>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-5 py-12 text-center text-gray-500">No accounts created yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="app-mobile-record-list space-y-3 md:hidden">
            @forelse ($accounts as $account)
                <div class="app-mobile-record-card rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <a href="{{ route('accounts.show', ['account' => $account, 'return_url' => request()->fullUrl()]) }}" class="app-mobile-record-title font-semibold text-gray-900">{{ $account->name }}</a>
                            <p class="app-mobile-record-meta mt-1 text-sm capitalize text-gray-500">{{ $account->type }}</p>
                        </div>
                        <span class="font-mono text-sm font-semibold {{ $account->balance >= 0 ? 'text-green-600' : 'text-red-500' }}">
                            {{ number_format(abs($account->balance), 2) }}
                        </span>
                    </div>
                    <div class="mt-4 border-t border-gray-100 pt-3">
                        <div class="flex items-center gap-3">
                            <a href="{{ route('accounts.ledger', ['account' => $account, 'return_url' => request()->fullUrl()]) }}" class="text-sm font-medium text-indigo-600">View Ledger</a>
                            @can('update', $account)
                                <a href="{{ route('accounts.edit', ['account' => $account, 'return_url' => request()->fullUrl()]) }}" class="text-sm font-medium text-indigo-600">Edit</a>
                            @endcan
                            @can('delete', $account)
                                <form action="{{ route('accounts.destroy', $account) }}" method="POST" onsubmit="return confirm('Delete this account? This is only allowed when the account has no usage history.')">
                                    @csrf
                                    @method('DELETE')
                                    @include('partials.return-url-input')
                                    <button type="submit" class="text-sm font-medium text-red-500">Delete</button>
                                </form>
                            @endcan
                        </div>
                    </div>
                </div>
            @empty
                <div class="app-mobile-empty rounded-xl border border-dashed border-gray-300 bg-white p-8 text-center text-sm text-gray-500">
                    No accounts created yet.
                </div>
            @endforelse
        </div>

        {{ $accounts->links() }}
    </div>
@endsection
