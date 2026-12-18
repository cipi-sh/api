<?php

namespace CipiApi\Http\Controllers;

use CipiApi\Services\CipiJobService;
use CipiApi\Services\CipiPhpIniService;
use CipiApi\Services\CipiValidationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * The PHP settings of the server and of each app (`cipi ini`, Cipi CLI ≥ 5.35.0).
 *
 *   GET    /php/ini              the server's settings          php-view
 *   GET    /php/ini/keys         what can be set, what cannot   php-view
 *   PUT    /php/ini              set some, server-wide (job)    php-manage
 *   DELETE /php/ini              take some back (job)           php-manage
 *   GET    /apps/{name}/ini      an app's settings              apps-view
 *   PUT    /apps/{name}/ini      set some for the app (job)     apps-edit
 *   DELETE /apps/{name}/ini      take some back (job)           apps-edit
 *
 * Reading is sync. Writing restarts PHP-FPM, so it is an async job. There is
 * no route for `cipi ini reset`: that is the server's shell.
 */
class PhpIniController extends Controller
{
    public function __construct(
        protected CipiPhpIniService $ini,
        protected CipiJobService $jobs,
        protected CipiValidationService $validator,
    ) {}

    public function server(): JsonResponse
    {
        return $this->read(fn () => $this->ini->show());
    }

    public function keys(): JsonResponse
    {
        return $this->read(fn () => $this->ini->keys());
    }

    public function app(string $name): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }

        return $this->read(fn () => $this->ini->show($name));
    }

    public function serverSet(Request $request): JsonResponse
    {
        return $this->set($request, null);
    }

    public function serverUnset(Request $request): JsonResponse
    {
        return $this->unset($request, null);
    }

    public function appSet(Request $request, string $name): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }

        return $this->set($request, $name);
    }

    public function appUnset(Request $request, string $name): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }

        return $this->unset($request, $name);
    }

    protected function set(Request $request, ?string $app): JsonResponse
    {
        $request->validate(['settings' => 'required|array|min:1|max:' . CipiPhpIniService::MAX]);
        // The names as they were sent: a setting's name has dots (opcache.enable).
        $settings = CipiPhpIniService::settings(['settings' => $request->input('settings')]);
        if ($err = CipiPhpIniService::settingsError($settings) ?? $this->ini->scopeError($app)) {
            return response()->json(['error' => $err], 422);
        }

        $job = $this->jobs->dispatch(
            $app === null ? 'php-ini-set' : 'app-ini-set',
            $this->ini->setCommand($app, $settings),
            array_filter(['app' => $app]) + ['settings' => $settings],
        );

        return response()->json(['job_id' => $job->id, 'status' => 'pending'], 202);
    }

    protected function unset(Request $request, ?string $app): JsonResponse
    {
        $request->validate(CipiPhpIniService::UNSET_RULES);
        $keys = CipiPhpIniService::names(['keys' => $request->input('keys')]);
        if ($err = CipiPhpIniService::namesError($keys) ?? $this->ini->scopeError($app)) {
            return response()->json(['error' => $err], 422);
        }

        $job = $this->jobs->dispatch(
            $app === null ? 'php-ini-unset' : 'app-ini-unset',
            $this->ini->unsetCommand($app, $keys),
            array_filter(['app' => $app]) + ['keys' => $keys],
        );

        return response()->json(['job_id' => $job->id, 'status' => 'pending'], 202);
    }

    protected function read(callable $action): JsonResponse
    {
        try {
            return response()->json(['data' => $action()], 200);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }
    }
}
