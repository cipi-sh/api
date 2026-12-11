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
 * S3 — and with Cipi CLI ≥ 5.32.0 its database on RDS, its cache on
 * ElastiCache, its jobs on SQS. Reading is synchronous (`aws-view`); what
 * calls AWS to change something is a job (`aws-manage`). There is no route
 * that deletes an identity, a bucket, a database, a cache, a queue, an
 * instance or AWS from the server: that is the server's shell.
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

    /** GET /aws/instances — the RDS and ElastiCache instances of the server, and the apps on each. */
    public function instances(): JsonResponse
    {
        return $this->read(fn () => $this->aws->instances());
    }

    public function databaseOn(Request $request, string $name): JsonResponse
    {
        return $this->changeData($request, $name, CipiAwsService::DATABASE_RULES, 'database', 'aws-database-on',
            fn (array $in) => $this->aws->databaseOnCommand($name, $in));
    }

    public function databaseOff(Request $request, string $name): JsonResponse
    {
        return $this->changeData($request, $name, CipiAwsService::DATABASE_OFF_RULES, 'database', 'aws-database-off',
            fn () => $this->aws->databaseOffCommand($name));
    }

    public function cacheOn(Request $request, string $name): JsonResponse
    {
        return $this->changeData($request, $name, CipiAwsService::CACHE_RULES, 'cache', 'aws-cache-on',
            fn (array $in) => $this->aws->cacheOnCommand($name, $in));
    }

    public function cacheOff(Request $request, string $name): JsonResponse
    {
        return $this->changeData($request, $name, [], 'cache', 'aws-cache-off', fn () => $this->aws->cacheOffCommand($name));
    }

    public function queuesOn(Request $request, string $name): JsonResponse
    {
        return $this->changeData($request, $name, CipiAwsService::QUEUES_RULES, 'queues', 'aws-queues-on',
            fn (array $in) => $this->aws->queuesOnCommand($name, $in));
    }

    public function queuesOff(Request $request, string $name): JsonResponse
    {
        return $this->changeData($request, $name, [], 'queues', 'aws-queues-off', fn () => $this->aws->queuesOffCommand($name));
    }

    private function read(callable $fn): JsonResponse
    {
        try {
            return response()->json(['data' => $fn()], 200);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], CipiAwsService::isNotSetUp($e->getMessage()) ? 409 : 503);
        }
    }

    private function changeData(Request $request, string $name, array $rules, string $kind, string $type, callable $command): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }
        $validated = $rules === [] ? [] : $request->validate($rules);
        if ($err = $this->aws->dataInputError($validated + ['_kind' => $kind])) {
            return response()->json(['error' => $err], 422);
        }
        unset($validated['yes']);
        $job = $this->jobs->dispatch($type, $command($validated), ['app' => $name] + $validated);

        return response()->json(['job_id' => $job->id, 'status' => 'pending'], 202);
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
