<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('The S3 storage of the server (Garage): installed, running, its endpoint, and every bucket — what it holds, its quota, who reaches it, public or not. (cipi storage status, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class StorageStatusTool extends OpTool
{
    protected const OP = 'storage.status';

    protected const INPUTS = [
    ];
}
