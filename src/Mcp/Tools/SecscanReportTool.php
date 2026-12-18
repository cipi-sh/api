<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('One report, whole: every check, every engine, every finding. (cipi secscan report, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class SecscanReportTool extends OpTool
{
    protected const OP = 'secscan.report';

    protected const INPUTS = [
        'app' => 'App name',
        'id' => 'The report\'s id (SecscanStatus gives the last one)',
    ];

    protected const RENAME = [
        'app' => 'name',
    ];
}
