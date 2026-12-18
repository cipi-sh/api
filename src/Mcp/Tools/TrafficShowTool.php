<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('An app\'s traffic: requests, bandwidth, visitors, statuses, bots, the most asked and the heaviest addresses, 404s, 5xx, a timeline. (cipi traffic, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class TrafficShowTool extends OpTool
{
    protected const OP = 'traffic.show';

    protected const INPUTS = [
        'app' => 'App name',
        'range' => 'The period',
        'top' => 'How many rows in each list',
    ];

    protected const RENAME = [
        'app' => 'name',
    ];
}
