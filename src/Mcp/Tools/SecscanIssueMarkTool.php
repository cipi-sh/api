<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;

#[Description('Mark an issue: ack (known), fixed, false-positive, reopen — with a note. (cipi secscan issue, Cipi CLI ≥ 6.0.0)')]
class SecscanIssueMarkTool extends OpTool
{
    protected const OP = 'secscan.issue';

    protected const INPUTS = [
        'app' => 'App name',
        'code' => 'The issue\'s code (SHOP-12)',
        'status' => 'Only the issues in this state (default: open and acknowledged)',
        'note' => 'A line saying why',
    ];

    protected const RENAME = [
        'app' => 'name',
    ];
}
