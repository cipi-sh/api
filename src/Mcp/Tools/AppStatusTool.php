<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Mcp\Support\McpArgValidator;
use CipiApi\Services\CipiAppStatusService;
use CipiApi\Services\CipiValidationService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Laravel\Mcp\Server\Tool;

#[Description('How an app is doing inside, beyond its HTTP check (cipi app status --json, Cipi 5.26.0+): the scheduler (state ok | late | failing | waiting | off, last run, exit code, age), the processes supervisor runs for it (queue workers, Horizon, Reverb, Octane, the app\'s own server) with their state, the size and tables of each database, its Valkey (memory used, max, keys) and checks on the .env and the setup — each crit, warn or info (APP_DEBUG on in production, no APP_KEY, a queue with no worker, Horizon not running, an SQLite file inside the release that the next deploy would lose …), with a summary count. Read-only; measured on request.')]
#[IsReadOnly]
class AppStatusTool extends Tool
{
    public function __construct(
        protected CipiAppStatusService $status,
        protected CipiValidationService $validator,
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
        try {
            return Response::text(json_encode($this->status->status($name), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } catch (\RuntimeException $e) {
            return Response::text('Error: ' . $e->getMessage());
        }
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('App name')->required(),
        ];
    }
}
