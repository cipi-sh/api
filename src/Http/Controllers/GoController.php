<?php

namespace CipiApi\Http\Controllers;

use CipiApi\Services\CipiGoCliService;
use CipiApi\Services\CipiJobService;
use CipiApi\Services\CipiValidationService;
use CipiApi\Services\CipiVersionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

/**
 * The Go that Laravel Go apps are compiled with (`cipi go`, Cipi CLI ≥
 * 5.25.0), under the abilities of the Node family those apps belong to:
 * `node-view` to read it, `node-runtimes-manage` to install and update it,
 * `node-manage` for an app's caches.
 *
 * Removing Go is not here: it is a command of the server (`cipi go remove`),
 * refused while an app builds with it.
 */
class GoController extends Controller
{
    public function __construct(
        protected CipiGoCliService $go,
        protected CipiJobService $jobs,
        protected CipiValidationService $validator,
        protected CipiVersionService $version,
    ) {}

    /**
     * The server's Go and every Laravel Go app with the Go its binary was
     * built with (`cipi go status --json`).
     */
    public function status(): JsonResponse
    {
        try {
            return response()->json(['data' => $this->go->status()], 200);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }
    }

    /** The latest stable Go, checked against the checksum go.dev publishes (`cipi go install`). Async job. */
    public function install(): JsonResponse
    {
        return $this->job('install');
    }

    /**
     * The latest stable (`cipi go update`). Nothing restarts: each app is
     * rebuilt by its next deploy. Async job.
     */
    public function update(): JsonResponse
    {
        return $this->job('update');
    }

    /**
     * Remove an app's module cache and build cache (`cipi go clean <app>`).
     * The next deploy downloads and compiles from the start. Async job.
     */
    public function clean(string $name): JsonResponse
    {
        if ($gate = $this->gate()) {
            return $gate;
        }
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }
        if (! $this->validator->isGoApp($name)) {
            return response()->json(['error' => "App '{$name}' is not a Laravel Go app"], 409);
        }
        $job = $this->jobs->dispatch('go-clean', CipiGoCliService::cleanCommand($name), ['app' => $name]);

        return response()->json(['job_id' => $job->id, 'status' => 'pending'], 202);
    }

    protected function job(string $action): JsonResponse
    {
        if ($gate = $this->gate()) {
            return $gate;
        }
        $job = $this->jobs->dispatch('go-'.$action, CipiGoCliService::command($action), []);

        return response()->json(['job_id' => $job->id, 'status' => 'pending'], 202);
    }

    protected function gate(): ?JsonResponse
    {
        try {
            $this->version->require(CipiGoCliService::MIN_CIPI, 'Go from the panel');
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }

        return null;
    }
}
