<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Mcp\Support\McpArgValidator;
use CipiApi\Services\CipiObjectCacheService;
use CipiApi\Services\CipiValidationService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Laravel\Mcp\Server\Tool;

#[Description('The WordPress object cache of a custom app (cipi cache <app> object, Cipi CLI ≥ 5.20.0): on or off, the Valkey of its own (port, memory limit, keys, used memory, hit_ratio — the share of reads found), whether wp-config.php has Cipi\'s WP_REDIS_* lines (config.state; config.conflict names a WP_REDIS_ constant WordPress defines itself), and whether the Redis Object Cache drop-in is installed (dropin, ready). It complements the page cache: it speeds up what the page cache never answers — wp-admin, signed-in visitors, carts. Read-only here; it is turned on or off from the panel, the API or the CLI. No password is ever in the answer.')]
#[IsReadOnly]
class ObjectCacheShowTool extends Tool
{
    public function __construct(
        protected CipiObjectCacheService $cache,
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
            return Response::text(json_encode($this->cache->show($name), JSON_PRETTY_PRINT));
        } catch (\RuntimeException $e) {
            return Response::text('Error: ' . $e->getMessage());
        }
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('App name (a custom app running WordPress)')->required(),
        ];
    }
}
