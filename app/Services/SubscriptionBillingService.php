<?php

namespace App\Services;

use App\Models\PlatformBillingSetting;
use App\Models\SubscriptionInvoice;
use App\Models\Tenant;
use App\Models\TenantModulePrice;
use App\Models\TenantPaymentSubmission;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Carbon;

class SubscriptionBillingService
{
    public function __construct(
        private readonly DatabaseManager $db,
        private readonly TenantFeatureService $features,
    ) {}

    public function settings(): PlatformBillingSetting
    {
        return PlatformBillingSetting::query()->firstOrCreate([], [
            'base_monthly_price' => 0,
        ]);
    }

    public function modulePrices(): array
    {
        return TenantModulePrice::query()
            ->pluck('monthly_price', 'module_key')
            ->map(fn ($price) => (float) $price)
            ->all();
    }

    public function createInvoice(Tenant $tenant, int $days, array $requestedModules): SubscriptionInvoice
    {
        $days = max(1, $days);
        $requestedModules = $this->features->resolveModules($requestedModules);
        $baseMonthlyPrice = (float) $this->settings()->base_monthly_price;
        $modulePrices = $this->modulePrices();

        return $this->db->transaction(function () use ($tenant, $days, $requestedModules, $baseMonthlyPrice, $modulePrices): SubscriptionInvoice {
            $baseAmount = $this->prorate($baseMonthlyPrice, $days);
            $moduleAmount = 0.0;

            $invoice = SubscriptionInvoice::query()->create([
                'tenant_id' => $tenant->id,
                'invoice_number' => $this->nextInvoiceNumber(),
                'days' => $days,
                'requested_modules' => $requestedModules,
                'base_amount' => $baseAmount,
                'module_amount' => 0,
                'total_amount' => 0,
                'status' => SubscriptionInvoice::STATUS_PENDING,
            ]);

            $invoice->lines()->create([
                'description' => "Base subscription ({$days} days)",
                'module_key' => null,
                'monthly_price' => $baseMonthlyPrice,
                'days' => $days,
                'amount' => $baseAmount,
            ]);

            foreach ($requestedModules as $moduleKey) {
                $monthlyPrice = (float) ($modulePrices[$moduleKey] ?? 0);
                $amount = $this->prorate($monthlyPrice, $days);
                $moduleAmount += $amount;

                $invoice->lines()->create([
                    'description' => $this->features->label($moduleKey).' add-on',
                    'module_key' => $moduleKey,
                    'monthly_price' => $monthlyPrice,
                    'days' => $days,
                    'amount' => $amount,
                ]);
            }

            $invoice->update([
                'module_amount' => $moduleAmount,
                'total_amount' => $baseAmount + $moduleAmount,
            ]);

            return $invoice->refresh()->load('lines');
        });
    }

    public function approveSubmission(TenantPaymentSubmission $submission, ?string $adminNote = null): void
    {
        $this->db->transaction(function () use ($submission, $adminNote): void {
            $submission->loadMissing('invoice.tenant');

            $invoice = $submission->invoice;
            $tenant = $invoice->tenant;

            $startsAt = $tenant->expires_at instanceof Carbon && $tenant->expires_at->isFuture()
                ? $tenant->expires_at->copy()
                : now();

            $tenant->update([
                'expires_at' => $startsAt->addDays((int) $invoice->days)->endOfDay(),
                'blocked_at' => null,
                'block_message' => null,
            ]);

            $requestedModules = $invoice->requested_modules ?? [];
            if ($requestedModules !== []) {
                $currentModules = $this->features->enabledModulesForTenant($tenant);
                $this->features->assignModules($tenant, array_values(array_unique(array_merge($currentModules, $requestedModules))));
            }

            $invoice->update([
                'status' => SubscriptionInvoice::STATUS_PAID,
                'approved_at' => now(),
                'rejected_at' => null,
                'admin_note' => $adminNote,
            ]);

            $submission->update([
                'status' => TenantPaymentSubmission::STATUS_APPROVED,
                'approved_at' => now(),
                'rejected_at' => null,
                'admin_note' => $adminNote,
            ]);
        });
    }

    public function rejectSubmission(TenantPaymentSubmission $submission, ?string $adminNote = null): void
    {
        $this->db->transaction(function () use ($submission, $adminNote): void {
            $submission->update([
                'status' => TenantPaymentSubmission::STATUS_REJECTED,
                'approved_at' => null,
                'rejected_at' => now(),
                'admin_note' => $adminNote,
            ]);

            $submission->invoice()->update([
                'status' => SubscriptionInvoice::STATUS_REJECTED,
                'approved_at' => null,
                'rejected_at' => now(),
                'admin_note' => $adminNote,
            ]);
        });
    }

    private function prorate(float $monthlyPrice, int $days): float
    {
        return round(($monthlyPrice / 30) * $days, 2);
    }

    private function nextInvoiceNumber(): string
    {
        $prefix = 'INV-'.now()->format('Ymd').'-';
        $count = SubscriptionInvoice::query()
            ->where('invoice_number', 'like', $prefix.'%')
            ->lockForUpdate()
            ->count();

        return $prefix.str_pad((string) ($count + 1), 6, '0', STR_PAD_LEFT);
    }
}
