<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Mcp\Support\McpArgValidator;
use CipiApi\Services\CipiWebhookService;
use CipiApi\Services\ServerDomainRefusedException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Automatic deploys of an app on or off (cipi app webhook auto <app> on|off): on (the default), a push to its branch deploys by itself; off, a push is ignored and the app deploys only when asked (AppDeploy, the panel, the host). For every type of app. Requires Cipi CLI ≥ 5.24.0.')]
class AppWebhookAutoTool extends Tool
{
    public function __construct(
        protected CipiWebhookService $webhooks,
    ) {}

    public function handle(Request $request): Response
    {
        [$name, $error] = McpArgValidator::requiredString($request, 'name');
        if ($error !== null) {
            return $error;
        }
        $auto = $request->get('auto');
        if (! is_bool($auto)) {
            return Response::text('Error: auto is required (true or false)');
        }

        try {
            $hook = $this->webhooks->setAuto($name, $auto);
        } catch (\OutOfBoundsException|ServerDomainRefusedException|\RuntimeException $e) {
            return Response::text('Error: ' . $e->getMessage());
        }

        return Response::text("Automatic deploys for '{$name}': " . ($hook['auto'] ? 'on — a push deploys by itself' : 'off — a push is ignored'));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('App name')->required(),
            'auto' => $schema->boolean()->description('true: a push deploys by itself; false: a push is ignored')->required(),
        ];
    }
}
