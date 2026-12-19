<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('An app\'s Security Scanner: its settings, its last scan, its open issues by severity. (cipi secscan status, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class SecscanStatusTool extends OpTool
{
    protected const OP = 'secscan.status';

    protected const INPUTS = [
        'app' => 'App name',
    ];

    protected const RENAME = [
        'app' => 'name',
    ];
}
