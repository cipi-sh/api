<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Services\CipiJobService;
use CipiApi\Services\CipiPhpIniService;
use CipiApi\Services\CipiValidationService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Take PHP settings (php.ini) back, for the server or for one app (cipi ini unset, Cipi CLI ≥ 5.35.0): an app then follows the server\'s value, the server PHP\'s own default. Restarts PHP-FPM. Dispatches an async job; poll JobShow.')]
class PhpIniUnsetTool extends Tool
{
    public function __construct(
        protected CipiPhpIniService $ini,
        protected CipiJobService $jobs,
        protected CipiValidationService $validator,
    ) {}

    public function handle(Request $request): Response
    {
        $app = $request->get('app');
        $app = is_string($app) && trim($app) !== '' ? trim($app) : null;
        if ($app !== null && ! $this->validator->appExists($app)) {
            return Response::text("Error: App '{$app}' not found");
        }

        $given = $request->get('keys');
        if (! is_array($given) || $given === [] || array_filter($given, fn ($k) => ! is_string($k)) !== []) {
            return Response::text('Error: keys: one or more names (memory_limit, upload_max_filesize)');
        }
        $keys = CipiPhpIniService::names(['keys' => $given]);
        if ($err = CipiPhpIniService::namesError($keys) ?? $this->ini->scopeError($app)) {
            return Response::text("Error: {$err}");
        }

        $job = $this->jobs->dispatch(
            $app === null ? 'php-ini-unset' : 'app-ini-unset',
            $this->ini->unsetCommand($app, $keys),
            array_filter(['app' => $app]) + ['keys' => $keys],
        );

        return Response::text("Job dispatched: {$job->id} (status: pending). Poll JobShow with id {$job->id} for result.");
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'app' => $schema->string()->description('App name; left out, the server\'s settings'),
            'keys' => $schema->array()->items($schema->string())->description('The names to take back: memory_limit, upload_max_filesize…')->required(),
        ];
    }
}
