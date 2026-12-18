<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('A domain: its users, and each DNS record — SPF, DKIM, DMARC — with what to publish and whether it is there. (cipi mailer domain show, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class MailerDomainShowTool extends OpTool
{
    protected const OP = 'mailer.domain.show';

    protected const INPUTS = [
        'domain' => 'The domain',
    ];
}
