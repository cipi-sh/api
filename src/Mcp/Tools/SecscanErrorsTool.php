<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('The app\'s errors read from its logs: each one once, with how many times and when. (cipi secscan errors, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class SecscanErrorsTool extends OpTool
{
    protected const OP = 'secscan.errors';

    protected const INPUTS = [
        'app' => 'App name',
    ];

    protected const RENAME = [
        'app' => 'name',
    ];
}
