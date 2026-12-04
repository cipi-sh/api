<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Services\CipiGoCliService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('The Go that Laravel Go apps are compiled with: the server\'s stable Go, and each Laravel Go app with its queue worker, scheduler, Inertia SSR (and the port of its SSR server), Reverb, main package and the Go its binary was built with — the server\'s, or the one its go.mod asks for (cipi go status --json). Requires Cipi CLI ≥ 5.25.0.')]
#[IsReadOnly]
class GoStatusTool extends Tool
{
    public function __construct(
        protected CipiGoCliService $go,
    ) {}

    public function handle(Request $request): Response
    {
        try {
            return Response::text(json_encode($this->go->status(), JSON_PRETTY_PRINT));
        } catch (\RuntimeException $e) {
            return Response::text('Error: ' . $e->getMessage());
        }
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
