<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Services\CipiJobService;
use CipiApi\Services\CipiServerlessService;
use CipiApi\Services\CipiValidationService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Auth;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Lambda for a Laravel app (cipi serverless, Cipi CLI ≥ 5.31.0, AWS set up). status: without name, the server — subnet, NAT, proxy, the apps on Lambda; with name, that app — mode (offload: some routes on Lambda; primary: the whole app behind CloudFront), the version live and the release it came from, whether EC2 and Lambda run the same release, the routes, the certificate and CloudFront in primary mode. doctor: what the app still needs (Bref packages, sessions and cache not on files, the size of vendor/, a .env changed since the last sync). logs: the function\'s CloudWatch logs (since: 30m, 2h, 1d; function: web or artisan). These need serverless-view. deploy: the release live on EC2 to Lambda — checked before it goes live, the alias moved; force: publish again even if that release has a version. env_sync: the .env to SSM, then a new version that reads it. These two are async jobs (poll JobShow) and need serverless-manage. Turning Lambda on or off and cutting over are done from the panel or the server, not from here; artisan on Lambda is the server\'s shell. Never a secret.')]
class ServerlessTool extends Tool
{
    public function __construct(
        protected CipiServerlessService $sls,
        protected CipiJobService $jobs,
        protected CipiValidationService $validator,
    ) {}

    public function handle(Request $request): Response
    {
        $action = (string) ($request->get('action') ?? 'status');
        if (! in_array($action, ['status', 'doctor', 'logs', 'deploy', 'env_sync'], true)) {
            return Response::text('Error: action must be status, doctor, logs, deploy or env_sync');
        }
        $ability = in_array($action, ['deploy', 'env_sync'], true) ? 'serverless-manage' : 'serverless-view';
        $user = Auth::user();
        if ($user && method_exists($user, 'tokenCan') && ! $user->tokenCan($ability)) {
            return Response::text("Error: this token has no {$ability} ability");
        }
        $name = $request->get('name');
        if ($action === 'status' && ($name === null || $name === '')) {
            try {
                return Response::text(json_encode($this->sls->server(), JSON_PRETTY_PRINT));
            } catch (\RuntimeException $e) {
                return Response::text('Error: ' . $e->getMessage());
            }
        }
        if (! is_string($name) || $name === '' || ! $this->validator->appExists($name)) {
            return Response::text('Error: App \'' . (is_string($name) ? $name : '') . '\' not found');
        }
        try {
            switch ($action) {
                case 'status':
                    return Response::text(json_encode($this->sls->app($name), JSON_PRETTY_PRINT));
                case 'doctor':
                    return Response::text(json_encode($this->sls->doctor($name, $request->get('mode') === 'primary' ? 'primary' : null), JSON_PRETTY_PRINT));
                case 'logs':
                    $since = (string) ($request->get('since') ?? '1h');
                    $fn = (string) ($request->get('function') ?? 'web');
                    if (preg_match('/^[0-9]{1,4}[smhdw]$/', $since) !== 1 || ! in_array($fn, ['web', 'artisan'], true)) {
                        return Response::text('Error: since is like 30m, 2h, 1d; function is web or artisan');
                    }

                    return Response::text(implode("\n", $this->sls->logs($name, ['since' => $since, 'function' => $fn])['lines']));
            }
        } catch (\RuntimeException $e) {
            return Response::text('Error: ' . $e->getMessage());
        }
        if ($err = $this->sls->inputError([])) {
            return Response::text("Error: {$err}");
        }
        $job = $action === 'deploy'
            ? $this->jobs->dispatch('serverless-deploy', $this->sls->deployCommand($name, ['force' => (bool) ($request->get('force') ?? false)]), ['app' => $name, 'force' => (bool) ($request->get('force') ?? false)])
            : $this->jobs->dispatch('serverless-env-sync', $this->sls->envSyncCommand($name), ['app' => $name]);

        return Response::text("Job dispatched: {$job->id} (status: pending). Poll JobShow with id {$job->id} for result.");
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'action' => $schema->string()->enum(['status', 'doctor', 'logs', 'deploy', 'env_sync'])->description('status (default), doctor, logs: read; deploy, env_sync: jobs'),
            'name' => $schema->string()->description('App name; with status, left out: the server'),
            'mode' => $schema->string()->enum(['offload', 'primary'])->description('With doctor: check for primary mode'),
            'since' => $schema->string()->description('With logs: 30m, 2h, 1d (default 1h)'),
            'function' => $schema->string()->enum(['web', 'artisan'])->description('With logs: which function (default web)'),
            'force' => $schema->boolean()->description('With deploy: publish again even if the release has a version'),
        ];
    }
}
