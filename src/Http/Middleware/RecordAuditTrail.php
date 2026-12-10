<?php

namespace CipiApi\Http\Middleware;

use CipiApi\Services\CipiAuditTrailService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The audit trail of the API and MCP (1.57.0). First in the API's and MCP's
 * middleware, so a request the IP allowlist or the token refuses is recorded
 * too. After the response: the token that made it, its address, the panel
 * user it says it is acting for (X-Cipi-Actor — claimed, not verified) and
 * that person's address (X-Cipi-Actor-Ip, 1.58.0 — claimed too: the panel
 * calls the API from its own server), the app, the job it queued. Never a body.
 */
class RecordAuditTrail
{
    public function __construct(
        protected CipiAuditTrailService $trail,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $started = microtime(true);
        $response = $next($request);

        try {
            $this->recordIfNeeded($request, $response, $started);
        } catch (\Throwable $e) {
            report($e);
        }

        return $response;
    }

    protected function recordIfNeeded(Request $request, Response $response, float $started): void
    {
        $status = $response->getStatusCode();
        $method = $request->getMethod();
        $path = $request->path();
        $isMcp = $request->is('mcp') || $request->is('mcp/*');

        $tool = null;
        $app = null;
        if ($isMcp) {
            // Only a tool call says something happened; initialize, tools/list… do not.
            if ($request->input('method') === 'tools/call') {
                $tool = mb_substr((string) $request->input('params.name', ''), 0, 64);
                $argName = $request->input('params.arguments.name');
                $app = is_string($argName) && preg_match('/^[a-z][a-z0-9]{2,31}$/', $argName) === 1 ? $argName : null;
            } elseif ($status !== 401 && $status !== 403) {
                return;
            }
        } elseif (! CipiAuditTrailService::shouldRecord($method, $path, $status)) {
            return;
        }

        $route = $request->route();
        $uri = $route ? $route->uri() : null;
        if (! $isMcp && $route && str_contains((string) $uri, '{name}') && str_starts_with((string) $uri, 'api/apps/')) {
            $name = $route->parameter('name');
            $app = is_string($name) ? mb_substr($name, 0, 64) : null;
        }

        $token = null;
        $user = $request->user();
        if ($user && method_exists($user, 'currentAccessToken') && ($t = $user->currentAccessToken())) {
            $token = ['id' => (int) ($t->id ?? 0), 'name' => (string) ($t->name ?? '')];
        }

        $jobId = null;
        if ($status === 202 && str_contains((string) $response->headers->get('Content-Type'), 'json')) {
            $body = json_decode((string) $response->getContent(), true);
            $jobId = is_array($body) && isset($body['job_id']) && is_string($body['job_id']) ? $body['job_id'] : null;
        }

        $event = match (true) {
            $status === 401 || $status === 403 => 'auth.denied',
            $isMcp => 'mcp.call',
            $method === 'GET' => 'api.read',
            default => 'api.request',
        };

        $this->trail->record([
            'event' => $event,
            'method' => $method,
            'path' => '/' . ltrim($path, '/'),
            'route' => $uri,
            'status' => $status,
            'token' => $token,
            'ip' => $request->ip(),
            'ua' => mb_substr((string) $request->userAgent(), 0, 160),
            'actor' => CipiAuditTrailService::sanitizeActor($request->header('X-Cipi-Actor')),
            'actor_ip' => CipiAuditTrailService::sanitizeActorIp($request->header('X-Cipi-Actor-Ip')),
            'app' => $app,
            'job_id' => $jobId,
            'tool' => $tool,
            'ms' => (int) round((microtime(true) - $started) * 1000),
        ]);
    }
}
