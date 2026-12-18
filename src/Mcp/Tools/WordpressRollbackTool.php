<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Put a snapshot back — the last one, when none is named: the database and the files as they were. (cipi wp rollback, Cipi CLI ≥ 6.0.0; async job)')]
#[IsDestructive]
class WordpressRollbackTool extends OpTool
{
    protected const OP = 'wp.rollback';

    protected const INPUTS = [
        'app' => 'App name',
        'snapshot' => 'The snapshot\'s id (default: the last one)',
    ];

    protected const RENAME = [
        'app' => 'name',
    ];
}
