<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Mcp\Support\McpArgValidator;
use CipiApi\Services\CipiWebhookService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('The Git webhook of an app, of any type (cipi app webhook show --json): its URL, who answers a push — `agent` (cipi/agent, on the app\'s domain), `server` (Cipi, on webhooks.<server domain>/<app>) or `app` (Cipi, on the app\'s domain) — whether a push deploys by itself (`auto`), whether Cipi registered it on the Git provider and whether the provider has the right URL (`in_sync`), and why an app has none (a public repository that is not yours, no repository). The secret is never in this answer: it is read with GET /api/apps/{name}/webhook (ability apps-edit) or on the host. Requires Cipi CLI ≥ 5.24.0.')]
#[IsReadOnly]
class AppWebhookShowTool extends Tool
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

        try {
            $hook = $this->webhooks->show($name);
        } catch (\OutOfBoundsException|\RuntimeException $e) {
            return Response::text('Error: ' . $e->getMessage());
        }
        // What signs a push stays out of a model's context.
        $hook['has_token'] = $hook['token'] !== null;
        unset($hook['token']);

        return Response::text(json_encode($hook, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('App name')->required(),
        ];
    }
}
