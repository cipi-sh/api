<?php

namespace CipiApi\Http\Controllers;

use CipiApi\Services\CipiSslCaService;
use CipiApi\Services\CustomCertRefusedException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Certificate authorities of a private network (Cipi ≥ 5.33.0): the CAs of
 * your own the server trusts (`cipi ssl trust`), and the ACME server new
 * certificates are asked of (`cipi ssl acme`). Synchronous: a certificate or
 * an EAB key is never queued, stored here or returned.
 */
class SslCaController extends Controller
{
    public function __construct(
        protected CipiSslCaService $ca,
    ) {}

    /** The CAs of your own this server trusts, besides the public ones. */
    public function trustList(): JsonResponse
    {
        try {
            return response()->json(['data' => $this->ca->trustList()], 200);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }
    }

    /**
     * Trust a CA: `certificate` is its PEM certificate (one), `name` optional
     * (from its CN when left out). `201` when added, `200` when it was trusted already.
     */
    public function trustAdd(Request $request): JsonResponse
    {
        $max = CipiSslCaService::MAX_BYTES;
        $validated = $request->validate([
            'certificate' => "required|string|max:{$max}",
            'name' => ['nullable', 'string', 'regex:'.CipiSslCaService::NAME_PATTERN],
        ]);

        try {
            $done = $this->ca->trustAdd($validated['certificate'], $validated['name'] ?? null);
        } catch (CustomCertRefusedException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }

        return response()->json([
            'data' => $done,
            'message' => $done['added'] ? "Trusted: {$done['name']}" : "Already trusted, as '{$done['name']}'",
        ], $done['added'] ? 201 : 200);
    }

    public function trustRemove(string $name): JsonResponse
    {
        try {
            $this->ca->trustRemove($name);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\OutOfBoundsException $e) {
            return response()->json(['error' => $e->getMessage()], 404);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }

        return response()->json(['data' => $this->ca->trustList(), 'message' => "No longer trusted: {$name}"], 200);
    }

    /** Where new certificates are asked for: Let's Encrypt, or an ACME server of your own. */
    public function acmeShow(): JsonResponse
    {
        try {
            return response()->json(['data' => $this->ca->acmeShow()], 200);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }
    }

    /**
     * `server` (the https:// URL of the ACME directory), `eab_kid` and `eab_hmac`
     * together when the CA asks for an external account binding. The server is
     * asked for its directory first: `422` in the CLI's words when it does not answer.
     */
    public function acmeSet(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'server' => 'required|string|max:512',
            'eab_kid' => 'nullable|string|max:256',
            'eab_hmac' => 'nullable|string|max:512',
        ]);

        try {
            $data = $this->ca->acmeSet($validated['server'], $validated['eab_kid'] ?? null, $validated['eab_hmac'] ?? null);
        } catch (CustomCertRefusedException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }

        return response()->json([
            'data' => $data,
            'message' => 'New certificates are asked of '.$data['server'].'. Those issued before renew where they came from, until they are asked for again.',
        ], 200);
    }

    /** Back to Let's Encrypt for new certificates. */
    public function acmeRemove(): JsonResponse
    {
        try {
            return response()->json(['data' => $this->ca->acmeRemove(), 'message' => "New certificates are asked of Let's Encrypt"], 200);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }
    }
}
