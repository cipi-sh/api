<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Mcp\Support\McpArgValidator;
use CipiApi\Services\CipiCustomCertService;
use CipiApi\Services\CipiValidationService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('The certificate of its own an app has (cipi ssl custom <app> --json): whether one is installed, whether the app is served with it instead of Let\'s Encrypt\'s, its names, issuer, expiry and days left. Nothing renews such a certificate. Read-only: a certificate and its private key are installed from the panel or the REST API (PUT /api/apps/{name}/ssl/custom), never through a conversation. Requires Cipi CLI ≥ 5.25.0.')]
#[IsReadOnly]
class SslCustomShowTool extends Tool
{
    public function __construct(
        protected CipiCustomCertService $custom,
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
            return Response::text(json_encode($this->custom->show($name), JSON_PRETTY_PRINT));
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
