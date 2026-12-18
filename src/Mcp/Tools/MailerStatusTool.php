<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('The mail service: installed, running, its name and ports, who may reach them, the relay, how many domains and users, the queue, what was sent today. (cipi mailer status, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class MailerStatusTool extends OpTool
{
    protected const OP = 'mailer.status';

    protected const INPUTS = [
    ];
}
