<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('An app\'s Optimizer: on or off, its file, what is applied, whether the file changed since. (cipi optimizer status, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class OptimizerStatusTool extends OpTool
{
    protected const OP = 'optimizer.status';

    protected const INPUTS = [
        'app' => 'App name',
    ];

    protected const RENAME = [
        'app' => 'name',
    ];
}
