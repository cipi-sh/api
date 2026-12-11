<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Mcp\Support\McpArgValidator;
use CipiApi\Services\CipiAwsService;
use CipiApi\Services\CipiJobService;
use CipiApi\Services\CipiValidationService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Auth;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('An app\'s database on RDS, its cache on ElastiCache for Valkey, its jobs on SQS (cipi aws database|cache|queues, Cipi CLI ≥ 5.32.0). The server\'s shared instance (a database and a user of the app\'s own; a Valkey user that reaches only its keys) or one of its own with dedicated; created on first use, 5 to 15 minutes; they cost by the hour. database on: the app\'s database copied to RDS (the server\'s engine and version; Laravel in maintenance during the copy; copy false switches without copying; replace copies over what RDS already holds; force for WordPress and Symfony, which have no maintenance mode), and .env switched; off: back to the database on the server — what was written on RDS stays there (yes must be true). cache on: cache (and sessions with sessions true) on ElastiCache; off: back to Valkey on the server. queues on: names (the first is the default queue) as <queue>-cipi-<app> with a dead-letter queue, QUEUE_CONNECTION=sqs and Laravel\'s workers of those queues on SQS; off: back to the app\'s own connection, the queues stay. Laravel and Symfony (RDS: WordPress too). Deleting is the server\'s shell only. Dispatches an async job; poll JobShow. Needs aws-manage.')]
class AwsDataTool extends Tool
{
    public function __construct(
        protected CipiAwsService $aws,
        protected CipiJobService $jobs,
        protected CipiValidationService $validator,
    ) {}

    public function handle(Request $request): Response
    {
        $user = Auth::user();
        if ($user && method_exists($user, 'tokenCan') && ! $user->tokenCan('aws-manage')) {
            return Response::text('Error: this token has no aws-manage ability');
        }
        [$name, $error] = McpArgValidator::requiredString($request, 'name');
        if ($error !== null) {
            return $error;
        }
        if (! $this->validator->appExists($name)) {
            return Response::text("Error: App '{$name}' not found");
        }
        $service = (string) $request->get('service');
        $action = (string) $request->get('action');
        if (! in_array($service, ['database', 'cache', 'queues'], true) || ! in_array($action, ['on', 'off'], true)) {
            return Response::text('Error: service is database, cache or queues; action is on or off');
        }
        $input = match ("{$service}:{$action}") {
            'database:on' => array_filter([
                'dedicated' => $request->get('dedicated'), 'class' => $request->get('class'), 'storage' => $request->get('storage'),
                'copy' => $request->get('copy'), 'replace' => $request->get('replace'), 'force' => $request->get('force'),
            ], fn ($v) => $v !== null),
            'cache:on' => array_filter(['dedicated' => $request->get('dedicated'), 'class' => $request->get('class'), 'sessions' => $request->get('sessions')], fn ($v) => $v !== null),
            'queues:on' => ['names' => array_values(array_map('strval', (array) ($request->get('names') ?? [])))],
            default => [],
        };
        if ($service === 'database' && $action === 'off' && $request->get('yes') !== true) {
            return Response::text('Error: going back leaves what the app wrote on RDS since it moved there: set yes to true');
        }
        if ($service === 'queues' && $action === 'on' && ($input['names'] === [] || count($input['names']) > 10)) {
            return Response::text('Error: names: one to ten queues');
        }
        if (isset($input['storage']) && (! is_int($input['storage']) || $input['storage'] < 20 || $input['storage'] > 6000)) {
            return Response::text('Error: storage is in GB, 20 to 6000');
        }
        if ($err = $this->aws->dataInputError($input + ['_kind' => $service])) {
            return Response::text("Error: {$err}");
        }
        $command = match ("{$service}:{$action}") {
            'database:on' => $this->aws->databaseOnCommand($name, $input),
            'database:off' => $this->aws->databaseOffCommand($name),
            'cache:on' => $this->aws->cacheOnCommand($name, $input),
            'cache:off' => $this->aws->cacheOffCommand($name),
            'queues:on' => $this->aws->queuesOnCommand($name, $input),
            'queues:off' => $this->aws->queuesOffCommand($name),
        };
        $job = $this->jobs->dispatch("aws-{$service}-{$action}", $command, ['app' => $name] + $input);

        return Response::text("Job dispatched: {$job->id} (status: pending). Poll JobShow with id {$job->id} for result.");
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('App name')->required(),
            'service' => $schema->string()->enum(['database', 'cache', 'queues'])->description('database (RDS), cache (ElastiCache Valkey) or queues (SQS)')->required(),
            'action' => $schema->string()->enum(['on', 'off'])->description('on or off')->required(),
            'dedicated' => $schema->boolean()->description('database and cache on: an instance of the app\'s own instead of the server\'s shared one'),
            'class' => $schema->string()->description('database on: like db.t4g.micro; cache on: like cache.t4g.micro (a new instance only)'),
            'storage' => $schema->integer()->description('database on: GB for a new instance, 20 to 6000 (grows up to five times by itself)'),
            'copy' => $schema->boolean()->description('database on: false switches without copying'),
            'replace' => $schema->boolean()->description('database on: copy over what RDS already holds of the app'),
            'force' => $schema->boolean()->description('database on: copy a WordPress or Symfony app, which has no maintenance mode'),
            'yes' => $schema->boolean()->description('database off: true — what was written on RDS stays there'),
            'sessions' => $schema->boolean()->description('cache on: sessions too (everyone signs in again once); left out: as they are'),
            'names' => $schema->array()->items($schema->string())->description('queues on: one to ten queues, the first is the default (SQS_QUEUE)'),
        ];
    }
}
