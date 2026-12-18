<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Can this server deliver — outbound port 25, its name, reverse DNS, certificate, blocklists — and is each domain\'s DNS right: SPF, DKIM, DMARC, with the record to publish. (cipi mailer check, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class MailerCheckTool extends OpTool
{
    protected const OP = 'mailer.check';

    protected const INPUTS = [
        'domain' => 'Only this domain (default: the server, and every domain)',
    ];
}
