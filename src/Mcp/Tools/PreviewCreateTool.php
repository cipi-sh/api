<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Mcp\Support\McpArgValidator;
use CipiApi\Services\CipiJobService;
use CipiApi\Services\CipiPreviewService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Create the preview of a branch (cipi preview create <app> <branch>): an app like the one named — type, PHP, repository, build, the .env without the app\'s own keys — on <app>-<branch>-<random>.<server domain>, with a database and a certificate of its own, deployed at once and deployed again at every push to the branch. Its environment is `preview` (cipi-preview.yml is read before cipi.yml). Removed when the branch is deleted from the repository unless keep. Needs a server domain (ServerDomainShow); for Laravel, WordPress, Symfony, Node and Laravel Rust apps. Returns job_id for polling: the name and the URL of the preview are in the job result. Requires Cipi CLI ≥ 5.24.0.')]
class PreviewCreateTool extends Tool
{
    public function __construct(
        protected CipiPreviewService $previews,
        protected CipiJobService $jobs,
    ) {}

    public function handle(Request $request): Response
    {
        [$name, $error] = McpArgValidator::requiredString($request, 'name');
        if ($error !== null) {
            return $error;
        }
        [$branch, $error] = McpArgValidator::requiredString($request, 'branch');
        if ($error !== null) {
            return $error;
        }
        $db = is_string($request->get('db')) && $request->get('db') !== '' ? $request->get('db') : null;

        try {
            $command = $this->previews->createCommand($name, $branch, [
                'db' => $db,
                'deploy' => is_bool($request->get('deploy')) ? $request->get('deploy') : null,
                'ssl' => is_bool($request->get('ssl')) ? $request->get('ssl') : null,
                'keep' => is_bool($request->get('keep')) ? $request->get('keep') : null,
            ]);
        } catch (\OutOfBoundsException|\InvalidArgumentException|\RuntimeException $e) {
            return Response::text('Error: ' . $e->getMessage());
        }

        $job = $this->jobs->dispatch('preview-create', $command, ['app' => $name, 'branch' => $branch]);

        return Response::text("Job dispatched: {$job->id} (status: pending). Poll JobShow with id {$job->id} for result.");
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('The app the preview is of')->required(),
            'branch' => $schema->string()->description('The branch to preview (not the one the app itself deploys)')->required(),
            'db' => $schema->string()->description('The preview\'s database: empty (default, new and empty), copy (a copy of the app\'s) or none (not for a Laravel app)'),
            'deploy' => $schema->boolean()->description('false: do not deploy at once'),
            'ssl' => $schema->boolean()->description('false: no certificate now'),
            'keep' => $schema->boolean()->description('true: not removed when the branch is deleted'),
        ];
    }
}
