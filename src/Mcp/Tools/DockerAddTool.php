<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;

/**
 * An agent adds a preset, or one image with its port: Cipi writes its compose file (127.0.0.1, limits, its own
 * folder). A Compose project, a command, variables and registries stay the panel's and the API's.
 */
#[Description('Add a service and start it: a preset, or one image with the port it listens on. Its ports are published on 127.0.0.1 only, with a memory and CPU limit. The job\'s output has the ports, and for a preset the lines for the app\'s .env. (cipi docker add, Cipi CLI ≥ 6.0.0; async job)')]
class DockerAddTool extends OpTool
{
    protected const OP = 'docker.add';

    protected const INPUTS = [
        'name' => 'A name for the service: lower-case letters, digits and -',
        'preset' => 'What to run, from the presets — or leave it out and give image and port',
        'tag' => 'A preset\'s image tag, to pin a version',
        'image' => 'Any image instead of a preset: vendor/name:tag',
        'port' => 'With image: the port it listens on in its container (several with commas)',
        'volume' => 'With image: the folder of the container whose content is kept (/data)',
        'memory' => 'Its memory limit: 256m, 1g (default 512m)',
        'cpus' => 'Its CPU limit: 0.5, 1, 2 (default 1)',
        'app' => 'The app it is for (shown beside it; its .env lines are printed)',
    ];
}
