<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;

#[Description('Add a service from a preset and start it. Its ports are published on 127.0.0.1 only. An image that is not a preset is the server\'s shell. The job\'s output has the lines for the app\'s .env. (cipi docker add, Cipi CLI ≥ 6.0.0; async job)')]
class DockerAddTool extends OpTool
{
    protected const OP = 'docker.add';

    protected const INPUTS = [
        'name' => 'A name for the service: lower-case letters, digits and -',
        'preset' => 'What to run',
        'tag' => 'The image\'s tag, to pin a version',
        'memory' => 'Its memory limit: 256m, 1g (default 512m)',
        'cpus' => 'Its CPU limit: 0.5, 1, 2 (default 1)',
        'app' => 'The app it is for (shown beside it; its .env lines are printed)',
    ];
}
