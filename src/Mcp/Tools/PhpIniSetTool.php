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

#[Description('Set PHP settings (php.ini) for the server, or for one app (cipi ini set, Cipi CLI ≥ 5.35.0). Only the settings PhpIniShow lists can be written (memory_limit, upload_max_filesize, post_max_size, max_execution_time, max_input_vars, display_errors, date.timezone, OPcache…): open_basedir, disable_functions, auto_prepend_file and the like are refused. Every pair is checked before any is written; post_max_size and memory_limit are raised with an upload size that would be capped by them. Restarts PHP-FPM (of every PHP version for the server, of the app\'s for an app). Dispatches an async job; poll JobShow.')]
class PhpIniSetTool extends Tool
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

        $pairs = $request->get('settings');
        if (! is_array($pairs) || $pairs === []) {
            return Response::text('Error: settings: one or more name=value pairs (upload_max_filesize=64M)');
        }
        $settings = [];
        foreach ($pairs as $pair) {
            if (! is_string($pair) || ! str_contains($pair, '=')) {
                return Response::text('Error: settings: each one is name=value (upload_max_filesize=64M)');
            }
            [$key, $value] = explode('=', $pair, 2);
            $settings[trim($key)] = trim($value);
        }
        if ($err = CipiPhpIniService::settingsError($settings) ?? $this->ini->scopeError($app)) {
            return Response::text("Error: {$err}");
        }

        $job = $this->jobs->dispatch(
            $app === null ? 'php-ini-set' : 'app-ini-set',
            $this->ini->setCommand($app, $settings),
            array_filter(['app' => $app]) + ['settings' => $settings],
        );

        return Response::text("Job dispatched: {$job->id} (status: pending). Poll JobShow with id {$job->id} for result.");
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'app' => $schema->string()->description('App name; left out, the server\'s settings (every PHP installed, FPM and CLI)'),
            'settings' => $schema->array()->items($schema->string())->description('name=value pairs: upload_max_filesize=64M, max_input_vars=5000, display_errors=Off, date.timezone=Europe/Rome')->required(),
        ];
    }
}
