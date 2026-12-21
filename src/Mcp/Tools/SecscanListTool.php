<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Every app\'s Security Scanner — on or off, last grade, open issues — and the engines installed. (cipi secscan list, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class SecscanListTool extends OpTool
{
    protected const OP = 'secscan.list';

    protected const INPUTS = [
    ];
}
