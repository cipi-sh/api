<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('What the WAF refused, or would have: time, address, request, rule, score. (cipi shield waf events, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class WafEventsTool extends OpTool
{
    protected const OP = 'waf.events';

    protected const INPUTS = [
        'app' => 'App name',
        'limit' => 'How many events (1 to 1000, default 30)',
        'action' => 'Only the events of this kind',
    ];

    protected const RENAME = [
        'app' => 'name',
    ];
}
