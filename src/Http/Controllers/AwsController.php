<?php

namespace CipiApi\Http\Controllers;

use CipiApi\Services\CipiAwsService;
use CipiApi\Services\CipiJobService;
use CipiApi\Services\CipiValidationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * AWS for an app (`cipi aws`, Cipi CLI ≥ 5.30.0): mail through SES, files on
 * S3. Reading is synchronous (`aws-view`); what calls AWS to change something
 * is a job (`aws-manage`). There is no route that deletes an identity, a
 * bucket or AWS from the server: that is the server's shell.
 *
 * 409 when the server is not on EC2 or AWS is not set up on it yet (the
 * answer says what to do), 503 on an older core or a CLI failure.
 */
class AwsController extends Controller
{
    public function __construct(
        protected CipiAwsService $aws,
        protected CipiJobService $jobs,
        protected CipiValidationService $validator,
    ) {}

    public function server(): JsonResponse
    {
        return $this->read(fn () => $this->aws->server());
    }

    public function policy(): JsonResponse
    {
        return $this->read(fn () => $this->aws->policy());
    }

    public function install(): JsonResponse
    {
        try {
            $this->aws->requireCore();
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }
        $job = $this->jobs->dispatch('aws-install', $this->aws->installCommand(), []);

        return response()->json(['job_id' => $job->id, 'status' => 'pending'], 202);
    }

    public function show(string $name): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }

        return $this->read(fn () => $this->aws->app($name));
    }

    public function doctor(string $name): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }

        return $this->read(fn () => $this->aws->doctor($name));
    }

    public function mailOn(Request $request, string $name): JsonResponse
    {
        return $this->change($request, $name, CipiAwsService::MAIL_RULES, 'aws-mail-on',
            fn (array $in) => $this->aws->mailOnCommand($name, $in));
    }

    public function mailOff(Request $request, string $name): JsonResponse
    {
        return $this->change($request, $name, [], 'aws-mail-off', fn () => $this->aws->mailOffCommand($name));
    }

    public function storageOn(Request $request, string $name): JsonResponse
    {
        return $this->change($request, $name, CipiAwsService::STORAGE_RULES, 'aws-storage-on',
            fn (array $in) => $this->aws->storageOnCommand($name, $in));
    }

    public function storageOff(Request $request, string $name): JsonResponse
    {
        return $this->change($request, $name, [], 'aws-storage-off', fn () => $this->aws->storageOffCommand($name));
    }

    public function sync(Request $request, string $name): JsonResponse
    {
        return $this->change($request, $name, CipiAwsService::SYNC_RULES, 'aws-storage-sync',
            fn (array $in) => $this->aws->syncCommand($name, $in));
    }

    public function rotate(Request $request, string $name): JsonResponse
    {
        return $this->change($request, $name, [], 'aws-keys-rotate', fn () => $this->aws->rotateCommand($name));
    }

    private function read(callable $fn): JsonResponse
    {
        try {
            return response()->json(['data' => $fn()], 200);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], CipiAwsService::isNotSetUp($e->getMessage()) ? 409 : 503);
        }
    }

    private function change(Request $request, string $name, array $rules, string $type, callable $command): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }
        $validated = $rules === [] ? [] : $request->validate($rules);
        if ($err = $this->aws->inputError($validated)) {
            return response()->json(['error' => $err], 422);
        }
        $job = $this->jobs->dispatch($type, $command($validated), ['app' => $name] + $validated);

        return response()->json(['job_id' => $job->id, 'status' => 'pending'], 202);
    }
}
