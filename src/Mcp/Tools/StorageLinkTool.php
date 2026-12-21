<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;

#[Description('Give an app a key of its own on a bucket, and AWS_* in its .env. Several apps can share one bucket, each with its own key. (cipi storage link, Cipi CLI ≥ 6.0.0)')]
class StorageLinkTool extends OpTool
{
    protected const OP = 'storage.link';

    protected const INPUTS = [
        'bucket' => 'The bucket\'s name',
        'app' => 'App name',
        'scope' => 'read, write or read-write (default read-write)',
    ];

    protected const RENAME = [
        'app' => 'name',
    ];
}
