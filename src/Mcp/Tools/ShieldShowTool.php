<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('An app\'s Shield: rate, ip, block, bots, waf — and what the WAF engine is doing. (cipi shield, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class ShieldShowTool extends OpTool
{
    protected const OP = 'shield.show';

    protected const INPUTS = [
        'app' => 'App name',
    ];

    protected const RENAME = [
        'app' => 'name',
    ];
}
