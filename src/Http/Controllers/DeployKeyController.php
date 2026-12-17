<?php

namespace CipiApi\Http\Controllers;

use CipiApi\Services\CipiDeployKeyService;
use CipiApi\Services\DeployKeyRefusedException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * The deploy key of an app (`cipi app deploy-key`, Cipi CLI ≥ 5.34.0): the
 * SSH key the app reads its repository with. Synchronous; only the public
 * key is ever in an answer.
 */
class DeployKeyController extends Controller
{
    public function __construct(
        protected CipiDeployKeyService $keys,
    ) {}

    /** The public key, its fingerprint, the repository, whether Cipi put it there, and where it goes by hand. */
    public function show(string $name): JsonResponse
    {
        try {
            return response()->json(['data' => $this->keys->show($name)], 200);
        } catch (\OutOfBoundsException $e) {
            return response()->json(['error' => $e->getMessage()], 404);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }
    }

    /**
     * A new key in place of the app's. `manual: true` does not ask the Git
     * provider: the key is made, and the person adds it to the repository
     * (deploys fail until then). Without it, and with the provider's token on
     * the server, the new key goes on the repository first — when the
     * provider refuses, nothing changed: `422` with `forge_refused: true`
     * and `hint: "manual"`, the way to go on.
     */
    public function regenerate(Request $request, string $name): JsonResponse
    {
        $validated = $request->validate(['manual' => 'nullable|boolean']);

        try {
            $key = $this->keys->regenerate($name, (bool) ($validated['manual'] ?? false));
        } catch (\OutOfBoundsException $e) {
            return response()->json(['error' => $e->getMessage()], 404);
        } catch (DeployKeyRefusedException $e) {
            return response()->json([
                'error' => $e->getMessage(),
                'forge_refused' => $e->forgeRefused,
                'hint' => $e->forgeRefused ? 'manual' : null,
            ], 422);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }

        return response()->json(['data' => $key, 'message' => CipiDeployKeyService::message($key)], 200);
    }
}
