<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;

#[Description('Change a balancer at once: {aliases, scheme, method, backends, health, canary, routes, options, maintenance, force_https, allow, proxy_protocol} — a part left out stays as it is. (cipi balancer apply, Cipi CLI ≥ 6.0.0; async job)')]
class BalancerApplyTool extends OpTool
{
    protected const OP = 'balancer.apply';

    protected const INPUTS = [
        'balancer' => 'The balancer\'s name',
        'config' => 'A JSON object as a string with any of: aliases, scheme, method, backends [{address, port, weight, backup, max_conns, label}], health {path, interval, rise, fall, timeout, expect} or null, canary {backend, percent} or null, routes [{path, backends}], options {…}, maintenance, force_https. BalancerShow gives the current ones.',
    ];
}
