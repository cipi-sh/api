<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('A page as the app makes it and as a visitor gets it — or would, with rules that are not applied yet: both, and what differs. (cipi optimizer preview, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class OptimizerPreviewTool extends OpTool
{
    protected const OP = 'optimizer.preview';

    protected const INPUTS = [
        'app' => 'App name',
        'path' => 'The page: a path that starts with /',
        'rules' => 'Rules to try, a JSON object as a string. Left out: the rules applied now.',
    ];

    protected const RENAME = [
        'app' => 'name',
    ];
}
