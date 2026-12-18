<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Every WordPress on the server: its version, what is behind. (cipi wp list, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class WordpressListTool extends OpTool
{
    protected const OP = 'wp.list';

    protected const INPUTS = [
    ];
}
