<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;

#[Description('Put a drained backend back. (cipi balancer undrain, Cipi CLI ≥ 6.0.0; async job)')]
class BalancerUndrainTool extends OpTool
{
    protected const OP = 'balancer.undrain';

    protected const INPUTS = [
        'balancer' => 'The balancer\'s name',
        'backend' => 'A backend of it: its number, its label or its address',
    ];
}
