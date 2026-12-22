<?php

namespace CipiApi\Http\Middleware;

use CipiApi\Exceptions\AccessCommandsOffException;
use CipiApi\Services\CipiPanelAccessService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `cipi.access:<what>` on the routes that give access to the server whatever
 * their input: refused before anything runs while `cipi api access-commands`
 * is off. After the ability: a token that may not is told that first.
 * `cipi.access:<what>,<input>`: only when that input is true — Tailscale SSH
 * is turned off from the panel, whatever the switch.
 */
class EnsureAccessCommands
{
    public function __construct(
        protected CipiPanelAccessService $access,
    ) {}

    public function handle(Request $request, Closure $next, string $what, ?string $when = null): Response
    {
        if (($when === null || $request->boolean($when)) && ! $this->access->allowed()) {
            throw new AccessCommandsOffException(CipiPanelAccessService::COMMANDS[$what]);
        }

        return $next($request);
    }
}
