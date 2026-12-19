<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('A bucket: objects, bytes, quota, its apps, its keys and their scopes, lifecycle rules, CORS origins, public or not and on which domain. (cipi storage bucket show, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class StorageBucketShowTool extends OpTool
{
    protected const OP = 'storage.bucket.show';

    protected const INPUTS = [
        'bucket' => 'The bucket\'s name',
    ];
}
