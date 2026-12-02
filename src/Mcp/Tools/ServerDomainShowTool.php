<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Services\CipiServerDomainService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('The server\'s own domain (cipi server domain status --json): a wildcard record that points at the server — *.example.com — under which Cipi answers the Git webhook of every app (webhooks.<domain>/<app>, so cipi/agent is optional), suggests a name for the API (api.<domain>) and makes the previews of a branch. Says whether one is set, the webhook host and its certificate, the apps that have their endpoint there and the previews. Read-only: it is set and removed with the REST API (PUT|DELETE /api/server/domain, jobs under the ability nginx-manage) or on the host. Requires Cipi CLI ≥ 5.24.0.')]
#[IsReadOnly]
class ServerDomainShowTool extends Tool
{
    public function __construct(
        protected CipiServerDomainService $domain,
    ) {}

    public function handle(Request $request): Response
    {
        try {
            return Response::text(json_encode($this->domain->status(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } catch (\RuntimeException $e) {
            return Response::text('Error: ' . $e->getMessage());
        }
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
