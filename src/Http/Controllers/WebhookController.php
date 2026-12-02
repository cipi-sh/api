<?php

namespace CipiApi\Http\Controllers;

use CipiApi\Services\CipiWebhookService;
use CipiApi\Services\ServerDomainRefusedException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * The Git webhook of an app, for every type (`cipi app webhook
 * show|auto|rotate`, Cipi CLI ≥ 5.24.0). Under `apps-edit`, like
 * `webhook/recreate`: the answer holds the secret a person pastes into a Git
 * provider when the webhook is made by hand. Synchronous.
 */
class WebhookController extends Controller
{
    public function __construct(
        protected CipiWebhookService $webhook,
    ) {}

    public function show(string $name): JsonResponse
    {
        return $this->answer(fn () => ['data' => $this->webhook->show($name)]);
    }

    /** `{"auto": true|false}` — a push deploys by itself (the default), or is ignored. */
    public function auto(Request $request, string $name): JsonResponse
    {
        $validated = $request->validate(['auto' => 'required|boolean']);
        $on = (bool) $validated['auto'];

        return $this->answer(fn () => [
            'data' => $this->webhook->setAuto($name, $on),
            'message' => $on ? 'Automatic deploys on: a push deploys.' : 'Automatic deploys off: a push is ignored.',
        ]);
    }

    /** A new secret, registered on the Git provider when the server has its token. */
    public function rotate(string $name): JsonResponse
    {
        return $this->answer(function () use ($name) {
            $r = $this->webhook->rotate($name);

            return ['data' => $r['webhook'], 'registered' => $r['registered'], 'message' => $r['message']];
        });
    }

    protected function answer(callable $do): JsonResponse
    {
        try {
            return response()->json($do(), 200);
        } catch (\OutOfBoundsException $e) {
            return response()->json(['error' => $e->getMessage()], 404);
        } catch (ServerDomainRefusedException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }
    }
}
