<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Every app and what protects it: rate limits, IP rules, blocked paths, refused bots, the WAF. (cipi shield, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class ShieldListTool extends OpTool
{
    protected const OP = 'shield.list';

    protected const INPUTS = [
    ];
}
