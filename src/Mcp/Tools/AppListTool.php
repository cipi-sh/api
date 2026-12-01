<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Services\CipiValidationService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Laravel\Mcp\Server\Tool;

#[Description('List all Cipi apps. Returns app names, domains, PHP versions, branches, env labels (production unless set, Cipi 5.8.0+), aliases, and type (laravel, custom, node).')]
#[IsReadOnly]
class AppListTool extends Tool
{
    public function __construct(
        protected CipiValidationService $validator,
    ) {}

    public function handle(Request $request): Response
    {
        $apps = $this->validator->getApps();
        $data = [];
        foreach ($apps as $name => $app) {
            $data[] = [
                'app' => $name,
                'domain' => $app['domain'] ?? '',
                'php' => $app['php'] ?? '',
                'branch' => $app['branch'] ?? '',
                'env' => $this->validator->getAppEnv($name),
                'aliases' => $app['aliases'] ?? [],
                'type' => $this->validator->getAppType($name),
                'custom' => $this->validator->isCustomApp($name),
                'engine' => $this->validator->getAppEngine($name),
                'octane' => $this->validator->getAppOctane($name),
                'octane_port' => $this->validator->getAppOctanePort($name),
                'node' => $this->validator->isNodeApp($name),
                'framework' => $this->validator->getAppFramework($name),
                'node_mode' => $this->validator->getNodeMode($name),
                'node_version' => $this->validator->getNodeVersion($name),
                'www_redirect' => $this->validator->getWwwRedirect($name),
                'force_https' => $this->validator->isForceHttps($name),
                'suspended' => $this->validator->isSuspended($name),
            ];
        }
        return Response::text(json_encode($data, JSON_PRETTY_PRINT));
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
