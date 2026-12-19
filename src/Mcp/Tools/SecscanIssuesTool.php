<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('An app\'s register of issues: code, status, severity, title, evidence, remedy, history. Without a status: the open and acknowledged ones. (cipi secscan issues, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class SecscanIssuesTool extends OpTool
{
    protected const OP = 'secscan.issues';

    protected const INPUTS = [
        'app' => 'App name',
        'status' => 'Only the issues in this state (default: open and acknowledged)',
        'severity' => 'Only this severity',
        'category' => 'Only this category: errors, exposure, dependencies…',
    ];

    protected const RENAME = [
        'app' => 'name',
    ];
}
