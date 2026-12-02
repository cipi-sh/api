<?php

namespace CipiApi\Http\Controllers;

use CipiApi\Services\CipiServerDomainService;
use CipiApi\Services\ServerDomainRefusedException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * The server's own domain (`cipi server domain`, Cipi CLI ≥ 5.24.0): a
 * wildcard record that points at the server, under which Cipi answers the
 * Git webhook of every app (cipi/agent becomes optional), suggests a name
 * for this API and makes the previews of a branch.
 *
 * `apps-view` reads it — whoever lists apps may know where their webhooks
 * and previews live; `nginx-manage` changes it: it writes a vhost and asks a
 * certificate. Synchronous: `set` checks the DNS first and stops there when
 * the record is not a wildcard that reaches the server (`422`, the CLI's words).
 */
class ServerDomainController extends Controller
{
    public function __construct(
        protected CipiServerDomainService $domain,
    ) {}

    public function show(): JsonResponse
    {
        try {
            return response()->json(['data' => $this->domain->status()], 200);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'domain' => 'required|string|max:255',
            'ssl' => 'sometimes|boolean',
            'skip_dns_check' => 'sometimes|boolean',
        ]);

        try {
            $result = $this->domain->set(
                $validated['domain'],
                (bool) ($validated['ssl'] ?? true),
                (bool) ($validated['skip_dns_check'] ?? false),
            );
        } catch (\InvalidArgumentException|ServerDomainRefusedException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }

        return response()->json([
            'data' => $result['data'],
            'message' => 'Server domain set to *.'.($result['data']['domain'] ?? ''),
        ], 200);
    }

    public function destroy(): JsonResponse
    {
        try {
            $data = $this->domain->remove();
        } catch (ServerDomainRefusedException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }

        return response()->json(['data' => $data, 'message' => 'Server domain removed'], 200);
    }

    public function sync(): JsonResponse
    {
        try {
            $data = $this->domain->sync();
        } catch (ServerDomainRefusedException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }

        return response()->json(['data' => $data, 'message' => 'Webhook endpoints written again'], 200);
    }
}
