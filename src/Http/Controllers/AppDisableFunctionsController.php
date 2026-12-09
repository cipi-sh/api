<?php

namespace CipiApi\Http\Controllers;

use CipiApi\Services\CipiAppDisableFunctionsService;
use CipiApi\Services\CipiJobService;
use CipiApi\Services\CipiValidationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * PHP functions disabled for one app (`cipi ini disable`, Cipi CLI ≥ 5.28.1).
 * Reading is sync; adding is an async job (it restarts the app's PHP-FPM).
 * There is no route that takes a function off the list: that is the server's.
 */
class AppDisableFunctionsController extends Controller
{
    public function __construct(
        protected CipiAppDisableFunctionsService $functions,
        protected CipiJobService $jobs,
        protected CipiValidationService $validator,
    ) {}

    public function show(string $name): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }

        try {
            return response()->json(['data' => $this->functions->show($name)], 200);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }
    }

    public function add(Request $request, string $name): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }

        $validated = $request->validate(CipiAppDisableFunctionsService::RULES);
        if ($err = $this->functions->inputError($name, $validated)) {
            return response()->json(['error' => $err], 422);
        }

        $job = $this->jobs->dispatch(
            'app-disable-functions',
            $this->functions->command($name, $validated),
            ['app' => $name, 'functions' => CipiAppDisableFunctionsService::names($validated)],
        );

        return response()->json(['job_id' => $job->id, 'status' => 'pending'], 202);
    }
}
