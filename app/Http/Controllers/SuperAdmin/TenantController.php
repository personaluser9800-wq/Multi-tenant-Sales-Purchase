<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Helpers\DateHelper;
use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\TenantPaymentSubmission;
use App\Models\User;
use App\Services\SubscriptionBillingService;
use App\Services\SuperAdminAuditLogger;
use App\Services\TenantFeatureService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use InvalidArgumentException;

class TenantController extends Controller
{
    public function __construct(
        private readonly TenantFeatureService $features,
        private readonly SuperAdminAuditLogger $auditLogger,
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'in:active,grace,locked,blocked'],
            'expiry' => ['nullable', 'in:expiring_soon,expired,no_expiry'],
        ]);

        $tenants = Tenant::query()
            ->withCount([
                'modules',
                'paymentSubmissions as pending_payment_submissions_count' => fn ($query) => $query->where('status', TenantPaymentSubmission::STATUS_PENDING),
            ])
            ->when($filters['q'] ?? null, function ($query, string $term): void {
                $likeTerm = '%'.trim($term).'%';

                $query->where(function ($subQuery) use ($likeTerm): void {
                    $subQuery
                        ->where('name', 'like', $likeTerm)
                        ->orWhere('code', 'like', $likeTerm);
                });
            })
            ->orderBy('name')
            ->get()
            ->filter(function (Tenant $tenant) use ($filters): bool {
                if (($filters['status'] ?? null) && $tenant->subscriptionStatus() !== $filters['status']) {
                    return false;
                }

                return match ($filters['expiry'] ?? null) {
                    'expiring_soon' => $tenant->expires_at !== null
                        && $tenant->subscriptionStatus() === 'active'
                        && $tenant->expires_at->betweenIncluded(now(), now()->addDays(14)),
                    'expired' => $tenant->isExpired(),
                    'no_expiry' => $tenant->expires_at === null,
                    default => true,
                };
            })
            ->values();

        return view('super-admin.tenants.index', [
            'tenants' => $tenants,
            'moduleLabels' => collect($this->features->registry())
                ->mapWithKeys(fn (array $definition, string $module) => [$module => $definition['label']])
                ->all(),
            'defaultModules' => $this->features->defaultModuleKeys(),
            'filters' => [
                'q' => $filters['q'] ?? null,
                'status' => $filters['status'] ?? null,
                'expiry' => $filters['expiry'] ?? null,
            ],
        ]);
    }

    public function edit(Tenant $tenant): View
    {
        $tenant->load([
            'users' => fn ($query) => $query->orderBy('role')->orderBy('name'),
            'subscriptionInvoices' => fn ($query) => $query
                ->with(['paymentSubmissions.paymentMethod', 'lines'])
                ->latest()
                ->limit(10),
        ]);

        return view('super-admin.tenants.edit', [
            'tenant' => $tenant,
            'modules' => $this->features->registry(),
            'enabledModules' => $this->features->enabledModulesForTenant($tenant),
            'dataSummary' => $this->dataSummary($tenant),
            'latestTransaction' => $this->latestTransaction($tenant),
        ]);
    }

    public function update(Request $request, Tenant $tenant): RedirectResponse
    {
        $validated = $request->validate([
            'modules' => ['nullable', 'array'],
            'modules.*' => ['required', 'string'],
        ]);

        $previousModules = $this->features->enabledModulesForTenant($tenant);

        try {
            $resolvedModules = $this->features->assignModules($tenant, $validated['modules'] ?? []);
        } catch (InvalidArgumentException $exception) {
            return back()
                ->withInput()
                ->withErrors([
                    'modules' => $exception->getMessage(),
                ]);
        }

        $this->auditLogger->log($request, $tenant, 'tenant.modules.updated', $tenant, [
            'previous_modules' => $previousModules,
            'resolved_modules' => $resolvedModules,
        ]);

        return $this->redirectToReturnUrl('super-admin.tenants.edit', $tenant)
            ->with('success', 'Tenant modules updated: '.implode(', ', $resolvedModules));
    }

    public function updateSubscription(Request $request, Tenant $tenant): RedirectResponse
    {
        $validated = $request->validate([
            'expires_at' => ['nullable', 'date'],
        ]);

        $previousExpiresAt = $tenant->expires_at?->toDateTimeString();

        $tenant->update([
            'expires_at' => filled($validated['expires_at'] ?? null)
                ? Carbon::parse($validated['expires_at'])->endOfDay()
                : null,
        ]);

        $this->auditLogger->log($request, $tenant, 'tenant.subscription.updated', $tenant, [
            'previous_expires_at' => $previousExpiresAt,
            'new_expires_at' => $tenant->fresh()->expires_at?->toDateTimeString(),
        ]);

        return $this->redirectToReturnUrl('super-admin.tenants.edit', $tenant)
            ->with('success', 'Tenant expiry updated.');
    }

    public function resetPassword(Request $request, Tenant $tenant): RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = User::query()
            ->where('tenant_id', $tenant->id)
            ->whereKey($validated['user_id'])
            ->firstOrFail();

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        $this->auditLogger->log($request, $tenant, 'tenant.user.password_reset', $user, [
            'user_id' => $user->id,
            'user_email' => $user->email,
        ]);

        return $this->redirectToReturnUrl('super-admin.tenants.edit', $tenant)
            ->with('success', "Password changed for {$user->name}.");
    }

    public function block(Request $request, Tenant $tenant): RedirectResponse
    {
        $validated = $request->validate([
            'block_message' => ['required', 'string', 'max:1000'],
        ]);

        $tenant->update([
            'blocked_at' => now(),
            'block_message' => $validated['block_message'],
        ]);

        $this->auditLogger->log($request, $tenant, 'tenant.blocked', $tenant, [
            'block_message' => $validated['block_message'],
        ]);

        return $this->redirectToReturnUrl('super-admin.tenants.edit', $tenant)
            ->with('success', 'Tenant blocked with message.');
    }

    public function unblock(Request $request, Tenant $tenant): RedirectResponse
    {
        $previousBlockMessage = $tenant->block_message;

        $tenant->update([
            'blocked_at' => null,
            'block_message' => null,
        ]);

        $this->auditLogger->log($request, $tenant, 'tenant.unblocked', $tenant, [
            'previous_block_message' => $previousBlockMessage,
        ]);

        return $this->redirectToReturnUrl('super-admin.tenants.edit', $tenant)
            ->with('success', 'Tenant unblocked.');
    }

    public function downloadPaymentProof(Tenant $tenant, TenantPaymentSubmission $paymentSubmission)
    {
        abort_unless((int) $paymentSubmission->tenant_id === (int) $tenant->id, 404);
        abort_unless(filled($paymentSubmission->proof_path) && Storage::disk('local')->exists($paymentSubmission->proof_path), 404);

        return Storage::disk('local')->download($paymentSubmission->proof_path);
    }

    public function approvePayment(
        Request $request,
        Tenant $tenant,
        TenantPaymentSubmission $paymentSubmission,
        SubscriptionBillingService $billing,
    ): RedirectResponse {
        abort_unless((int) $paymentSubmission->tenant_id === (int) $tenant->id, 404);

        $validated = $request->validate([
            'admin_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $billing->approveSubmission($paymentSubmission, $validated['admin_note'] ?? null);

        $this->auditLogger->log($request, $tenant, 'tenant.payment_submission.approved', $paymentSubmission, [
            'amount' => (float) $paymentSubmission->amount,
            'admin_note' => $validated['admin_note'] ?? null,
        ]);

        return $this->redirectToReturnUrl('super-admin.tenants.edit', $tenant)
            ->with('success', 'Payment approved and tenant subscription extended.');
    }

    public function rejectPayment(
        Request $request,
        Tenant $tenant,
        TenantPaymentSubmission $paymentSubmission,
        SubscriptionBillingService $billing,
    ): RedirectResponse {
        abort_unless((int) $paymentSubmission->tenant_id === (int) $tenant->id, 404);

        $validated = $request->validate([
            'admin_note' => ['required', 'string', 'max:1000'],
        ]);

        $billing->rejectSubmission($paymentSubmission, $validated['admin_note']);

        $this->auditLogger->log($request, $tenant, 'tenant.payment_submission.rejected', $paymentSubmission, [
            'amount' => (float) $paymentSubmission->amount,
            'admin_note' => $validated['admin_note'],
        ]);

        return $this->redirectToReturnUrl('super-admin.tenants.edit', $tenant)
            ->with('success', 'Payment submission rejected.');
    }

    private function dataSummary(Tenant $tenant): array
    {
        $tenantId = $tenant->id;

        return [
            'Users' => User::query()->where('tenant_id', $tenantId)->count(),
            'Parties' => DB::table('parties')->where('tenant_id', $tenantId)->count(),
            'Accounts' => DB::table('accounts')->where('tenant_id', $tenantId)->count(),
            'Sales Count' => DB::table('sales')->where('tenant_id', $tenantId)->whereNull('deleted_at')->count(),
            'Sales Total' => (float) DB::table('sales')->where('tenant_id', $tenantId)->whereNull('deleted_at')->sum('total'),
            'Purchases Count' => DB::table('purchases')->where('tenant_id', $tenantId)->whereNull('deleted_at')->count(),
            'Purchases Total' => (float) DB::table('purchases')->where('tenant_id', $tenantId)->whereNull('deleted_at')->sum('total'),
            'Payments Count' => DB::table('payments')->where('tenant_id', $tenantId)->whereNull('deleted_at')->count(),
            'Payments Total' => (float) DB::table('payments')->where('tenant_id', $tenantId)->whereNull('deleted_at')->sum('amount'),
            'Restaurant Tables' => Schema::hasTable('restaurant_tables') ? DB::table('restaurant_tables')->where('tenant_id', $tenantId)->count() : 0,
            'Restaurant Orders' => Schema::hasTable('restaurant_orders') ? DB::table('restaurant_orders')->where('tenant_id', $tenantId)->count() : 0,
        ];
    }

    /**
     * @return array{type:string, reference:string, amount:float, date:string}|null
     */
    private function latestTransaction(Tenant $tenant): ?array
    {
        $tenantId = $tenant->id;

        $sales = DB::table('sales')
            ->selectRaw("'Sale' as type, id, total as amount, date, created_at")
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at');

        if (Schema::hasColumn('sales', 'status')) {
            $sales->where(function ($query): void {
                $query->whereNull('status')->orWhere('status', 'active');
            });
        }

        $purchases = DB::table('purchases')
            ->selectRaw("'Purchase' as type, id, total as amount, date, created_at")
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at');

        if (Schema::hasColumn('purchases', 'status')) {
            $purchases->where(function ($query): void {
                $query->whereNull('status')->orWhere('status', 'active');
            });
        }

        $payments = DB::table('payments')
            ->selectRaw("'Payment' as type, id, amount, date, created_at")
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at');

        $latest = DB::query()
            ->fromSub($sales->unionAll($purchases)->unionAll($payments), 'tenant_transactions')
            ->orderByDesc('date')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        if (! $latest) {
            return null;
        }

        return [
            'type' => (string) $latest->type,
            'reference' => '#'.$latest->id,
            'amount' => (float) $latest->amount,
            'date' => DateHelper::fromDateInt((int) $latest->date),
        ];
    }
}
