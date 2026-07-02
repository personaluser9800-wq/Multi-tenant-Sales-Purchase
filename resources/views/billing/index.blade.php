@extends('layouts.app')

@section('content')
    <div class="space-y-6">
        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-400">Subscription</p>
                    <h2 class="mt-1 text-2xl font-semibold text-gray-900">{{ $tenant->name }}</h2>
                    <p class="mt-2 text-sm text-gray-600">
                        Status: <span class="font-semibold capitalize text-gray-900">{{ $tenant->subscriptionStatus() }}</span>
                        @if ($tenant->expires_at)
                            <span class="mx-2 text-gray-300">|</span>
                            Expires: {{ $tenant->expires_at->format('d M Y') }}
                        @endif
                    </p>
                    @if ($tenant->isBlocked())
                        <div class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                            {{ $tenant->block_message ?: 'This tenant has been blocked. Please contact support.' }}
                        </div>
                    @elseif ($tenant->isInGracePeriod())
                        <div class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                            Subscription expired. {{ $tenant->graceDaysRemaining() }} grace days remain for sales and purchase bill entry only.
                        </div>
                    @elseif ($tenant->isLockedForExpiry())
                        <div class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                            Subscription expired more than 30 days ago. Renew to unlock the workspace.
                        </div>
                    @endif
                </div>
                <a href="{{ route('privacy-policy') }}" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Privacy Policy</a>
            </div>
        </div>

        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_380px]">
            <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                <h3 class="text-lg font-semibold text-gray-900">Buy Days</h3>
                <p class="mt-1 text-sm text-gray-500">Generate an invoice, pay using a QR/account below, then submit the payment reference.</p>

                <form method="POST" action="{{ route('billing.invoices.store') }}" class="mt-5 space-y-5">
                    @csrf
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="days" class="block text-sm font-medium text-gray-700">Days</label>
                            <input id="days" name="days" type="number" min="1" max="365" value="{{ old('days', 30) }}" required class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200">
                        </div>
                        <div class="rounded-lg border border-indigo-100 bg-indigo-50 px-4 py-3 text-sm text-indigo-800">
                            Base monthly price: <span class="font-mono font-semibold">{{ number_format((float) $billingSettings->base_monthly_price, 2) }}</span>
                        </div>
                    </div>

                    <div>
                        <p class="text-sm font-semibold text-gray-900">Requested Add-on Modules</p>
                        <div class="mt-3 grid gap-3 sm:grid-cols-2">
                            @foreach ($modules as $moduleKey => $module)
                                <label class="flex items-start gap-3 rounded-lg border border-gray-200 px-4 py-3">
                                    <input type="checkbox" name="modules[]" value="{{ $moduleKey }}" @checked(in_array($moduleKey, old('modules', $enabledModules), true)) class="mt-1 h-4 w-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500">
                                    <span>
                                        <span class="block text-sm font-semibold text-gray-900">{{ $module['label'] }}</span>
                                        <span class="block text-xs text-gray-500">Monthly add-on: {{ number_format((float) ($modulePrices[$moduleKey] ?? 0), 2) }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <button type="submit" class="rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700">Generate Invoice</button>
                </form>
            </section>

            <aside class="space-y-4">
                <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                    <h3 class="text-lg font-semibold text-gray-900">Payment Methods</h3>
                    <div class="mt-4 space-y-4">
                        @forelse ($paymentMethods as $method)
                            <div class="flex flex-col gap-4 rounded-lg border border-gray-200 p-4 sm:flex-row sm:items-start sm:justify-between">
                                <div class="min-w-0 flex-1">
                                    <p class="font-semibold text-gray-900">{{ $method->name }}</p>
                                    @if ($method->account_name)
                                        <p class="mt-1 text-sm text-gray-600">Account: {{ $method->account_name }}</p>
                                    @endif
                                    @if ($method->account_number)
                                        <p class="mt-1 break-all font-mono text-sm text-gray-700">{{ $method->account_number }}</p>
                                    @endif
                                    @if ($method->instructions)
                                        <p class="mt-3 text-sm text-gray-500">{{ $method->instructions }}</p>
                                    @endif
                                </div>
                                @if ($method->qr_path)
                                    <div class="shrink-0 sm:text-right">
                                        <img src="{{ asset('storage/'.$method->qr_path) }}" alt="{{ $method->name }} QR" class="rounded-lg border border-gray-200 object-contain" style="width: 9rem; height: 9rem; max-width: 9rem;">
                                    </div>
                                @endif
                            </div>
                        @empty
                            <p class="text-sm text-gray-500">No payment methods are available yet.</p>
                        @endforelse
                    </div>
                </section>
            </aside>
        </div>

        <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <h3 class="text-lg font-semibold text-gray-900">Invoices</h3>
            <div class="mt-4 space-y-5">
                @forelse ($invoices as $invoice)
                    <div class="rounded-lg border border-gray-200 p-4">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <p class="font-semibold text-gray-900">{{ $invoice->invoice_number }}</p>
                                <p class="mt-1 text-sm text-gray-500">{{ $invoice->days }} days | Remarks/reference: {{ $invoice->invoice_number }}</p>
                            </div>
                            <div class="text-left sm:text-right">
                                <p class="font-mono text-lg font-semibold text-gray-900">{{ number_format((float) $invoice->total_amount, 2) }}</p>
                                <p class="text-sm capitalize text-gray-500">{{ $invoice->status }}</p>
                            </div>
                        </div>

                        <div class="mt-3 overflow-x-auto">
                            <table class="min-w-full text-sm">
                                <tbody>
                                    @foreach ($invoice->lines as $line)
                                        <tr class="border-t border-gray-100">
                                            <td class="py-2 text-gray-700">{{ $line->description }}</td>
                                            <td class="py-2 text-right font-mono text-gray-800">{{ number_format((float) $line->amount, 2) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        @if ($invoice->status === \App\Models\SubscriptionInvoice::STATUS_PENDING)
                            <form method="POST" action="{{ route('billing.payments.store', $invoice) }}" enctype="multipart/form-data" class="mt-4 grid gap-3 lg:grid-cols-5">
                                @csrf
                                <select name="platform_payment_method_id" class="rounded-lg border border-gray-300 px-3 py-2 text-sm">
                                    <option value="">Payment method</option>
                                    @foreach ($paymentMethods as $method)
                                        <option value="{{ $method->id }}">{{ $method->name }}</option>
                                    @endforeach
                                </select>
                                <input name="reference" value="{{ old('reference', $invoice->invoice_number) }}" maxlength="120" class="rounded-lg border border-gray-300 px-3 py-2 text-sm" placeholder="Reference / remarks">
                                <input name="amount" type="number" step="0.01" min="0.01" value="{{ old('amount', $invoice->total_amount) }}" required class="rounded-lg border border-gray-300 px-3 py-2 text-sm" placeholder="Amount">
                                <input name="proof" type="file" accept=".jpg,.jpeg,.png,.webp,.pdf" class="rounded-lg border border-gray-300 px-3 py-2 text-sm">
                                <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Submit Payment</button>
                            </form>
                        @endif

                        @foreach ($invoice->paymentSubmissions as $submission)
                            <div class="mt-3 rounded-lg border border-gray-100 bg-gray-50 px-3 py-2 text-sm text-gray-600">
                                Payment {{ $submission->status }}: {{ number_format((float) $submission->amount, 2) }}
                                @if ($submission->admin_note)
                                    <span class="block text-gray-500">Admin note: {{ $submission->admin_note }}</span>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @empty
                    <p class="text-sm text-gray-500">No invoices generated yet.</p>
                @endforelse
            </div>
        </section>
    </div>
@endsection
