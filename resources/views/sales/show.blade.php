@extends('layouts.app')

@section('content')
    @php
        $itemSubtotal = round((float) $sale->items->sum('total'), 2);
        $tipAmount = round((float) ($sale->tip_amount ?? 0), 2);
        $grandDisplayTotal = round($itemSubtotal + $tipAmount, 2);
    @endphp

    <div class="app-page space-y-6">
        <div class="app-panel rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
            <div class="app-panel-header flex flex-col gap-4 md:flex-row md:items-start md:justify-between">
                <div>
                    <p class="app-panel-kicker">Sales</p>
                    <h1 class="app-page-title text-2xl font-semibold text-gray-900">Sale Bill</h1>
                    <p class="app-page-subtitle mt-1 text-sm text-gray-500">{{ $sale->party?->name ?? 'Unknown Party' }} • AD {{ $sale->created_at->format('d M Y, h:i A') }}</p>
                    <p class="text-sm text-gray-400">BS {{ $sale->created_at_bs }}</p>
                </div>
                <div class="flex flex-col gap-2 md:items-end md:text-right">
                    <span class="inline-flex rounded-full px-3 py-1 text-sm font-medium {{ $sale->isCancelled() ? 'bg-red-100 text-red-700' : 'bg-emerald-100 text-emerald-700' }}">
                        {{ $sale->isCancelled() ? 'Cancelled' : 'Active' }}
                    </span>
                    <p class="font-mono text-2xl font-semibold text-indigo-700">{{ number_format($grandDisplayTotal, 2) }}</p>
                    <p class="text-sm text-gray-500">Received {{ number_format($sale->received_amount, 2) }}</p>
                    @if ($sale->written_off_amount > 0)
                        <p class="text-sm font-medium text-red-600">Written Off {{ number_format($sale->written_off_amount, 2) }}</p>
                    @endif
                    @if ($sale->recovered_bad_debt_amount > 0)
                        <p class="text-sm font-medium text-emerald-600">Recovered After Write-Off {{ number_format($sale->recovered_bad_debt_amount, 2) }}</p>
                    @endif
                    @if ($sale->advance_received_amount > 0)
                        <p class="text-sm font-medium text-amber-600">Advance Received {{ number_format($sale->advance_received_amount, 2) }}</p>
                    @elseif ($sale->remaining_amount > 0)
                        <p class="text-sm font-medium text-gray-600">Remaining Due {{ number_format($sale->remaining_amount, 2) }}</p>
                    @else
                        <p class="text-sm font-medium text-emerald-600">Settled</p>
                    @endif
                    @if ($canUsePayments && ! $sale->isCancelled())
                        <a href="{{ route('payments.create', ['party_id' => $sale->party_id, 'sale_id' => $sale->id, 'return_url' => request('return_url', request()->fullUrl())]) }}" class="mt-2 inline-flex rounded-lg bg-green-600 px-4 py-2 text-sm font-medium text-white hover:bg-green-700">Add Payment</a>
                    @endif
                </div>
            </div>

            <div class="app-stats-grid mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <div class="app-stat-card rounded-xl bg-gray-50 p-4">
                    <p class="app-stat-label">Subtotal</p>
                    <p class="app-stat-value mt-2 font-mono text-xl font-semibold text-gray-900">{{ number_format($itemSubtotal, 2) }}</p>
                </div>
                @if ($tipAmount > 0)
                    <div class="app-stat-card rounded-xl bg-gray-50 p-4">
                        <p class="app-stat-label">Tip</p>
                        <p class="app-stat-value mt-2 font-mono text-xl font-semibold text-emerald-600">{{ number_format($tipAmount, 2) }}</p>
                    </div>
                @endif
                <div class="app-stat-card rounded-xl bg-gray-50 p-4">
                    <p class="app-stat-label">Grand Total</p>
                    <p class="app-stat-value mt-2 font-mono text-2xl font-semibold text-indigo-700">{{ number_format($grandDisplayTotal, 2) }}</p>
                </div>
                <div class="app-stat-card rounded-xl bg-gray-50 p-4">
                    <p class="app-stat-label">Received</p>
                    <p class="app-stat-value mt-2 font-mono text-xl font-semibold text-gray-900">{{ number_format($sale->received_amount, 2) }}</p>
                </div>
                <div class="app-stat-card rounded-xl bg-gray-50 p-4">
                    <p class="app-stat-label">Written Off</p>
                    <p class="app-stat-value mt-2 font-mono text-xl font-semibold {{ $sale->written_off_amount > 0 ? 'text-red-600' : 'text-gray-900' }}">{{ number_format($sale->written_off_amount, 2) }}</p>
                    @if ($sale->recovered_bad_debt_amount > 0)
                        <p class="mt-2 text-xs font-medium text-emerald-600">Recovered {{ number_format($sale->recovered_bad_debt_amount, 2) }}</p>
                    @endif
                </div>
                <div class="app-stat-card rounded-xl bg-gray-50 p-4">
                    <p class="app-stat-label">{{ $sale->advance_received_amount > 0 ? 'Advance Received' : 'Balance Status' }}</p>
                    <p class="app-stat-value mt-2 text-lg font-semibold {{ $sale->advance_received_amount > 0 ? 'text-amber-600' : ($sale->remaining_amount > 0 ? 'text-gray-700' : 'text-emerald-600') }}">
                        @if ($sale->advance_received_amount > 0)
                            {{ number_format($sale->advance_received_amount, 2) }}
                        @elseif ($sale->remaining_amount > 0)
                            Due {{ number_format($sale->remaining_amount, 2) }}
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
                    <p class="app-panel-subtitle">Every sale line shown in the same order it was saved.</p>
                </div>
            </div>

            <div class="app-mobile-record-list md:hidden">
                @foreach ($sale->items as $item)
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
                            @foreach ($sale->items as $item)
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
                                <td colspan="4" class="px-4 py-3 text-right font-semibold text-gray-700">Subtotal</td>
                                <td class="px-4 py-3 text-right font-mono font-semibold text-gray-900">{{ number_format($itemSubtotal, 2) }}</td>
                            </tr>
                            @if ($tipAmount > 0)
                                <tr>
                                    <td colspan="4" class="px-4 py-3 text-right font-semibold text-gray-700">Tip</td>
                                    <td class="px-4 py-3 text-right font-mono font-semibold text-emerald-600">{{ number_format($tipAmount, 2) }}</td>
                                </tr>
                            @endif
                            <tr>
                                <td colspan="4" class="px-4 py-3 text-right font-semibold text-gray-700">{{ $tipAmount > 0 ? 'Grand Total' : 'Total' }}</td>
                                <td class="px-4 py-3 text-right font-mono text-lg font-semibold text-indigo-700">{{ number_format($grandDisplayTotal, 2) }}</td>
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
                        <p class="app-panel-subtitle">{{ $linkedPayments->total() }} payment(s) attached to this sale.</p>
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
                        <div class="app-mobile-empty rounded-xl border border-dashed border-gray-300 bg-white p-8 text-center text-sm text-gray-500">No payments linked to this sale yet.</div>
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
