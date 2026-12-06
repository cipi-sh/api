<?php

namespace CipiApi\Http\Controllers;

use CipiApi\Services\CipiAppStatusService;
use CipiApi\Services\CipiValidationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

/**
 * `GET /apps/{name}/status` (Cipi CLI ≥ 5.26.0): the scheduler's last run, the
 * processes, the size of the databases and of the Valkey, and the checks on the
 * .env — what the panel's Health section shows. Synchronous, read-only; 503 on
 * an older core.
 */
class AppStatusController extends Controller
{
    public function __construct(
        protected CipiAppStatusService $status,
        protected CipiValidationService $validator,
    ) {}

    public function show(string $name): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }

        try {
            return response()->json(['data' => $this->status->status($name)], 200);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }
    }
}
