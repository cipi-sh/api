<?php

namespace CipiApi\Http\Controllers;

use CipiApi\Services\CipiJobService;
use CipiApi\Services\CipiServerlessService;
use CipiApi\Services\CipiValidationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Lambda for a Laravel app (`cipi serverless`, Cipi CLI ≥ 5.31.0). Reading is
 * synchronous (`serverless-view`); what calls AWS to change something is a
 * job (`serverless-manage`). No route runs artisan on Lambda or removes
 * Lambda from the server: that is the server's shell.
 *
 * 409 when AWS or Lambda is not set up, or Lambda is off for the app (the
 * answer says what to do), 503 on an older core or a CLI failure.
 */
class ServerlessController extends Controller
{
    public function __construct(
        protected CipiServerlessService $sls,
        protected CipiJobService $jobs,
        protected CipiValidationService $validator,
    ) {}

    public function server(): JsonResponse
    {
        return $this->read(fn () => $this->sls->server());
    }

    public function setup(Request $request): JsonResponse
    {
        $validated = $request->validate(CipiServerlessService::SETUP_RULES);
        if ($err = $this->sls->inputError($validated)) {
            return response()->json(['error' => $err], 422);
        }
        $job = $this->jobs->dispatch('serverless-setup', $this->sls->setupCommand($validated), $validated);

        return response()->json(['job_id' => $job->id, 'status' => 'pending'], 202);
    }

    public function show(string $name): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }

        return $this->read(fn () => $this->sls->app($name));
    }

    public function doctor(Request $request, string $name): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }
        $mode = $request->query('mode') === 'primary' ? 'primary' : null;

        return $this->read(fn () => $this->sls->doctor($name, $mode));
    }

    public function logs(Request $request, string $name): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }
        $validated = $request->validate(CipiServerlessService::LOGS_RULES);

        return $this->read(fn () => $this->sls->logs($name, $validated));
    }

    public function eject(string $name): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }

        return $this->read(fn () => $this->sls->eject($name));
    }

    public function enable(Request $request, string $name): JsonResponse
    {
        return $this->change($request, $name, CipiServerlessService::ENABLE_RULES, 'serverless-enable',
            fn (array $in) => $this->sls->enableCommand($name, $in));
    }

    public function disable(Request $request, string $name): JsonResponse
    {
        return $this->change($request, $name, [], 'serverless-disable', fn () => $this->sls->disableCommand($name));
    }

    public function deploy(Request $request, string $name): JsonResponse
    {
        return $this->change($request, $name, CipiServerlessService::DEPLOY_RULES, 'serverless-deploy',
            fn (array $in) => $this->sls->deployCommand($name, $in));
    }

    public function envSync(Request $request, string $name): JsonResponse
    {
        return $this->change($request, $name, [], 'serverless-env-sync', fn () => $this->sls->envSyncCommand($name));
    }

    public function cutover(Request $request, string $name): JsonResponse
    {
        return $this->change($request, $name, [], 'serverless-cutover', fn () => $this->sls->cutoverCommand($name));
    }

    public function failback(Request $request, string $name): JsonResponse
    {
        return $this->change($request, $name, [], 'serverless-failback', fn () => $this->sls->failbackCommand($name));
    }

    private function read(callable $fn): JsonResponse
    {
        try {
            return response()->json(['data' => $fn()], 200);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], CipiServerlessService::isNotSetUp($e->getMessage()) ? 409 : 503);
        }
    }

    private function change(Request $request, string $name, array $rules, string $type, callable $command): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }
        $validated = $rules === [] ? [] : $request->validate($rules);
        if ($err = $this->sls->inputError($validated)) {
            return response()->json(['error' => $err], 422);
        }
        $job = $this->jobs->dispatch($type, $command($validated), ['app' => $name] + $validated);

        return response()->json(['job_id' => $job->id, 'status' => 'pending'], 202);
    }
}
