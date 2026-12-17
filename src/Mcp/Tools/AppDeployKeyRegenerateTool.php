<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Mcp\Support\McpArgValidator;
use CipiApi\Services\CipiDeployKeyService;
use CipiApi\Services\DeployKeyRefusedException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Make a new deploy key for an app, in place of the one it has (cipi app deploy-key <app> --regenerate). With the Git provider\'s token on the server the new key is put on the repository first and the old one removed from it; when the provider refuses (a token that may not manage that repository\'s deploy keys) nothing changes and the answer says so. manual: true does not ask the provider — the key is made and a person has to add it to the repository (the answer says where): deploys of the app fail until then. Refused while a deploy of the app is running. Ask the person before calling. Requires Cipi CLI ≥ 5.34.0.')]
class AppDeployKeyRegenerateTool extends Tool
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
        $manual = $request->get('manual');
        if ($manual !== null && ! is_bool($manual)) {
            return Response::text('Error: manual is true or false');
        }

        try {
            $key = $this->keys->regenerate($name, (bool) $manual);
        } catch (DeployKeyRefusedException $e) {
            return Response::text('Error: ' . $e->getMessage() . ' Nothing changed.'
                . ($e->forgeRefused ? ' To make the key without the Git provider and add it to the repository by hand, call again with manual: true.' : ''));
        } catch (\OutOfBoundsException|\RuntimeException $e) {
            return Response::text('Error: ' . $e->getMessage());
        }

        return Response::text(CipiDeployKeyService::message($key) . "\n" . json_encode($key, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('App name')->required(),
            'manual' => $schema->boolean()->description('true: the Git provider is not asked; the new key is yours to add to the repository. Default false.'),
        ];
    }
}
