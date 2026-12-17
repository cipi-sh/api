<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Mcp\Support\McpArgValidator;
use CipiApi\Services\CipiDeployKeyService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Laravel\Mcp\Server\Tool;

#[Description('Show the deploy key of an app (cipi app deploy-key <app> --json): the public SSH key the app reads its repository with, its type and fingerprint, the repository and branch, whether the repository needs it (not a public one), the Git provider, whether the server has its token (token) and whether Cipi put the key on the repository (registered, key_id), and where to add it by hand (where). Never the private key. Read-only. Requires Cipi CLI ≥ 5.34.0.')]
#[IsReadOnly]
class AppDeployKeyShowTool extends Tool
{
    public function __construct(
        protected CipiDeployKeyService $keys,
    ) {}

    public function handle(Request $request): Response
    {
        [$name, $error] = McpArgValidator::requiredString($request, 'name');
        if ($error !== null) {
            return $error;
        }

        try {
            return Response::text(json_encode($this->keys->show($name), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } catch (\OutOfBoundsException|\RuntimeException $e) {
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
