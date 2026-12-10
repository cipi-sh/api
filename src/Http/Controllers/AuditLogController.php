<?php

namespace CipiApi\Http\Controllers;

use CipiApi\Services\CipiAuditFeedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * The audit trail (1.57.0): `GET /audit-log` lists what was changed, read or
 * refused, newest first; `GET /audit-log/verify` walks the hash chain.
 * Ability `audit-view`. Reading the trail is recorded too.
 *
 * 1.58.0: the server's own ledger next to it (`cipi audit`, Cipi ≥ 5.30.0) —
 * what was changed over SSH, by cron, by timers — with `source=all` (the
 * default), `api` or `server`; `include_audit_reads=0` leaves out who opened
 * the trail; verify checks both chains.
 */
class AuditLogController extends Controller
{
    public function __construct(
        protected CipiAuditFeedService $feed,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'days' => 'nullable|integer|min:1|max:3650',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:200',
            'token' => 'nullable|string|max:255',
            'app' => ['nullable', 'string', 'regex:/^[a-z][a-z0-9]{2,31}$/'],
            'event' => 'nullable|string|in:api.request,api.read,mcp.call,auth.denied,cli.action',
            'method' => 'nullable|string|in:GET,POST,PUT,PATCH,DELETE,get,post,put,patch,delete',
            'status' => ['nullable', 'string', 'regex:/^([1-5]xx|[1-5][0-9][0-9])$/i'],
            'actor' => 'nullable|string|max:190',
            'ip' => 'nullable|ip',
            'source' => 'nullable|string|in:all,api,server',
            'include_audit_reads' => 'nullable|boolean',
        ]);

        return response()->json($this->feed->list($validated), 200);
    }

    public function verify(): JsonResponse
    {
        return response()->json(['data' => $this->feed->verify()], 200);
    }
}
