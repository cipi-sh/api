<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Which queries cost the time, by database and app: their shape, never their values — count, total and worst time, rows read for rows returned. (cipi db slowlog digest, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class DbSlowlogDigestTool extends OpTool
{
    protected const OP = 'slowlog.digest';

    protected const INPUTS = [
        'app' => 'Only this app\'s databases',
        'db' => 'Only this database',
        'range' => 'The period (default 24h)',
        'top' => 'How many rows in each list',
    ];
}
