<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Services\CipiFirewallService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Laravel\Mcp\Server\Tool;

#[Description('Firewall of the server (cipi firewall status --json): UFW state and rules (removable or kept by Cipi), the ports kept open, Zero Trust locks, fail2ban threshold, jails and banned IPs (with Cipi 5.31.0+ each ban with since, until and seconds left; recidive = repeat offenders, kept out for a week), CrowdSec engine, bouncer, allowlist and decisions, the address of the visitor behind Cloudflare (real_ip), and HTTP/2 and HTTP/3 (protocols: on or off, whether this nginx can do them, the app vhosts that answer HTTP/3, 443/udp in the firewall). With ip (Cipi 5.31.0+): where that one address is banned now — each fail2ban jail with its times, CrowdSec decisions (cipi ban check). Read-only — lifting a ban goes through the REST API (DELETE /api/firewall/bans, from: a jail or crowdsec) or the CLI (cipi ban lift <IP> [--from=recidive]). Requires Cipi 5.14.0+.')]
#[IsReadOnly]
class FirewallStatusTool extends Tool
{
    public function __construct(
        protected CipiFirewallService $firewall,
    ) {}

    public function handle(Request $request): Response
    {
        $ip = trim((string) ($request->get('ip') ?? ''));
        try {
            if ($ip !== '') {
                if (! $this->firewall->isAddress($ip) || str_contains($ip, '/')) {
                    return Response::text('Error: ip is an IPv4 or IPv6 address');
                }

                return Response::text(json_encode($this->firewall->checkBan($ip), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            }

            return Response::text(json_encode($this->firewall->status(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } catch (\RuntimeException|\InvalidArgumentException $e) {
            // An older core, the CLI not run (RuntimeException) or its refusal (InvalidArgumentException).
            return Response::text('Error: ' . $e->getMessage());
        }
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'ip' => $schema->string()->description('Optional: one address — where it is banned now, each fail2ban jail (recidive: repeat offenders) and CrowdSec decision, with what is left (Cipi 5.31.0+)'),
        ];
    }
}
