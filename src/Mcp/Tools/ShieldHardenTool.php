<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;

#[Description('A sensible start for the app\'s kind: rate limits on its login, the paths nobody should reach, scanners refused. Adds; takes nothing away. (cipi shield harden, Cipi CLI ≥ 6.0.0; async job)')]
class ShieldHardenTool extends OpTool
{
    protected const OP = 'shield.harden';

    protected const INPUTS = [
        'app' => 'App name',
    ];

    protected const RENAME = [
        'app' => 'name',
    ];
}
