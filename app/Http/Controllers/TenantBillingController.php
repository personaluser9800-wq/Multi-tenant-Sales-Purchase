<?php

namespace App\Http\Controllers;

use App\Models\PlatformPaymentMethod;
use App\Models\SubscriptionInvoice;
use App\Models\TenantPaymentSubmission;
use App\Services\SubscriptionBillingService;
use App\Services\TenantFeatureService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;

class TenantBillingController extends Controller
{
    public function index(SubscriptionBillingService $billing, TenantFeatureService $features): View
    {
        $tenant = auth()->user()->tenant;

        return view('billing.index', [
            'tenant' => $tenant,
            'billingSettings' => $billing->settings(),
            'paymentMethods' => PlatformPaymentMethod::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),
            'modules' => $features->registry(),
            'enabledModules' => $features->enabledModulesForTenant($tenant),
            'modulePrices' => $billing->modulePrices(),
            'invoices' => SubscriptionInvoice::query()
                ->with(['lines', 'paymentSubmissions.paymentMethod'])
                ->where('tenant_id', $tenant->id)
                ->latest()
                ->limit(10)
                ->get(),
        ]);
    }

    public function storeInvoice(Request $request, SubscriptionBillingService $billing): RedirectResponse
    {
        $validated = $request->validate([
            'days' => ['required', 'integer', 'min:1', 'max:365'],
            'modules' => ['nullable', 'array'],
            'modules.*' => ['required', 'string'],
        ]);

        try {
            $invoice = $billing->createInvoice(
                auth()->user()->tenant,
                (int) $validated['days'],
                $validated['modules'] ?? []
            );
        } catch (InvalidArgumentException $exception) {
            return back()
                ->withInput()
                ->withErrors(['modules' => $exception->getMessage()]);
        }

        return redirect()
            ->route('billing.index')
            ->with('success', "Invoice {$invoice->invoice_number} generated. Use this invoice number as payment remarks.");
    }

    public function downloadProof(TenantPaymentSubmission $paymentSubmission)
    {
        $tenant = auth()->user()->tenant;
        abort_unless((int) $paymentSubmission->tenant_id === (int) $tenant->id, 404);
        abort_unless(filled($paymentSubmission->proof_path) && Storage::disk('local')->exists($paymentSubmission->proof_path), 404);

        return Storage::disk('local')->download($paymentSubmission->proof_path);
    }

    public function submitPayment(Request $request, SubscriptionInvoice $invoice): RedirectResponse
    {
        $tenant = auth()->user()->tenant;
        abort_unless((int) $invoice->tenant_id === (int) $tenant->id, 404);

        if ($invoice->status !== SubscriptionInvoice::STATUS_PENDING) {
            return back()->withErrors([
                'invoice' => 'Payment can only be submitted for a pending invoice.',
            ]);
        }

        $validated = $request->validate([
            'platform_payment_method_id' => [
                'nullable',
                'integer',
                Rule::exists('platform_payment_methods', 'id')->where(fn ($query) => $query->where('is_active', true)),
            ],
            'reference' => ['nullable', 'string', 'max:120'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:4096'],
            'tenant_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $proofPath = $request->hasFile('proof')
            ? $request->file('proof')->store('tenant-payment-proofs/tenant-'.$tenant->id, 'local')
            : null;

        TenantPaymentSubmission::query()->create([
            'subscription_invoice_id' => $invoice->id,
            'tenant_id' => $tenant->id,
            'platform_payment_method_id' => $validated['platform_payment_method_id'] ?? null,
            'reference' => $validated['reference'] ?? null,
            'amount' => $validated['amount'],
            'proof_path' => $proofPath,
            'tenant_note' => $validated['tenant_note'] ?? null,
            'status' => TenantPaymentSubmission::STATUS_PENDING,
        ]);

        return redirect()
            ->route('billing.index')
            ->with('success', 'Payment submitted for super admin approval.');
    }
}
