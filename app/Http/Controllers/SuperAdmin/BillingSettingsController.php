<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\PlatformPaymentMethod;
use App\Models\TenantModulePrice;
use App\Services\SubscriptionBillingService;
use App\Services\TenantFeatureService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class BillingSettingsController extends Controller
{
    public function index(SubscriptionBillingService $billing, TenantFeatureService $features): View
    {
        return view('super-admin.billing.index', [
            'billingSettings' => $billing->settings(),
            'modules' => $features->registry(),
            'modulePrices' => $billing->modulePrices(),
            'paymentMethods' => PlatformPaymentMethod::query()
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function updatePricing(Request $request, SubscriptionBillingService $billing): RedirectResponse
    {
        $validated = $request->validate([
            'base_monthly_price' => ['required', 'numeric', 'min:0', 'max:999999999.99'],
            'module_prices' => ['nullable', 'array'],
            'module_prices.*' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
        ]);

        $billing->settings()->update([
            'base_monthly_price' => $validated['base_monthly_price'],
        ]);

        foreach (($validated['module_prices'] ?? []) as $moduleKey => $monthlyPrice) {
            TenantModulePrice::query()->updateOrCreate(
                ['module_key' => $moduleKey],
                ['monthly_price' => $monthlyPrice ?? 0]
            );
        }

        return redirect()
            ->route('super-admin.billing.index')
            ->with('success', 'Billing prices updated.');
    }

    public function storePaymentMethod(Request $request): RedirectResponse
    {
        $validated = $this->validatePaymentMethod($request);
        $validated['qr_path'] = $this->storeQr($request);

        PlatformPaymentMethod::query()->create($validated);

        return redirect()
            ->route('super-admin.billing.index')
            ->with('success', 'Payment method added.');
    }

    public function updatePaymentMethod(Request $request, PlatformPaymentMethod $platformPaymentMethod): RedirectResponse
    {
        $validated = $this->validatePaymentMethod($request);
        $qrPath = $this->storeQr($request);

        if ($qrPath !== null) {
            if ($platformPaymentMethod->qr_path) {
                Storage::disk('public')->delete($platformPaymentMethod->qr_path);
            }

            $validated['qr_path'] = $qrPath;
        }

        $platformPaymentMethod->update($validated);

        return redirect()
            ->route('super-admin.billing.index')
            ->with('success', 'Payment method updated.');
    }

    private function validatePaymentMethod(Request $request): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'account_name' => ['nullable', 'string', 'max:160'],
            'account_number' => ['nullable', 'string', 'max:160'],
            'instructions' => ['nullable', 'string', 'max:1000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
            'qr' => ['nullable', 'image', 'max:4096'],
        ]);

        $validated['sort_order'] = (int) ($validated['sort_order'] ?? 0);
        $validated['is_active'] = $request->boolean('is_active');
        unset($validated['qr']);

        return $validated;
    }

    private function storeQr(Request $request): ?string
    {
        return $request->hasFile('qr')
            ? $request->file('qr')->store('platform-payment-methods', 'public')
            : null;
    }
}
