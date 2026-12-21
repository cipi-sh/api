<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Every app\'s analytics: on or off, since when, how much is kept. (cipi analytics list, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class AnalyticsListTool extends OpTool
{
    protected const OP = 'analytics.list';

    protected const INPUTS = [
    ];
}
