@extends('layouts.app')

@section('content')
    <div class="app-page space-y-6">
        <div class="app-panel rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
            <div class="app-panel-header flex flex-col gap-4 md:flex-row md:items-start md:justify-between">
                <div>
                    <p class="app-panel-kicker">Payments</p>
                    <h1 class="app-page-title text-2xl font-semibold text-gray-900">Payment Detail</h1>
                    <p class="app-page-subtitle mt-1 text-sm text-gray-500">{{ $payment->party?->name ?? '-' }} | BS {{ $payment->created_at_bs }} | Saved {{ $payment->created_at?->format('d M Y, h:i A') ?? '-' }}</p>
                </div>
                <span class="rounded-full px-3 py-1 text-sm font-medium {{ $payment->type === 'received' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' }}">
                    {{ ucfirst($payment->type) }}
                </span>
            </div>

            <dl class="app-stats-grid mt-6 grid gap-4 sm:grid-cols-2">
                <div class="app-stat-card rounded-xl bg-gray-50 p-4">
                    <dt class="app-stat-label text-sm text-gray-500">Amount</dt>
                    <dd class="app-stat-value mt-2 font-mono text-2xl font-semibold text-indigo-700">{{ number_format($payment->amount, 2) }}</dd>
                </div>
                <div class="app-stat-card rounded-xl bg-gray-50 p-4">
                    <dt class="app-stat-label text-sm text-gray-500">Account</dt>
                    <dd class="app-stat-value mt-2 text-lg font-semibold text-gray-900">{{ $payment->account->name }}</dd>
                </div>
                <div class="app-stat-card rounded-xl bg-gray-50 p-4">
                    <dt class="app-stat-label text-sm text-gray-500">{{ $payment->badDebtRecovery ? 'Reference / Transaction ID' : 'Cheque Number' }}</dt>
                    <dd class="app-stat-value mt-2 text-lg font-semibold text-gray-900">{{ $payment->cheque_number ?: '-' }}</dd>
                </div>
                <div class="app-stat-card rounded-xl bg-gray-50 p-4">
                    <dt class="app-stat-label text-sm text-gray-500">Notes</dt>
                    <dd class="app-stat-value mt-2 text-base font-semibold text-gray-900">{{ $payment->notes ?: '-' }}</dd>
                </div>
                <div class="app-stat-card rounded-xl bg-gray-50 p-4 sm:col-span-2">
                    <dt class="app-stat-label text-sm text-gray-500">Linked Bill</dt>
                    <dd class="mt-2 text-sm leading-6 text-gray-900">
                        @if ($payment->sale)
                            Sale #{{ $payment->sale->id }} / {{ $payment->sale->party->name ?? $payment->party->name }} / {{ number_format($payment->sale->total, 2) }}
                        @elseif ($payment->purchase)
                            Purchase #{{ $payment->purchase->id }} / {{ $payment->purchase->party->name ?? $payment->party->name }} / {{ number_format($payment->purchase->total, 2) }}
                        @elseif ($payment->badDebtRecovery)
                            Bad Debt Recovery #{{ $payment->badDebtRecovery->id }} / Write-Off #{{ $payment->badDebtRecovery->badDebt_id }}
                        @elseif ($payment->employeeSalaryExpense)
                            Salary Sheet #{{ $payment->employeeSalaryExpense->id }} / {{ $payment->employeeSalaryExpense->employee_name }} / {{ $payment->employeeSalaryExpense->salary_month }}
                        @else
                            Advance payment
                        @endif
                    </dd>
                </div>
            </dl>
        </div>
    </div>
@endsection
