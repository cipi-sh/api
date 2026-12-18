<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('The deliveries: when, from, to, sent / deferred / bounced, the receiving server\'s answer — and totals by domain. No message\'s content is kept. (cipi mailer log, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class MailerLogTool extends OpTool
{
    protected const OP = 'mailer.log';

    protected const INPUTS = [
        'lines' => 'How many deliveries (default 100)',
        'domain' => 'Only this domain',
        'hours' => 'How many hours back (default 24)',
    ];
}
