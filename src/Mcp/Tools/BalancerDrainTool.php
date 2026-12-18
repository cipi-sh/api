<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;

#[Description('Take a backend out for a deploy: no new request, the ones under way end. (cipi balancer drain, Cipi CLI ≥ 6.0.0; async job)')]
class BalancerDrainTool extends OpTool
{
    protected const OP = 'balancer.drain';

    protected const INPUTS = [
        'balancer' => 'The balancer\'s name',
        'backend' => 'A backend of it: its number, its label or its address',
    ];
}
