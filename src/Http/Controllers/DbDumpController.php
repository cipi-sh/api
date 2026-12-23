<?php

namespace CipiApi\Http\Controllers;

use CipiApi\Models\CipiJob;
use CipiApi\Services\CipiDbDumpService;
use CipiApi\Services\CipiJobAbilities;
use CipiApi\Services\CipiNamedAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpFoundation\Response;

/**
 * The dump of a finished backup, downloaded (cipi-sh/cipi#642): first a link,
 * asked with a token that names `dbs-download`, then the file at that link,
 * which needs no token, lasts a few minutes and gives that one dump.
 *
 * Both are in the audit trail, with the token they came from.
 */
class DbDumpController extends Controller
{
    public const ROUTE = 'cipi.dbs.dump';

    public function __construct(
        protected CipiDbDumpService $dumps,
    ) {}

    /** Whether this token may download, and within what: what a panel asks before it offers it. */
    public function limits(Request $request): JsonResponse
    {
        if ($gate = $this->gate()) {
            return $gate;
        }

        return response()->json(['data' => [
            'allowed' => CipiNamedAbility::held($request->user(), CipiDbDumpService::ABILITY),
            'ability' => CipiDbDumpService::ABILITY,
            'max_size' => $this->dumps->maxBytes(),
            'link_minutes' => $this->dumps->linkMinutes(),
        ]], 200);
    }

    public function link(Request $request, string $name, string $job): JsonResponse
    {
        if (! CipiNamedAbility::held($request->user(), CipiDbDumpService::ABILITY)) {
            return response()->json([
                'error' => 'This token cannot download database dumps. Full access does not cover it: the token has to name the ability ' . CipiDbDumpService::ABILITY . ' — cipi api token create --name=<name> --full-access --abilities=' . CipiDbDumpService::ABILITY,
            ], 403);
        }
        if ($gate = $this->gate()) {
            return $gate;
        }
        $backup = CipiJob::find($job);
        // As GET /api/jobs/{id}: a job this token may not read does not exist.
        if (! $backup || $backup->type !== 'db-backup' || ! CipiJobAbilities::canRead($request->user(), $backup)) {
            return response()->json(['error' => 'Backup not found'], 404);
        }
        if (in_array($backup->status, ['pending', 'running'], true)) {
            return response()->json(['error' => 'The backup has not finished yet'], 409);
        }
        $file = $this->dumps->fileOf($backup, $name);
        if ($file === null) {
            return response()->json(['error' => 'Backup not found'], 404);
        }
        $size = $this->dumps->size($file);
        if ($size === null) {
            return $this->gone();
        }
        if ($size > $this->dumps->maxBytes()) {
            return response()->json([
                'error' => 'The dump is ' . CipiDbDumpService::human($size) . ', over the limit of ' . CipiDbDumpService::human($this->dumps->maxBytes()) . ' for a download (db_download.max_mb). Copy it from the server: ' . CipiDbDumpService::DIR . $file,
            ], 422);
        }

        $expires = now()->addMinutes($this->dumps->linkMinutes());
        // Signed without the host: behind a proxy or a tunnel the API may not
        // know the name, or the https, the client reached it by.
        $path = URL::temporarySignedRoute(self::ROUTE, $expires, [
            'name' => $name,
            'job' => $job,
            'token' => $request->user()->currentAccessToken()->getKey(),
        ], false);

        return response()->json(['data' => [
            'url' => url($path),
            'filename' => $file,
            'size' => $size,
            'expires_at' => $expires->toIso8601String(),
        ]], 201);
    }

    public function download(Request $request, string $name, string $job): Response
    {
        // The token is asked again: one revoked since, or that lost the
        // ability, takes its links with it.
        $token = $request->hasValidRelativeSignature()
            ? Sanctum::personalAccessTokenModel()::find((int) $request->query('token'))
            : null;
        if (! $token || ! CipiNamedAbility::on($token, CipiDbDumpService::ABILITY) || ($token->expires_at && $token->expires_at->isPast())) {
            return response()->json(['error' => 'This link is not valid any more. Ask for a new one.'], 403);
        }
        $user = $token->tokenable;
        if ($user && method_exists($user, 'withAccessToken')) {
            $request->setUserResolver(fn () => $user->withAccessToken($token)); // who, for the audit trail
        }
        if ($gate = $this->gate()) {
            return $gate;
        }

        $file = $this->dumps->fileOf(CipiJob::find($job), $name);
        $size = $file !== null ? $this->dumps->size($file) : null;
        if ($file === null || $size === null) {
            return $this->gone();
        }

        return response()->stream(fn () => $this->dumps->send($file), 200, [
            'Content-Type' => 'application/gzip',
            // A dump cut short — the server restarted, the time ran out — is a failed download, not a shorter file.
            'Content-Length' => (string) $size,
            'Content-Disposition' => 'attachment; filename="' . $file . '"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    protected function gate(): ?JsonResponse
    {
        try {
            $this->dumps->requireCore();
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }

        return null;
    }

    protected function gone(): JsonResponse
    {
        return response()->json(['error' => 'The dump is no longer on the server. Back up the database again.'], 404);
    }
}
