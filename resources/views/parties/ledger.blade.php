@extends('layouts.app')

@section('content')
    <div class="app-page space-y-6">
        <div class="app-page-header flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="app-page-heading">
                <h1 class="app-page-title text-2xl font-semibold text-gray-900">{{ $party->name }} Ledger</h1>
                <p class="app-page-subtitle text-sm text-gray-500">Running balance derived entirely from ledger rows.</p>
            </div>
            <div class="app-page-actions print:hidden">
                @if ($canWriteOffBadDebt)
                    <button type="button" data-open-bad-debt-modal class="rounded-lg border border-red-200 bg-red-50 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-100">Write Off Bad Debt</button>
                @endif
                @if ($canRecoverBadDebt)
                    <button type="button" data-open-bad-debt-recovery-modal class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2 text-sm font-medium text-emerald-700 hover:bg-emerald-100">Recover Bad Debt</button>
                @endif
                @if ($canUsePayments)
                    <button type="button" data-open-quick-payment-modal class="rounded-lg bg-green-600 px-4 py-2 text-sm font-medium text-white hover:bg-green-700">Quick Payment</button>
                @endif
                <button type="button" onclick="printPartyLedgerTable()" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Print Ledger</button>
            </div>
        </div>

        <form method="GET" action="{{ route('parties.ledger', $party) }}" class="app-filter-card rounded-xl border border-gray-200 bg-white p-4 shadow-sm print:hidden">
            <div class="grid gap-4 md:grid-cols-4">
                <div>
                    @include('partials.bs-date-selector', ['name' => 'from_date_bs', 'label' => 'From BS Date', 'value' => $filters['from_date_bs'] ?? null])
                </div>
                <div>
                    @include('partials.bs-date-selector', ['name' => 'to_date_bs', 'label' => 'To BS Date', 'value' => $filters['to_date_bs'] ?? null])
                </div>
                <div class="flex items-end gap-2 md:col-span-2">
                    <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">Apply</button>
                    <a href="{{ route('parties.ledger', $party) }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Reset</a>
                </div>
            </div>
        </form>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <div class="app-stat-card rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <p class="app-stat-label text-sm text-gray-500">Balance Before Range</p>
                <p class="app-stat-value mt-2 font-mono text-xl font-semibold {{ $openingBalance >= 0 ? 'text-green-600' : 'text-red-500' }}">
                    {{ number_format(abs($openingBalance), 2) }} {{ $openingBalance >= 0 ? 'Receivable' : 'Payable' }}
                </p>
            </div>
            <div class="app-stat-card rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <p class="app-stat-label text-sm text-gray-500">Current Balance</p>
                <p class="app-stat-value mt-2 font-mono text-xl font-semibold {{ $currentBalance >= 0 ? 'text-green-600' : 'text-red-500' }}">
                    {{ number_format(abs($currentBalance), 2) }} {{ $currentBalance >= 0 ? 'Receivable' : 'Payable' }}
                </p>
            </div>
            <div class="app-stat-card rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <p class="app-stat-label text-sm text-gray-500">Open Bad Debt</p>
                <p class="app-stat-value mt-2 font-mono text-xl font-semibold {{ $openBadDebtAmount > 0 ? 'text-red-600' : 'text-gray-900' }}">
                    {{ number_format($openBadDebtAmount, 2) }}
                </p>
            </div>
            <div class="app-stat-card rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <p class="app-stat-label text-sm text-gray-500">Recovered Bad Debt</p>
                <p class="app-stat-value mt-2 font-mono text-xl font-semibold {{ $recoveredBadDebtAmount > 0 ? 'text-emerald-600' : 'text-gray-900' }}">
                    {{ number_format($recoveredBadDebtAmount, 2) }}
                </p>
            </div>
        </div>

        <div id="party-bad-debt-records" class="app-panel rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-5">
            <div class="app-panel-header flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <p class="app-panel-kicker">Bad Debt</p>
                    <h2 class="app-panel-title">Write-Off and Recovery</h2>
                    <p class="app-panel-subtitle">Party-level write-offs are auto-allocated to the oldest unpaid active sales first.</p>
                </div>
                <div class="space-y-1 text-sm text-gray-500 sm:text-right">
                    @if ($canWriteOffBadDebt)
                        <p>Available to write off: <span class="font-semibold text-red-600">{{ number_format($writeOffCapacity, 2) }}</span></p>
                    @endif
                    @if ($openBadDebtAmount > 0 && ! $canRecoverBadDebt)
                        <p>Recovery needs the payments module and at least one cash or bank account.</p>
                    @endif
                </div>
            </div>

            <div class="mt-4 app-mobile-record-list space-y-3 md:hidden">
                @forelse ($badDebts as $badDebt)
                    <div class="app-mobile-record-card rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="app-mobile-record-title text-sm font-semibold text-gray-900">Write-Off #{{ $badDebt->id }}</p>
                                <p class="app-mobile-record-meta mt-1 text-xs text-gray-500">{{ \App\Helpers\DateHelper::fromDateInt((int) $badDebt->date) }}</p>
                            </div>
                            <p class="font-mono text-sm font-semibold text-red-600">{{ number_format((float) $badDebt->amount, 2) }}</p>
                        </div>
                        <div class="mt-3 grid grid-cols-2 gap-3 text-sm">
                            <div>
                                <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Recovered</p>
                                <p class="mt-1 font-mono text-emerald-600">{{ number_format((float) $badDebt->recovered_amount, 2) }}</p>
                            </div>
                            <div>
                                <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Remaining</p>
                                <p class="mt-1 font-mono font-semibold {{ $badDebt->remaining_amount > 0 ? 'text-red-600' : 'text-gray-700' }}">{{ number_format((float) $badDebt->remaining_amount, 2) }}</p>
                            </div>
                        </div>
                        <p class="mt-3 text-xs text-gray-500">{{ $badDebt->notes ?: 'No notes saved.' }}</p>
                        @if ($canRecoverBadDebt && $badDebt->remaining_amount > 0)
                            <div class="mt-4 border-t border-gray-100 pt-3">
                                <button type="button" data-open-bad-debt-recovery-modal data-bad-debt-id="{{ $badDebt->id }}" data-bad-debt-amount="{{ number_format((float) $badDebt->remaining_amount, 2, '.', '') }}" class="text-sm font-medium text-emerald-600 hover:text-emerald-700">Recover This Bad Debt</button>
                            </div>
                        @endif
                    </div>
                @empty
                    <div class="app-mobile-empty rounded-xl border border-dashed border-gray-300 bg-white p-8 text-center text-sm text-gray-500">
                        No bad debt records for this party yet.
                    </div>
                @endforelse
            </div>

            <div class="app-table-shell hidden overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm md:block">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="bg-gray-100 text-xs uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-4 py-3 text-left">Date</th>
                                <th class="px-4 py-3 text-right">Written Off</th>
                                <th class="px-4 py-3 text-right">Recovered</th>
                                <th class="px-4 py-3 text-right">Remaining</th>
                                <th class="px-4 py-3 text-left">Notes</th>
                                <th class="px-4 py-3 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($badDebts as $badDebt)
                                <tr class="border-t border-gray-100">
                                    <td class="px-4 py-3 text-gray-500">{{ \App\Helpers\DateHelper::fromDateInt((int) $badDebt->date) }}</td>
                                    <td class="px-4 py-3 text-right font-mono font-semibold text-red-600">{{ number_format((float) $badDebt->amount, 2) }}</td>
                                    <td class="px-4 py-3 text-right font-mono text-emerald-600">{{ number_format((float) $badDebt->recovered_amount, 2) }}</td>
                                    <td class="px-4 py-3 text-right font-mono font-semibold {{ $badDebt->remaining_amount > 0 ? 'text-red-600' : 'text-gray-700' }}">{{ number_format((float) $badDebt->remaining_amount, 2) }}</td>
                                    <td class="px-4 py-3 text-gray-500">{{ $badDebt->notes ?: '—' }}</td>
                                    <td class="px-4 py-3 text-right">
                                        @if ($canRecoverBadDebt && $badDebt->remaining_amount > 0)
                                            <button type="button" data-open-bad-debt-recovery-modal data-bad-debt-id="{{ $badDebt->id }}" data-bad-debt-amount="{{ number_format((float) $badDebt->remaining_amount, 2, '.', '') }}" class="text-sm font-medium text-emerald-600 hover:text-emerald-700">Recover</button>
                                        @else
                                            <span class="text-sm text-gray-400">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-4 py-10 text-center text-gray-500">No bad debt records for this party yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="space-y-4" x-data="{ viewMode: 'table' }">
            <div class="md:hidden print:hidden">
                <div class="app-segmented inline-flex overflow-hidden rounded-lg border border-gray-300">
                    <button type="button" @click="viewMode = 'table'" class="px-4 py-2 text-sm font-medium" :class="viewMode === 'table' ? 'bg-indigo-600 text-white' : 'bg-white text-gray-700'">Table</button>
                    <button type="button" @click="viewMode = 'card'" class="px-4 py-2 text-sm font-medium" :class="viewMode === 'card' ? 'bg-indigo-600 text-white' : 'bg-white text-gray-700'">Card</button>
                </div>
            </div>

            <div id="party-ledger-print-table" class="app-table-shell overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm" x-show="viewMode === 'table'" x-cloak>
                <div class="overflow-x-auto">
                    <table class="min-w-[720px] w-full text-sm font-mono">
                        <thead class="bg-gray-100 text-xs uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-4 py-3 text-left">Date</th>
                                <th class="px-4 py-3 text-left">Type</th>
                                <th class="px-4 py-3 text-left">Reference</th>
                                <th class="px-4 py-3 text-right text-blue-600">Dr</th>
                                <th class="px-4 py-3 text-right text-orange-500">Cr</th>
                                <th class="px-4 py-3 text-right">Running Balance</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php $running = (float) $openingBalance; @endphp
                            @forelse ($ledgerRows as $row)
                                @php $running += ((float) $row->dr_amount - (float) $row->cr_amount); @endphp
                                <tr class="border-t border-gray-100">
                                    <td class="px-4 py-3 text-gray-500">{{ \App\Helpers\DateHelper::fromDateInt((int) $row->date) }}</td>
                                    <td class="px-4 py-3 capitalize">{{ str_replace('_', ' ', $row->type) }}</td>
                                    <td class="px-4 py-3 text-xs text-gray-500">{{ $row->reference_text ?? ($row->ref_table . ' / ' . $row->ref_id) }}</td>
                                    <td class="px-4 py-3 text-right text-blue-600">{{ $row->dr_amount > 0 ? number_format($row->dr_amount, 2) : '—' }}</td>
                                    <td class="px-4 py-3 text-right text-orange-500">{{ $row->cr_amount > 0 ? number_format($row->cr_amount, 2) : '—' }}</td>
                                    <td class="px-4 py-3 text-right font-semibold {{ $running >= 0 ? 'text-green-600' : 'text-red-500' }}">{{ number_format(abs($running), 2) }} {{ $running >= 0 ? 'Receivable' : 'Payable' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-4 py-10 text-center font-sans text-gray-500">No ledger rows found for this party.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="space-y-3 md:hidden print:hidden" x-show="viewMode === 'card'" x-cloak>
                @php $runningCard = (float) $openingBalance; @endphp
                @forelse ($ledgerRows as $row)
                    @php $runningCard += ((float) $row->dr_amount - (float) $row->cr_amount); @endphp
                    <div class="app-mobile-record-card rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="text-sm font-semibold text-gray-900 capitalize">{{ str_replace('_', ' ', $row->type) }}</p>
                                <p class="text-xs text-gray-500">{{ \App\Helpers\DateHelper::fromDateInt((int) $row->date) }}</p>
                            </div>
                            <p class="text-xs text-gray-500">{{ $row->reference_text ?? ($row->ref_table . ' / ' . $row->ref_id) }}</p>
                        </div>
                        <div class="mt-3 grid grid-cols-3 gap-2 text-xs font-mono">
                            <div>
                                <p class="text-gray-500">Dr</p>
                                <p class="font-semibold text-blue-600">{{ $row->dr_amount > 0 ? number_format($row->dr_amount, 2) : '—' }}</p>
                            </div>
                            <div>
                                <p class="text-gray-500">Cr</p>
                                <p class="font-semibold text-orange-500">{{ $row->cr_amount > 0 ? number_format($row->cr_amount, 2) : '—' }}</p>
                            </div>
                            <div>
                                <p class="text-gray-500">Balance</p>
                                <p class="font-semibold {{ $runningCard >= 0 ? 'text-green-600' : 'text-red-500' }}">{{ number_format(abs($runningCard), 2) }} {{ $runningCard >= 0 ? 'Receivable' : 'Payable' }}</p>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="app-mobile-empty rounded-xl border border-dashed border-gray-300 bg-white p-8 text-center text-sm text-gray-500">No ledger rows found for this party.</div>
                @endforelse
            </div>
        </div>

        @if ($canUsePayments)
            <div id="quick-payment-modal" class="quick-entry-shell fixed inset-0 z-[120] hidden" aria-hidden="true">
                <div class="absolute inset-0 bg-gray-900/50" data-quick-payment-backdrop></div>

                <div class="quick-entry-dialog relative mx-auto mt-10 w-[95%] max-w-xl rounded-xl border border-gray-200 bg-white shadow-xl sm:mt-16">
                    <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                        <h2 class="text-lg font-semibold text-gray-900">Quick Payment</h2>
                        <button type="button" data-quick-payment-close class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">Close</button>
                    </div>

                    <form id="quick-payment-form" action="{{ route('payments.store') }}" method="POST" class="space-y-4 p-5">
                        @csrf
                        <input type="hidden" name="party_id" value="{{ $party->id }}">

                        <div id="quick-payment-errors" class="hidden rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700"></div>

                        @unless($hasAccounts)
                            @include('partials.account-required-notice', ['accountsCreateUrl' => route('accounts.create')])
                        @endunless

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                @include('partials.bs-date-selector', ['name' => 'date_bs', 'label' => 'BS Date', 'value' => \App\Helpers\DateHelper::getCurrentBS()])
                            </div>
                            <div>
                                <label for="quick_payment_type" class="block text-sm font-medium text-gray-700">Direction</label>
                                <select id="quick_payment_type" name="type" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm" @disabled(! $hasAccounts)>
                                    <option value="received" @selected($quickPaymentDefaultType === 'received')>Received</option>
                                    <option value="given" @selected($quickPaymentDefaultType === 'given')>Given</option>
                                </select>
                            </div>
                            <div>
                                <label for="quick_payment_account" class="block text-sm font-medium text-gray-700">Account</label>
                                <select id="quick_payment_account" name="account_id" class="select2 mt-1 w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm" @disabled(! $hasAccounts)>
                                    @unless($hasAccounts)
                                        <option value="">No account available</option>
                                    @endunless
                                    @foreach ($accounts as $account)
                                        <option value="{{ $account->id }}" @selected($defaultCashAccountId === $account->id)>{{ $account->name }} ({{ ucfirst($account->type) }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="quick_payment_amount" class="block text-sm font-medium text-gray-700">Amount</label>
                                <input id="quick_payment_amount" name="amount" type="number" min="0.01" step="0.01" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm" @disabled(! $hasAccounts)>
                            </div>
                            <div>
                                <label for="quick_payment_cheque" class="block text-sm font-medium text-gray-700">Cheque Number</label>
                                <input id="quick_payment_cheque" name="cheque_number" type="text" maxlength="50" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm" placeholder="Optional" @disabled(! $hasAccounts)>
                            </div>
                        </div>

                        <div>
                            <label for="quick_payment_notes" class="block text-sm font-medium text-gray-700">Notes</label>
                            <input id="quick_payment_notes" name="notes" type="text" maxlength="255" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm" placeholder="Optional" @disabled(! $hasAccounts)>
                        </div>

                        <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                            <button type="button" data-quick-payment-close class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Cancel</button>
                            <button type="submit" id="quick-payment-submit" class="rounded-lg bg-green-600 px-4 py-2 text-sm font-medium text-white hover:bg-green-700 disabled:cursor-not-allowed disabled:bg-green-300" @disabled(! $hasAccounts)>Save Payment</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif

        @if ($canWriteOffBadDebt)
            <div id="bad-debt-modal" class="quick-entry-shell fixed inset-0 z-[121] hidden" aria-hidden="true">
                <div class="absolute inset-0 bg-gray-900/50" data-bad-debt-backdrop></div>

                <div class="quick-entry-dialog relative mx-auto mt-10 w-[95%] max-w-lg rounded-xl border border-gray-200 bg-white shadow-xl sm:mt-16">
                    <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                        <div>
                            <h2 class="text-lg font-semibold text-gray-900">Write Off Bad Debt</h2>
                            <p class="mt-1 text-sm text-gray-500">This reduces the party receivable without recording cash.</p>
                        </div>
                        <button type="button" data-bad-debt-close class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">Close</button>
                    </div>

                    <form id="bad-debt-form" action="{{ route('parties.bad-debts.store', $party) }}" method="POST" class="space-y-4 p-5">
                        @csrf

                        <div id="bad-debt-errors" class="hidden rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700"></div>

                        <div class="rounded-lg border border-red-100 bg-red-50 px-3 py-2 text-sm text-red-700">
                            Available to write off right now: <span class="font-semibold">{{ number_format($writeOffCapacity, 2) }}</span>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                @include('partials.bs-date-selector', ['name' => 'date_bs', 'label' => 'BS Date', 'value' => \App\Helpers\DateHelper::getCurrentBS()])
                            </div>
                            <div>
                                <label for="bad_debt_amount" class="block text-sm font-medium text-gray-700">Amount</label>
                                <input id="bad_debt_amount" name="amount" type="number" min="0.01" step="0.01" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm" max="{{ number_format($writeOffCapacity, 2, '.', '') }}">
                            </div>
                        </div>

                        <div>
                            <label for="bad_debt_notes" class="block text-sm font-medium text-gray-700">Notes</label>
                            <input id="bad_debt_notes" name="notes" type="text" maxlength="255" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm" placeholder="Optional reason for the write-off">
                        </div>

                        <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                            <button type="button" data-bad-debt-close class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Cancel</button>
                            <button type="submit" id="bad-debt-submit" class="rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700">Save Write-Off</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif

        @if ($canRecoverBadDebt)
            <div id="bad-debt-recovery-modal" class="quick-entry-shell fixed inset-0 z-[122] hidden" aria-hidden="true">
                <div class="absolute inset-0 bg-gray-900/50" data-bad-debt-recovery-backdrop></div>

                <div class="quick-entry-dialog relative mx-auto mt-10 w-[95%] max-w-2xl rounded-xl border border-gray-200 bg-white shadow-xl sm:mt-16">
                    <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                        <div>
                            <h2 class="text-lg font-semibold text-gray-900">Recover Bad Debt</h2>
                            <p class="mt-1 text-sm text-gray-500">Record the cash collection and link it to an open bad debt write-off.</p>
                        </div>
                        <button type="button" data-bad-debt-recovery-close class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">Close</button>
                    </div>

                    <form
                        id="bad-debt-recovery-form"
                        action="{{ route('parties.bad-debts.recoveries.store', ['party' => $party, 'badDebt' => $recoverableBadDebts->first()->id]) }}"
                        data-action-template="{{ route('parties.bad-debts.recoveries.store', ['party' => $party, 'badDebt' => '__BAD_DEBT__']) }}"
                        method="POST"
                        class="space-y-4 p-5"
                    >
                        @csrf

                        <div id="bad-debt-recovery-errors" class="hidden rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700"></div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label for="bad_debt_recovery_bad_debt_id" class="block text-sm font-medium text-gray-700">Bad Debt Record</label>
                                <select id="bad_debt_recovery_bad_debt_id" name="bad_debt_id" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm" required>
                                    @foreach ($recoverableBadDebts as $badDebt)
                                        <option value="{{ $badDebt->id }}" data-remaining="{{ number_format((float) $badDebt->remaining_amount, 2, '.', '') }}">
                                            #{{ $badDebt->id }} / {{ \App\Helpers\DateHelper::fromDateInt((int) $badDebt->date) }} / Remaining {{ number_format((float) $badDebt->remaining_amount, 2) }}
                                        </option>
                                    @endforeach
                                </select>
                                <p id="bad-debt-recovery-remaining" class="mt-2 text-xs text-gray-500"></p>
                            </div>
                            <div>
                                @include('partials.bs-date-selector', ['name' => 'date_bs', 'label' => 'BS Date', 'value' => \App\Helpers\DateHelper::getCurrentBS()])
                            </div>
                            <div>
                                <label for="bad_debt_recovery_account" class="block text-sm font-medium text-gray-700">Payment Account</label>
                                <select id="bad_debt_recovery_account" name="account_id" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm" required>
                                    @foreach ($accounts as $account)
                                        <option value="{{ $account->id }}" @selected($defaultCashAccountId === $account->id)>{{ $account->name }} ({{ ucfirst($account->type) }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="bad_debt_recovery_amount" class="block text-sm font-medium text-gray-700">Amount</label>
                                <input id="bad_debt_recovery_amount" name="amount" type="number" min="0.01" step="0.01" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm" required>
                            </div>
                            <div>
                                <label for="bad_debt_recovery_reference" class="block text-sm font-medium text-gray-700">Reference / Transaction ID</label>
                                <input id="bad_debt_recovery_reference" name="cheque_number" type="text" maxlength="50" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm" placeholder="Optional for cash">
                            </div>
                        </div>

                        <div>
                            <label for="bad_debt_recovery_notes" class="block text-sm font-medium text-gray-700">Notes</label>
                            <input id="bad_debt_recovery_notes" name="notes" type="text" maxlength="255" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm" placeholder="Optional">
                        </div>

                        <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                            <button type="button" data-bad-debt-recovery-close class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Cancel</button>
                            <button type="submit" id="bad-debt-recovery-submit" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700">Save Recovery</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    </div>
@endsection

@push('scripts')
    <script>
        function printPartyLedgerTable() {
            const tableContainer = document.getElementById('party-ledger-print-table');

            if (!tableContainer) {
                return;
            }

            const printWindow = window.open('', '_blank', 'width=1024,height=768');

            if (!printWindow) {
                return;
            }

            const partyName = @json($party->name . ' Ledger');
            const tableHtml = tableContainer.innerHTML;

            printWindow.document.open();
            printWindow.document.write(`
                <!doctype html>
                <html>
                    <head>
                        <meta charset="utf-8">
                        <title>${partyName}</title>
                        <style>
                            * { box-sizing: border-box; }
                            body { margin: 24px; font-family: Arial, sans-serif; color: #111827; }
                            h1 { margin: 0 0 16px; font-size: 20px; font-weight: 700; }
                            table { width: 100%; border-collapse: collapse; font-size: 12px; }
                            th, td { border: 1px solid #d1d5db; padding: 8px; vertical-align: top; text-align: left; }
                            th { background: #f3f4f6; text-transform: uppercase; font-size: 11px; letter-spacing: .03em; }
                            .text-right { text-align: right; }
                            .text-blue-600, .text-orange-500, .text-green-600, .text-red-500 { color: #111827 !important; }
                            .font-semibold { font-weight: 700; }
                            @page { size: A4 portrait; margin: 12mm; }
                        </style>
                    </head>
                    <body>
                        <h1>${partyName}</h1>
                        ${tableHtml}
                    </body>
                </html>
            `);
            printWindow.document.close();

            printWindow.onload = function () {
                printWindow.focus();
                printWindow.print();
                printWindow.close();
            };
        }

        (function () {
            const renderErrors = (errorsBox, payload, fallbackMessage) => {
                if (!errorsBox) {
                    return;
                }

                const messages = Object.values(payload || {}).flat().filter(Boolean);
                const list = document.createElement('ul');
                list.className = 'list-disc space-y-1 pl-5';

                (messages.length ? messages : [fallbackMessage]).forEach((message) => {
                    const item = document.createElement('li');
                    item.textContent = String(message);
                    list.appendChild(item);
                });

                errorsBox.replaceChildren(list);
                errorsBox.classList.remove('hidden');
            };

            const setupAjaxModal = ({
                modalId,
                formId,
                errorsId,
                submitId,
                openSelector,
                closeSelector,
                fallbackMessage,
                onOpen = null,
                onClose = null,
            }) => {
                const modal = document.getElementById(modalId);
                const form = document.getElementById(formId);
                const errorsBox = document.getElementById(errorsId);
                const submitButton = document.getElementById(submitId);

                if (!modal || !form || !errorsBox || !submitButton) {
                    return;
                }

                const closeModal = () => {
                    modal.classList.add('hidden');
                    modal.setAttribute('aria-hidden', 'true');
                    document.body.classList.remove('overflow-hidden');
                    form.reset();
                    errorsBox.classList.add('hidden');
                    errorsBox.innerHTML = '';
                    onClose?.();
                };

                const openModal = (trigger) => {
                    modal.classList.remove('hidden');
                    modal.setAttribute('aria-hidden', 'false');
                    document.body.classList.add('overflow-hidden');
                    onOpen?.(trigger);
                };

                document.addEventListener('click', (event) => {
                    const openTrigger = event.target.closest(openSelector);
                    if (openTrigger) {
                        event.preventDefault();
                        openModal(openTrigger);
                        return;
                    }

                    if (event.target.closest(closeSelector)) {
                        event.preventDefault();
                        closeModal();
                    }
                });

                document.addEventListener('keydown', (event) => {
                    if (event.key === 'Escape' && !modal.classList.contains('hidden')) {
                        closeModal();
                    }
                });

                form.addEventListener('submit', async (event) => {
                    event.preventDefault();

                    submitButton.disabled = true;
                    errorsBox.classList.add('hidden');
                    errorsBox.innerHTML = '';

                    try {
                        const response = await fetch(form.action, {
                            method: 'POST',
                            headers: {
                                Accept: 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            body: new FormData(form),
                        });

                        const payload = await response.json().catch(() => ({}));

                        if (!response.ok) {
                            renderErrors(errorsBox, payload.errors || { request: [payload.message || fallbackMessage] }, fallbackMessage);
                            return;
                        }

                        window.location.reload();
                    } catch (error) {
                        renderErrors(errorsBox, { request: [fallbackMessage] }, fallbackMessage);
                    } finally {
                        submitButton.disabled = false;
                    }
                });
            };

            setupAjaxModal({
                modalId: 'quick-payment-modal',
                formId: 'quick-payment-form',
                errorsId: 'quick-payment-errors',
                submitId: 'quick-payment-submit',
                openSelector: '[data-open-quick-payment-modal]',
                closeSelector: '[data-quick-payment-close], [data-quick-payment-backdrop]',
                fallbackMessage: 'Could not save payment. Please try again.',
                onOpen: () => document.getElementById('quick_payment_amount')?.focus(),
            });

            setupAjaxModal({
                modalId: 'bad-debt-modal',
                formId: 'bad-debt-form',
                errorsId: 'bad-debt-errors',
                submitId: 'bad-debt-submit',
                openSelector: '[data-open-bad-debt-modal]',
                closeSelector: '[data-bad-debt-close], [data-bad-debt-backdrop]',
                fallbackMessage: 'Could not save the bad debt write-off.',
                onOpen: () => document.getElementById('bad_debt_amount')?.focus(),
            });

            const recoveryForm = document.getElementById('bad-debt-recovery-form');
            const recoverySelect = document.getElementById('bad_debt_recovery_bad_debt_id');
            const recoveryRemaining = document.getElementById('bad-debt-recovery-remaining');
            const recoveryAmount = document.getElementById('bad_debt_recovery_amount');

            const syncRecoveryForm = (selectedBadDebtId, presetAmount = null) => {
                if (!recoveryForm || !recoverySelect || !recoveryRemaining || !recoveryAmount) {
                    return;
                }

                if (selectedBadDebtId) {
                    recoverySelect.value = String(selectedBadDebtId);
                }

                const option = recoverySelect.selectedOptions[0];
                if (!option) {
                    return;
                }

                const remainingAmount = Number.parseFloat(option.dataset.remaining || '0');
                recoveryForm.action = recoveryForm.dataset.actionTemplate.replace('__BAD_DEBT__', option.value);
                recoveryRemaining.textContent = `Remaining on this bad debt: ${remainingAmount.toFixed(2)}`;
                recoveryAmount.max = remainingAmount.toFixed(2);

                if (presetAmount !== null) {
                    recoveryAmount.value = String(presetAmount);
                }
            };

            recoverySelect?.addEventListener('change', () => {
                syncRecoveryForm(recoverySelect.value);
            });

            setupAjaxModal({
                modalId: 'bad-debt-recovery-modal',
                formId: 'bad-debt-recovery-form',
                errorsId: 'bad-debt-recovery-errors',
                submitId: 'bad-debt-recovery-submit',
                openSelector: '[data-open-bad-debt-recovery-modal]',
                closeSelector: '[data-bad-debt-recovery-close], [data-bad-debt-recovery-backdrop]',
                fallbackMessage: 'Could not save the bad debt recovery.',
                onOpen: (trigger) => {
                    syncRecoveryForm(trigger?.dataset.badDebtId || recoverySelect?.value, trigger?.dataset.badDebtAmount ?? null);
                    recoveryAmount?.focus();
                },
                onClose: () => {
                    syncRecoveryForm(recoverySelect?.value);
                },
            });

            syncRecoveryForm(recoverySelect?.value);
        })();
    </script>
@endpush
