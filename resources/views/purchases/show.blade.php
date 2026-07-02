@extends('layouts.app')

@section('content')
    <div class="app-page space-y-6">
        <div class="app-panel rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
            <div class="app-panel-header flex flex-col gap-4 md:flex-row md:items-start md:justify-between">
                <div>
                    <p class="app-panel-kicker">Purchases</p>
                    <h1 class="app-page-title text-2xl font-semibold text-gray-900">Purchase Bill</h1>
                    <p class="app-page-subtitle mt-1 text-sm text-gray-500">{{ $purchase->party?->name ?? 'Unknown Party' }} • AD {{ $purchase->created_at->format('d M Y, h:i A') }}</p>
                    <p class="text-sm text-gray-400">BS {{ $purchase->created_at_bs }}</p>
                </div>
                <div class="flex flex-col gap-2 md:items-end md:text-right">
                    <span class="inline-flex rounded-full px-3 py-1 text-sm font-medium {{ $purchase->isCancelled() ? 'bg-red-100 text-red-700' : 'bg-emerald-100 text-emerald-700' }}">
                        {{ $purchase->isCancelled() ? 'Cancelled' : 'Active' }}
                    </span>
                    <p class="font-mono text-2xl font-semibold text-indigo-700">{{ number_format($purchase->total, 2) }}</p>
                    <p class="text-sm text-gray-500">Paid {{ number_format($purchase->paid_amount, 2) }}</p>
                    @if ($purchase->advance_given_amount > 0)
                        <p class="text-sm font-medium text-amber-600">Advance Given {{ number_format($purchase->advance_given_amount, 2) }}</p>
                    @elseif ($purchase->remaining_amount > 0)
                        <p class="text-sm font-medium text-gray-600">Remaining Payable {{ number_format($purchase->remaining_amount, 2) }}</p>
                    @else
                        <p class="text-sm font-medium text-emerald-600">Settled</p>
                    @endif
                    @if ($canUsePayments && ! $purchase->isCancelled())
                        <a href="{{ route('payments.create', ['party_id' => $purchase->party_id, 'purchase_id' => $purchase->id, 'return_url' => request('return_url', request()->fullUrl())]) }}" class="mt-2 inline-flex rounded-lg bg-green-600 px-4 py-2 text-sm font-medium text-white hover:bg-green-700">Add Payment</a>
                    @endif
                </div>
            </div>

            <div class="app-stats-grid mt-5 grid gap-3 sm:grid-cols-3">
                <div class="app-stat-card rounded-xl bg-gray-50 p-4">
                    <p class="app-stat-label">Grand Total</p>
                    <p class="app-stat-value mt-2 font-mono text-2xl font-semibold text-indigo-700">{{ number_format($purchase->total, 2) }}</p>
                </div>
                <div class="app-stat-card rounded-xl bg-gray-50 p-4">
                    <p class="app-stat-label">Paid</p>
                    <p class="app-stat-value mt-2 font-mono text-xl font-semibold text-gray-900">{{ number_format($purchase->paid_amount, 2) }}</p>
                </div>
                <div class="app-stat-card rounded-xl bg-gray-50 p-4">
                    <p class="app-stat-label">{{ $purchase->advance_given_amount > 0 ? 'Advance Given' : 'Balance Status' }}</p>
                    <p class="app-stat-value mt-2 text-lg font-semibold {{ $purchase->advance_given_amount > 0 ? 'text-amber-600' : ($purchase->remaining_amount > 0 ? 'text-gray-700' : 'text-emerald-600') }}">
                        @if ($purchase->advance_given_amount > 0)
                            {{ number_format($purchase->advance_given_amount, 2) }}
                        @elseif ($purchase->remaining_amount > 0)
                            Payable {{ number_format($purchase->remaining_amount, 2) }}
                        @else
                            Settled
                        @endif
                    </p>
                </div>
            </div>
        </div>

        <div class="app-panel rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-5">
            <div class="app-panel-header mb-4">
                <div>
                    <p class="app-panel-kicker">Line Items</p>
                    <h2 class="app-panel-title">Bill Breakdown</h2>
                    <p class="app-panel-subtitle">Every purchase line shown in the same order it was saved.</p>
                </div>
            </div>

            <div class="app-mobile-record-list md:hidden">
                @foreach ($purchase->items as $item)
                    <div class="app-mobile-record-card rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="app-mobile-record-title text-sm font-semibold text-gray-900">{{ $item->line_label }}</p>
                                <p class="app-mobile-record-meta mt-1 text-xs uppercase tracking-wide text-gray-500">{{ $item->line_type }}</p>
                            </div>
                            <p class="font-mono text-sm font-semibold text-indigo-700">{{ number_format($item->total, 2) }}</p>
                        </div>
                        <div class="mt-3 grid grid-cols-2 gap-3 text-sm">
                            <div>
                                <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Qty</p>
                                <p class="mt-1 font-mono text-gray-900">{{ number_format((float) ($item->qty ?? 0), 4) }}</p>
                            </div>
                            <div>
                                <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Rate</p>
                                <p class="mt-1 font-mono text-gray-900">{{ number_format((float) $item->rate, 2) }}</p>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="app-table-shell hidden overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm md:block">
                <div class="overflow-x-auto">
                    <table class="min-w-[640px] w-full text-sm">
                        <thead class="bg-gray-100 text-xs uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-4 py-3 text-left">Type</th>
                                <th class="px-4 py-3 text-left">Particular</th>
                                <th class="px-4 py-3 text-right">Qty</th>
                                <th class="px-4 py-3 text-right">Rate</th>
                                <th class="px-4 py-3 text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($purchase->items as $item)
                                <tr class="border-t border-gray-100">
                                    <td class="px-4 py-3">
                                        <span class="rounded bg-gray-100 px-2 py-1 text-xs font-semibold uppercase text-gray-600">{{ $item->line_type }}</span>
                                    </td>
                                    <td class="px-4 py-3">{{ $item->line_label }}</td>
                                    <td class="px-4 py-3 text-right font-mono">{{ number_format((float) ($item->qty ?? 0), 4) }}</td>
                                    <td class="px-4 py-3 text-right font-mono">{{ number_format((float) $item->rate, 2) }}</td>
                                    <td class="px-4 py-3 text-right font-mono font-semibold">{{ number_format($item->total, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="bg-gray-50">
                            <tr>
                                <td colspan="4" class="px-4 py-3 text-right font-semibold text-gray-700">Total</td>
                                <td class="px-4 py-3 text-right font-mono text-lg font-semibold text-indigo-700">{{ number_format($purchase->total, 2) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>

        @if ($canUsePayments)
            <div class="app-panel rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <div class="app-panel-header mb-4">
                    <div>
                        <p class="app-panel-kicker">Payments</p>
                        <h2 class="app-panel-title">Linked Payments</h2>
                        <p class="app-panel-subtitle">{{ $linkedPayments->total() }} payment(s) attached to this purchase.</p>
                    </div>
                </div>
                <div class="app-mobile-record-list">
                    @forelse ($linkedPayments as $payment)
                        <div class="app-mobile-record-card rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="app-mobile-record-title text-sm font-semibold text-gray-900">{{ ucfirst($payment->type) }} via {{ $payment->account->name }}</p>
                                    <p class="app-mobile-record-meta mt-1 text-sm text-gray-500">AD {{ $payment->created_at->format('d M Y, h:i A') }}</p>
                                    <p class="app-mobile-record-meta text-xs text-gray-500">Cheque: {{ $payment->cheque_number ?: '-' }}</p>
                                </div>
                                <div class="text-right">
                                    <p class="font-mono text-base font-semibold text-indigo-700">{{ number_format($payment->amount, 2) }}</p>
                                    <a href="{{ route('payments.show', ['payment' => $payment, 'return_url' => request()->fullUrl()]) }}" class="mt-2 inline-block text-sm font-medium text-indigo-600 hover:text-indigo-700">View</a>
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="app-mobile-empty rounded-xl border border-dashed border-gray-300 bg-white p-8 text-center text-sm text-gray-500">No payments linked to this purchase yet.</div>
                    @endforelse
                </div>

                @if ($linkedPayments->hasPages())
                    <div class="mt-4">
                        {{ $linkedPayments->links() }}
                    </div>
                @endif
            </div>
        @endif
    </div>
@endsection
