<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Mcp\Support\McpArgValidator;
use CipiApi\Services\CipiDeployVerbosity;
use CipiApi\Services\CipiJobService;
use CipiApi\Services\CipiValidationService;
use CipiApi\Services\CipiVersionService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Rollback the last deploy of an app. Validates app exists synchronously, dispatches async job. Returns job_id for polling. Optional verbose (1 to 3: Deployer\'s -v, -vv, -vvv; Cipi CLI ≥ 5.34.0).')]
class AppDeployRollbackTool extends Tool
{
    public function __construct(
        protected CipiJobService $jobs,
        protected CipiValidationService $validator,
        protected CipiVersionService $version,
    ) {}

    public function handle(Request $request): Response
    {
        [$name, $error] = McpArgValidator::requiredString($request, 'name');
        if ($error !== null) {
            return $error;
        }

        if (! $this->validator->appExists($name)) {
            return Response::text("Error: App '{$name}' not found");
        }

        $verbose = CipiDeployVerbosity::level($request->get('verbose'));
        if ($verbose === null) {
            return Response::text('Error: ' . CipiDeployVerbosity::ERROR);
        }
        if ($verbose > 0) {
            try {
                $this->version->require(CipiDeployVerbosity::MIN_CIPI, CipiDeployVerbosity::FEATURE);
            } catch (\RuntimeException $e) {
                return Response::text('Error: ' . $e->getMessage());
            }
        }

        $command = 'deploy ' . escapeshellarg($name) . ' --rollback' . CipiDeployVerbosity::flag($verbose);
        $job = $this->jobs->dispatch('app-deploy-rollback', $command, ['app' => $name] + ($verbose > 0 ? ['verbose' => $verbose] : []));

        return Response::text("Job dispatched: {$job->id} (status: pending). Poll JobShow with id {$job->id} for result.");
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('App name')->required(),
            'verbose' => $schema->integer()->description('Deployer\'s verbosity, 0 to 3 (-v, -vv, -vvv): what it says more is in the job\'s output and in the deploy log — 3 shows each command, to see where a deploy waits. Default 0. Requires Cipi CLI ≥ 5.34.0.'),
        ];
    }
}
