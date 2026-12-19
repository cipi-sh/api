<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('What waits to be delivered: sender, recipients, the reason of the last attempt. (cipi mailer queue, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class MailerQueueTool extends OpTool
{
    protected const OP = 'mailer.queue';

    protected const INPUTS = [
    ];
}
