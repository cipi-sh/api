<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('What each backend answered, from the balancer\'s log: requests, errors, times. (cipi balancer stats, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class BalancerStatsTool extends OpTool
{
    protected const OP = 'balancer.stats';

    protected const INPUTS = [
        'balancer' => 'The balancer\'s name',
        'lines' => 'How many log lines to read',
    ];
}
