<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('The buckets and their totals. (cipi storage bucket list, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class StorageBucketsTool extends OpTool
{
    protected const OP = 'storage.buckets';

    protected const INPUTS = [
    ];
}
