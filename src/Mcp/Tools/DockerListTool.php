<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Docker installed or not, and every service: state, image, the ports it answers on 127.0.0.1, limits. (cipi docker list, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class DockerListTool extends OpTool
{
    protected const OP = 'docker.list';

    protected const INPUTS = [
    ];
}
