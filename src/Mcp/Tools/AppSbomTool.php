<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Mcp\Support\McpArgValidator;
use CipiApi\Services\CipiAppSbomService;
use CipiApi\Services\CipiValidationService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Laravel\Mcp\Server\Tool;

#[Description('The SBOM of an app (cipi app sbom, Cipi 5.29.0+): what its live release — or one kept in releases/ — is made of, read from the files the package managers left in it: Composer (installed.json or composer.lock), Cargo.lock, the Go binary (go version -m) or go.mod, package-lock.json, WordPress core, plugins and themes. format: summary (the default here: app, release, commit, counts, one line per component with its purl and licenses), cyclonedx (CycloneDX 1.6) or spdx (SPDX 2.3). dev: development dependencies too. Read-only; nothing is fetched.')]
#[IsReadOnly]
class AppSbomTool extends Tool
{
    public function __construct(
        protected CipiAppSbomService $sbom,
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
        $format = strtolower((string) ($request->get('format') ?? 'summary'));
        $release = $request->get('release');
        $release = is_string($release) && $release !== '' ? $release : null;
        if ($err = CipiAppSbomService::inputError($format, $release)) {
            return Response::text('Error: ' . $err);
        }
        try {
            $doc = $this->sbom->document($name, $format, (bool) ($request->get('dev') ?? false), $release);

            return Response::text(json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } catch (\RuntimeException $e) {
            return Response::text('Error: ' . $e->getMessage());
        }
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('App name')->required(),
            'format' => $schema->string()->enum(CipiAppSbomService::FORMATS)->description('summary (default), cyclonedx or spdx'),
            'dev' => $schema->boolean()->description('Development dependencies too (default false)'),
            'release' => $schema->string()->description('A release kept in releases/ (default: the live one)'),
        ];
    }
}
