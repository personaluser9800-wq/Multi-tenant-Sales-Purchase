<?php

namespace App\Http\Controllers;

use App\Helpers\DateHelper;
use App\Http\Requests\StoreBadDebtRecoveryRequest;
use App\Http\Requests\StoreBadDebtRequest;
use App\Models\BadDebt;
use App\Models\Party;
use App\Services\BadDebtService;
use App\Services\LedgerService;
use App\Services\TenantFeatureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class BadDebtController extends Controller
{
    public function __construct(
        private readonly BadDebtService $service,
        private readonly LedgerService $ledger,
    ) {}

    public function store(StoreBadDebtRequest $request, Party $party): RedirectResponse|JsonResponse
    {
        $this->authorize('update', $party);
        $this->ledger->ensureCompatibilitySchema();

        $validated = $request->validated();
        $validated['date'] = filled($validated['date_bs'] ?? null)
            ? DateHelper::toDateInt((string) $validated['date_bs'])
            : DateHelper::currentBsInt();

        try {
            $badDebt = $this->service->writeOff($party, $validated);
        } catch (InvalidArgumentException $exception) {
            return $this->badDebtFailureResponse($request, $party, $exception->getMessage(), 'amount');
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'message' => 'Bad debt written off successfully.',
                'bad_debt' => [
                    'id' => $badDebt->id,
                    'amount' => number_format((float) $badDebt->amount, 2, '.', ''),
                    'date_bs' => DateHelper::fromDateInt((int) $badDebt->date),
                ],
            ], 201);
        }

        return redirect()
            ->route('parties.ledger', $party)
            ->with('success', 'Bad debt written off successfully.');
    }

    public function storeRecovery(StoreBadDebtRecoveryRequest $request, Party $party, BadDebt $badDebt): RedirectResponse|JsonResponse
    {
        $this->authorize('update', $party);
        $this->ledger->ensureCompatibilitySchema();

        if ((int) $badDebt->party_id !== (int) $party->id) {
            abort(404);
        }

        if (! app(TenantFeatureService::class)->tenantHasModule($request->user(), 'payments')) {
            abort(404);
        }

        $validated = $request->validated();
        $validated['date'] = filled($validated['date_bs'] ?? null)
            ? DateHelper::toDateInt((string) $validated['date_bs'])
            : DateHelper::currentBsInt();

        try {
            $recovery = $this->service->recover($badDebt, $validated);
        } catch (InvalidArgumentException $exception) {
            return $this->badDebtFailureResponse($request, $party, $exception->getMessage(), 'amount');
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'message' => 'Bad debt recovery saved successfully.',
                'recovery' => [
                    'id' => $recovery->id,
                    'amount' => number_format((float) $recovery->amount, 2, '.', ''),
                    'date_bs' => DateHelper::fromDateInt((int) $recovery->date),
                    'payment_id' => $recovery->payment_id,
                ],
            ], 201);
        }

        return redirect()
            ->route('parties.ledger', $party)
            ->with('success', 'Bad debt recovery saved successfully.');
    }

    private function badDebtFailureResponse(StoreBadDebtRequest|StoreBadDebtRecoveryRequest $request, Party $party, string $message, string $field): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson() || $request->ajax()) {
            throw ValidationException::withMessages([
                $field => $message,
            ]);
        }

        return redirect()
            ->route('parties.ledger', $party)
            ->withErrors([$field => $message]);
    }
}
