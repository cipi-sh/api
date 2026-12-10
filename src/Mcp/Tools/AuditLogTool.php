<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Services\CipiAuditFeedService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Auth;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Laravel\Mcp\Server\Tool;

#[Description('Who changed what on this server, newest first: the audit trail of the API (cipi/api 1.57.0+) — what was changed, read (a .env, the backup key) or refused through the panel, the API and MCP: the token, its address, the panel user it acted for and that person\'s address (claimed), the app, the job it queued — and (cipi/api 1.58.0+, Cipi 5.30.0+) the server\'s own ledger of changes made over SSH, by cron and by timers: the login user, the SSH key and address, the command without its secrets. source: all (default), api or server. With verify: true, whether both hash chains are intact. Filters: days (default 7), app, token, event (api.request | api.read | mcp.call | auth.denied | cli.action), status (e.g. 4xx). Needs the token ability audit-view as well as mcp-access. Read-only.')]
#[IsReadOnly]
class AuditLogTool extends Tool
{
    public function __construct(
        protected CipiAuditFeedService $feed,
    ) {}

    public function handle(Request $request): Response
    {
        // mcp-access opens the tools; the trail asks for its own ability too.
        $user = Auth::user();
        if ($user && method_exists($user, 'tokenCan') && ! $user->tokenCan('audit-view')) {
            return Response::text('Error: this token has no audit-view ability');
        }
        if ((bool) ($request->get('verify') ?? false)) {
            return Response::text(json_encode($this->feed->verify(), JSON_PRETTY_PRINT));
        }
        $days = (int) ($request->get('days') ?? 7);
        if ($days < 1 || $days > 3650) {
            return Response::text('Error: days must be between 1 and 3650');
        }
        $app = $request->get('app');
        if ($app !== null && (! is_string($app) || preg_match('/^[a-z][a-z0-9]{2,31}$/', $app) !== 1)) {
            return Response::text('Error: app must be an app name');
        }
        $f = ['days' => $days, 'per_page' => min(200, max(1, (int) ($request->get('limit') ?? 50)))];
        foreach (['app', 'token', 'event', 'status', 'source'] as $k) {
            $v = $request->get($k);
            if (is_string($v) && $v !== '') {
                $f[$k] = $v;
            }
        }
        if (isset($f['source']) && ! in_array($f['source'], CipiAuditFeedService::SOURCES, true)) {
            return Response::text('Error: source must be all, api or server');
        }

        return Response::text(json_encode($this->feed->list($f), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'days' => $schema->integer()->description('Look-back window in days (default 7)'),
            'app' => $schema->string()->description('Only the records of this app'),
            'token' => $schema->string()->description('Only the records of the token with this name'),
            'event' => $schema->string()->enum(['api.request', 'api.read', 'mcp.call', 'auth.denied', 'cli.action'])->description('Only this kind of record (cli.action: a change made on the server through cipi)'),
            'source' => $schema->string()->enum(['all', 'api', 'server'])->description('all (default): the API\'s records and the server\'s ledger together; api; server'),
            'status' => $schema->string()->description('An HTTP status (403) or a class (4xx)'),
            'limit' => $schema->integer()->description('At most this many records (default 50, max 200)'),
            'verify' => $schema->boolean()->description('Walk the hash chain instead of listing'),
        ];
    }
}
