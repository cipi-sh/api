<?php

namespace CipiApi\Http\Controllers;

use CipiApi\Services\CipiAuditTrailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * The audit trail of the API (1.57.0): `GET /audit-log` lists what was
 * changed, read or refused, newest first; `GET /audit-log/verify` walks the
 * hash chain. Ability `audit-view`. Reading the trail is recorded too.
 */
class AuditLogController extends Controller
{
    public function __construct(
        protected CipiAuditTrailService $trail,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'days' => 'nullable|integer|min:1|max:3650',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:200',
            'token' => 'nullable|string|max:255',
            'app' => ['nullable', 'string', 'regex:/^[a-z][a-z0-9]{2,31}$/'],
            'event' => 'nullable|string|in:api.request,api.read,mcp.call,auth.denied',
            'method' => 'nullable|string|in:GET,POST,PUT,PATCH,DELETE,get,post,put,patch,delete',
            'status' => ['nullable', 'string', 'regex:/^([1-5]xx|[1-5][0-9][0-9])$/i'],
            'actor' => 'nullable|string|max:190',
            'ip' => 'nullable|ip',
        ]);

        return response()->json($this->trail->list($validated), 200);
    }

    public function verify(): JsonResponse
    {
        return response()->json(['data' => $this->trail->verify()], 200);
    }
}
