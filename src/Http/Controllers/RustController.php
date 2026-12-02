<?php

namespace CipiApi\Http\Controllers;

use CipiApi\Services\CipiJobService;
use CipiApi\Services\CipiRustCliService;
use CipiApi\Services\CipiValidationService;
use CipiApi\Services\CipiVersionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

/**
 * The Rust toolchain Laravel Rust apps are compiled with (`cipi rust`, Cipi
 * CLI ≥ 5.23.0), under the abilities of the Node family those apps belong to:
 * `node-view` to read it, `node-runtimes-manage` to install, update and prune
 * it, `node-manage` for an app's build cache.
 *
 * Removing Rust is not here: it is a command of the server (`cipi rust
 * remove`), refused while an app builds with it.
 */
class RustController extends Controller
{
    public function __construct(
        protected CipiRustCliService $rust,
        protected CipiJobService $jobs,
        protected CipiValidationService $validator,
        protected CipiVersionService $version,
    ) {}

    /**
     * The server's Rust, the toolchains pinned beside it and the apps that
     * build with each (`cipi rust status --json`).
     */
    public function status(): JsonResponse
    {
        try {
            return response()->json(['data' => $this->rust->status()], 200);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }
    }

    /** Stable Rust through rustup, with the build tools (`cipi rust install`). Async job. */
    public function install(): JsonResponse
    {
        return $this->job('install');
    }

    /**
     * The latest stable, and a pinned beta or nightly (`cipi rust update`).
     * Nothing restarts: each app is rebuilt by its next deploy. Async job.
     */
    public function update(): JsonResponse
    {
        return $this->job('update');
    }

    /** Remove the pinned toolchains no app builds with any more (`cipi rust prune`). Async job. */
    public function prune(): JsonResponse
    {
        return $this->job('prune');
    }

    /**
     * Remove an app's build cache — cargo's target directory and registry
     * (`cipi rust clean <app>`). The next deploy compiles every crate again.
     * Async job.
     */
    public function clean(string $name): JsonResponse
    {
        if ($gate = $this->gate()) {
            return $gate;
        }
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }
        if (! $this->validator->isRustApp($name)) {
            return response()->json(['error' => "App '{$name}' is not a Laravel Rust app"], 409);
        }
        $job = $this->jobs->dispatch('rust-clean', CipiRustCliService::cleanCommand($name), ['app' => $name]);

        return response()->json(['job_id' => $job->id, 'status' => 'pending'], 202);
    }

    protected function job(string $action): JsonResponse
    {
        if ($gate = $this->gate()) {
            return $gate;
        }
        $job = $this->jobs->dispatch('rust-'.$action, CipiRustCliService::command($action), []);

        return response()->json(['job_id' => $job->id, 'status' => 'pending'], 202);
    }

    protected function gate(): ?JsonResponse
    {
        try {
            $this->version->require(CipiRustCliService::MIN_CIPI, 'The Rust toolchain from the panel');
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }

        return null;
    }
}
