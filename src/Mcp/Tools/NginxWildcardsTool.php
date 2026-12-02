<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Services\CipiNginxCliService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Laravel\Mcp\Server\Tool;

#[Description('Names under another app\'s wildcard domain that Cipi holds until they have HTTPS (or HTTP/3) of their own: without the guard nginx would answer them with the wildcard\'s app (cipi nginx wildcards --json). An empty list is the normal state. Requires Cipi CLI ≥ 5.23.0.')]
#[IsReadOnly]
class NginxWildcardsTool extends Tool
{
    public function __construct(
        protected CipiNginxCliService $nginx,
    ) {}

    public function handle(Request $request): Response
    {
        try {
            return Response::text(json_encode($this->nginx->wildcards(), JSON_PRETTY_PRINT));
        } catch (\RuntimeException $e) {
            return Response::text('Error: ' . $e->getMessage());
        }
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
