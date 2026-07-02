<?php

use App\Http\Controllers\Api\ProcurementUpdateController;
use Illuminate\Support\Facades\Route;

Route::middleware('procurement_ingest')->group(function () {
    Route::post('/procurement-updates', [ProcurementUpdateController::class, 'store']);
});
