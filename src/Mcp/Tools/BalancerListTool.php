<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Every balancer: its name, what it answers, its backends and how many are up. (cipi balancer list, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class BalancerListTool extends OpTool
{
    protected const OP = 'balancer.list';

    protected const INPUTS = [
    ];
}
