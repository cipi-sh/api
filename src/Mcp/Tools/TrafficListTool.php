<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Every app: requests, bandwidth, errors — from nginx\'s access logs. (cipi traffic list, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class TrafficListTool extends OpTool
{
    protected const OP = 'traffic.list';

    protected const INPUTS = [
        'range' => 'The period',
    ];
}
