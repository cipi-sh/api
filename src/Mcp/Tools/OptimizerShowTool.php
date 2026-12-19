<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('The rules as they are applied: {rules, redirects, translations, performance} — rules is the list of page rules. (cipi optimizer show, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class OptimizerShowTool extends OpTool
{
    protected const OP = 'optimizer.show';

    protected const INPUTS = [
        'app' => 'App name',
    ];

    protected const RENAME = [
        'app' => 'name',
    ];
}
