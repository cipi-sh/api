<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('An app\'s WordPress: core, plugins and themes with the updates that wait, whether Cipi may update it (code kept in Git is updated by a deploy), its snapshots. (cipi wp status, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class WordpressStatusTool extends OpTool
{
    protected const OP = 'wp.status';

    protected const INPUTS = [
        'app' => 'App name',
    ];

    protected const RENAME = [
        'app' => 'name',
    ];
}
