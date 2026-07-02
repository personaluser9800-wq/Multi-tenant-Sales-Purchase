<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionInvoice;
use App\Models\Tenant;
use App\Models\TenantPaymentSubmission;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $tenants = Tenant::query()
            ->withCount([
                'modules',
                'paymentSubmissions as pending_payment_submissions_count' => fn ($query) => $query->where('status', TenantPaymentSubmission::STATUS_PENDING),
            ])
            ->orderBy('name')
            ->get();

        $statusCounts = $tenants
            ->groupBy(fn (Tenant $tenant) => $tenant->subscriptionStatus())
            ->map->count();

        $expiringSoon = $tenants
            ->filter(fn (Tenant $tenant) => $tenant->expires_at !== null
                && $tenant->subscriptionStatus() === 'active'
                && $tenant->expires_at->betweenIncluded(now(), now()->addDays(14)))
            ->sortBy('expires_at')
            ->take(8)
            ->values();

        $attentionTenants = $tenants
            ->filter(fn (Tenant $tenant) => in_array($tenant->subscriptionStatus(), ['grace', 'locked', 'blocked'], true))
            ->sortBy(fn (Tenant $tenant) => match ($tenant->subscriptionStatus()) {
                'blocked' => 0,
                'locked' => 1,
                default => 2,
            })
            ->take(8)
            ->values();

        $pendingPayments = TenantPaymentSubmission::query()
            ->with(['tenant', 'invoice', 'paymentMethod'])
            ->where('status', TenantPaymentSubmission::STATUS_PENDING)
            ->latest()
            ->limit(8)
            ->get();

        return view('super-admin.dashboard', [
            'tenantCount' => $tenants->count(),
            'activeCount' => (int) ($statusCounts['active'] ?? 0),
            'graceCount' => (int) ($statusCounts['grace'] ?? 0),
            'lockedCount' => (int) ($statusCounts['locked'] ?? 0),
            'blockedCount' => (int) ($statusCounts['blocked'] ?? 0),
            'expiringSoonCount' => $expiringSoon->count(),
            'pendingPaymentCount' => TenantPaymentSubmission::query()
                ->where('status', TenantPaymentSubmission::STATUS_PENDING)
                ->count(),
            'pendingInvoiceAmount' => (float) SubscriptionInvoice::query()
                ->where('status', SubscriptionInvoice::STATUS_PENDING)
                ->sum('total_amount'),
            'expiringSoon' => $expiringSoon,
            'attentionTenants' => $attentionTenants,
            'pendingPayments' => $pendingPayments,
            'recentTenants' => $this->recentTenants($tenants),
        ]);
    }

    /**
     * @param  Collection<int, Tenant>  $tenants
     * @return Collection<int, Tenant>
     */
    private function recentTenants(Collection $tenants): Collection
    {
        return $tenants
            ->sortByDesc('created_at')
            ->take(6)
            ->values();
    }
}
