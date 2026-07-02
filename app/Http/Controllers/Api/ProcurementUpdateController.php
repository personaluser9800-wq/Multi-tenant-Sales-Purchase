<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProcurementUpdatesRequest;
use App\Services\Procurement\ProcurementNoticeIngestService;
use Illuminate\Http\JsonResponse;

class ProcurementUpdateController extends Controller
{
    public function __construct(private readonly ProcurementNoticeIngestService $ingest) {}

    public function store(StoreProcurementUpdatesRequest $request): JsonResponse
    {
        $summary = $this->ingest->ingestBatch($request->validated('notices'));

        return response()->json([
            'message' => 'Procurement notices ingested successfully.',
            'summary' => $summary,
        ]);
    }
}
