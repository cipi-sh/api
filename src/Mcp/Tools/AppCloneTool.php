<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Mcp\Support\McpArgValidator;
use CipiApi\Services\CipiAppCloneService;
use CipiApi\Services\CipiJobService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Clone an app into an app of its own on another domain (cipi app clone): a staging copy, a demo. A Laravel app gets the .env without its secrets, Octane, Reverb, search and the shared directories, and a copy of its database. A custom app (Cipi 5.26.0+) gets a copy of htdocs and, for each linked database, one of its own whose user signs in with the source\'s password; the copied files that name the database are pointed at the clone\'s (the job result lists the databases and what still names the source\'s). with_db false: empty databases. Node, Laravel Rust, Laravel Go, WordPress and Symfony apps are copied as the preview of a branch (PreviewCreate). Returns job_id for polling.')]
class AppCloneTool extends Tool
{
    public function __construct(
        protected CipiAppCloneService $clones,
        protected CipiJobService $jobs,
    ) {}

    public function handle(Request $request): Response
    {
        [$app, $error] = McpArgValidator::requiredString($request, 'app');
        if ($error !== null) {
            return $error;
        }
        [$domain, $error] = McpArgValidator::requiredString($request, 'domain');
        if ($error !== null) {
            return $error;
        }
        try {
            $plan = $this->clones->command($app, [
                'domain' => $domain,
                'name' => is_string($request->get('name')) ? $request->get('name') : null,
                'branch' => is_string($request->get('branch')) ? $request->get('branch') : null,
                'env' => is_string($request->get('env')) ? $request->get('env') : null,
                'with_db' => is_bool($request->get('with_db')) ? $request->get('with_db') : null,
            ]);
        } catch (\OutOfBoundsException|\OverflowException|\InvalidArgumentException|\RuntimeException $e) {
            return Response::text('Error: ' . $e->getMessage());
        }

        $job = $this->jobs->dispatch('app-clone', $plan['command'], $plan['params']);

        return Response::text("Job dispatched: {$job->id} (status: pending). Poll JobShow with id {$job->id} for result.");
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'app' => $schema->string()->description('The app to clone')->required(),
            'domain' => $schema->string()->description('The clone\'s domain')->required(),
            'name' => $schema->string()->description('The clone\'s name (its user); from the domain when omitted'),
            'branch' => $schema->string()->description('Laravel apps: the branch the clone deploys (the source\'s when omitted)'),
            'env' => $schema->string()->description('The clone\'s environment label, e.g. staging (the source\'s when omitted)'),
            'with_db' => $schema->boolean()->description('false: the databases are created empty (default: with a copy of the data)'),
        ];
    }
}
