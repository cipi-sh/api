<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('A balancer, whole: backends and their state, method, health check, canary, routes, options, certificate. (cipi balancer show, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class BalancerShowTool extends OpTool
{
    protected const OP = 'balancer.show';

    protected const INPUTS = [
        'balancer' => 'The balancer\'s name',
    ];
}
