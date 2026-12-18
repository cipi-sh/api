<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;

#[Description('A bucket, private: no key reaches it until one is allowed or an app linked. (cipi storage bucket create, Cipi CLI ≥ 6.0.0)')]
class StorageBucketCreateTool extends OpTool
{
    protected const OP = 'storage.bucket.create';

    protected const INPUTS = [
        'name' => 'The bucket\'s name: 3 to 63 lower-case letters, digits, - and .',
        'quota' => 'The most it may hold: 500M, 5G, 1T (default: no limit)',
        'max_objects' => 'The most objects it may hold (default: no limit)',
    ];
}
