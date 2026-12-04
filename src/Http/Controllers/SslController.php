<?php

namespace CipiApi\Http\Controllers;

use CipiApi\Services\CipiCustomCertService;
use CipiApi\Services\CipiJobService;
use CipiApi\Services\CipiSslDnsCliService;
use CipiApi\Services\CipiValidationService;
use CipiApi\Services\CipiVersionService;
use CipiApi\Services\CustomCertRefusedException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class SslController extends Controller
{
    public function __construct(
        protected CipiJobService $jobs,
        protected CipiValidationService $validator,
        protected CipiSslDnsCliService $dns,
        protected CipiCustomCertService $custom,
        protected CipiVersionService $version,
    ) {}

    /**
     * Issue / reissue the app certificate. Optional body (Cipi CLI ≥ 5.5.0):
     * `dns` (cloudflare) + `account` for DNS-01, `wildcard` true/false to add or drop
     * `*.<apex>`, `http` to go back to HTTP-01. Without a body the CLI reissues a DNS-01
     * certificate over DNS-01 with the account it was issued with (Cipi ≥ 5.5.1).
     *
     * An app served with a certificate of the operator's own (Cipi ≥ 5.25.0) is a
     * `409` unless `replace_custom` is true: Let's Encrypt's then takes its place,
     * once issued — until then the app keeps the one it has.
     */
    public function install(Request $request, string $name): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }

        $validated = $request->validate([
            'dns' => 'nullable|string|in:cloudflare',
            'account' => ['nullable', 'string', 'regex:' . CipiSslDnsCliService::ACCOUNT_PATTERN],
            'wildcard' => 'nullable|boolean',
            'http' => 'nullable|boolean',
            'replace_custom' => 'nullable|boolean',
        ]);

        $dns = $validated['dns'] ?? null;
        $account = ($validated['account'] ?? '') !== '' ? $validated['account'] : null;
        $wildcard = isset($validated['wildcard']) ? (bool) $validated['wildcard'] : null;
        $http = (bool) ($validated['http'] ?? false);
        if ($err = $this->dns->installOptionsError($dns, $account, $wildcard, $http)) {
            return response()->json(['error' => $err], 422);
        }

        $replaceCustom = (bool) ($validated['replace_custom'] ?? false);
        if (! $replaceCustom && $this->servedWithCustom($name)) {
            return response()->json([
                'error' => "App '{$name}' is served with a certificate of your own. Send replace_custom: true to put Let's Encrypt's in its place, or remove yours first (DELETE /api/apps/{$name}/ssl/custom).",
            ], 409);
        }

        $command = $this->dns->installCommand($name, $dns, $account, $wildcard, $http, $replaceCustom);
        $params = array_filter(
            ['app' => $name, 'dns' => $dns, 'account' => $account, 'wildcard' => $wildcard, 'http' => $http ?: null, 'replace_custom' => $replaceCustom ?: null],
            fn ($v) => $v !== null,
        );
        $job = $this->jobs->dispatch('ssl-install', $command, $params);

        return response()->json(['job_id' => $job->id, 'status' => 'pending'], 202);
    }

    /**
     * The certificate of its own an app has (`cipi ssl custom <app> --json`, Cipi ≥ 5.25.0):
     * whether one is installed, whether the app is served with it, its names, issuer and dates.
     * Never the certificate itself, never the key.
     */
    public function customShow(string $name): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }

        try {
            return response()->json(['data' => $this->custom->show($name)], 200);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }
    }

    /**
     * Install a certificate of the operator's own, or the next one over the one installed.
     * Synchronous: the private key goes to the CLI on standard input, in this request —
     * it is never queued, stored or returned. `certificate` is the PEM certificate (its
     * chain after it, or in `chain`), `private_key` the PEM key, without a passphrase.
     */
    public function customInstall(Request $request, string $name): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }

        $max = CipiCustomCertService::MAX_BYTES;
        $validated = $request->validate([
            'certificate' => "required|string|max:{$max}",
            'private_key' => "required|string|max:{$max}",
            'chain' => "nullable|string|max:{$max}",
        ]);

        try {
            $done = $this->custom->install($name, $validated['certificate'], $validated['private_key'], $validated['chain'] ?? null);
        } catch (CustomCertRefusedException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }

        return response()->json([
            'data' => $done['certificate'],
            'notes' => $done['notes'],
            'message' => 'Certificate installed. Nothing renews it: install the next one the same way before it expires.',
        ], 200);
    }

    /**
     * Remove the certificate of the operator's own: the app goes back to its Let's Encrypt
     * (or Cloudflare Origin CA) certificate, or to http:// when it has none — `notes` says which.
     */
    public function customRemove(string $name): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }

        try {
            if (! $this->custom->show($name)['installed']) {
                return response()->json(['error' => "App '{$name}' has no certificate of its own"], 404);
            }
            $done = $this->custom->remove($name);
        } catch (CustomCertRefusedException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }

        return response()->json([
            'data' => $done['certificate'],
            'notes' => $done['notes'],
            'message' => 'Certificate removed',
        ], 200);
    }

    /** True when the app is served with a certificate of the operator's own (Cipi ≥ 5.25.0). */
    protected function servedWithCustom(string $name): bool
    {
        if (! $this->version->atLeast(CipiCustomCertService::MIN_CIPI)) {
            return false;
        }
        try {
            return $this->custom->show($name)['active'];
        } catch (\RuntimeException) {
            return false;   // the job says what the CLI says
        }
    }

    public function force(string $name): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }

        $command = 'ssl force ' . escapeshellarg($name);
        $job = $this->jobs->dispatch('ssl-force', $command, ['app' => $name]);

        return response()->json(['job_id' => $job->id, 'status' => 'pending'], 202);
    }

    /**
     * Cloudflare accounts for DNS-01 and the certificates that renew with each (tokens never shown).
     */
    public function dnsList(): JsonResponse
    {
        try {
            return response()->json(['data' => $this->dns->accounts()], 200);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }
    }

    /**
     * Add a Cloudflare account, or rotate its token. Synchronous: the token is never queued.
     */
    public function dnsSet(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['nullable', 'string', 'regex:' . CipiSslDnsCliService::ACCOUNT_PATTERN],
            'token' => ['required', 'string', 'regex:' . CipiSslDnsCliService::TOKEN_PATTERN],
        ]);

        try {
            $message = $this->dns->set($validated['name'] ?? 'default', $validated['token']);

            return response()->json(['data' => $this->dns->accounts(), 'message' => $message], 200);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    /**
     * Remove a Cloudflare account. Refused (409) while a certificate still renews with it.
     */
    public function dnsRemove(string $account): JsonResponse
    {
        if (! preg_match(CipiSslDnsCliService::ACCOUNT_PATTERN, $account)) {
            return response()->json(['error' => "Invalid account name '{$account}'"], 422);
        }

        try {
            $accounts = $this->dns->accounts();
            $row = collect($accounts)->firstWhere('account', $account);
            if ($row === null) {
                return response()->json(['error' => "Cloudflare account '{$account}' is not configured"], 404);
            }
            if ($row['certificates'] !== []) {
                return response()->json([
                    'error' => "Account '{$account}' is still used to renew: " . implode(', ', $row['certificates'])
                        . '. Reissue those certificates with another account first.',
                ], 409);
            }

            $message = $this->dns->remove($account);

            return response()->json(['data' => $this->dns->accounts(), 'message' => $message], 200);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }
}
