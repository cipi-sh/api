<?php

namespace CipiApi\Http\Controllers;

use CipiApi\Services\CipiObjectCacheService;
use CipiApi\Services\CipiValidationService;
use CipiApi\Services\ObjectCacheRefusedException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * The WordPress object cache of an app (`cipi cache <app> object`, Cipi CLI ≥ 5.20.0).
 *
 * `GET` reads it (`services-view`): on or off, its memory, the keys and the
 * reads found, whether wp-config.php has Cipi's lines and whether the plugin's
 * drop-in is installed (`ready`). `PUT` turns it on or off and sets its memory,
 * `POST …/flush` empties it (`services-manage`) — a Valkey instance of the
 * app's own, like the ones of `/valkey`. Synchronous: each change answers
 * with the object cache after it. What the CLI refuses (not WordPress, a
 * WP_REDIS_ constant of its own in wp-config.php, the RAM) is a 422 with its
 * words, and nothing has changed; an older core is a 503 that names the
 * version. No password is ever in an answer.
 */
class ObjectCacheController extends Controller
{
    public function __construct(
        protected CipiObjectCacheService $cache,
        protected CipiValidationService $validator,
    ) {}

    public function show(string $name): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }

        return $this->respond(fn () => $this->cache->show($name));
    }

    public function update(Request $request, string $name): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }
        $input = $request->validate(CipiObjectCacheService::RULES);
        if ($err = CipiObjectCacheService::inputError($input)) {
            return response()->json(['error' => $err], 422);
        }

        return $this->respond(fn () => $this->cache->update($name, $input));
    }

    public function flush(string $name): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }

        return $this->respond(fn () => $this->cache->flush($name));
    }

    /** @param  callable(): array  $action */
    protected function respond(callable $action): JsonResponse
    {
        try {
            return response()->json(['data' => $action()], 200);
        } catch (ObjectCacheRefusedException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }
    }
}
