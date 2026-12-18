<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Point-in-time recovery: on or off, the days kept, the binary log, and for each database from when it can be brought back. (cipi db pitr status, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class DbPitrStatusTool extends OpTool
{
    protected const OP = 'pitr.status';

    protected const INPUTS = [
    ];
}
