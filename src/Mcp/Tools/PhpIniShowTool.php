<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Services\CipiPhpIniService;
use CipiApi\Services\CipiValidationService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Laravel\Mcp\Server\Tool;

#[Description('Show the PHP settings (php.ini) of the server, or of one app (cipi ini list, Cipi CLI ≥ 5.35.0): memory and upload limits, timeouts, error display, sessions, OPcache. Each setting has its value, where it comes from (app, limit, server, cipi, default, unset), whether it is set at this scope and, for an app, the server\'s value it would follow. fpm is false for an app PHP-FPM does not serve (Octane, Node).')]
#[IsReadOnly]
class PhpIniShowTool extends Tool
{
    public function __construct(
        protected CipiPhpIniService $ini,
        protected CipiValidationService $validator,
    ) {}

    public function handle(Request $request): Response
    {
        $app = $request->get('app');
        $app = is_string($app) && trim($app) !== '' ? trim($app) : null;
        if ($app !== null && ! $this->validator->appExists($app)) {
            return Response::text("Error: App '{$app}' not found");
        }

        try {
            return Response::text(json_encode($this->ini->show($app), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } catch (\RuntimeException $e) {
            return Response::text('Error: ' . $e->getMessage());
        }
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'app' => $schema->string()->description('App name; left out, the server\'s settings (every PHP installed, FPM and CLI)'),
        ];
    }
}
