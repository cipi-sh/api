<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('The domains mail is sent for: selector, daily limit, sent today, users. (cipi mailer domain list, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class MailerDomainsTool extends OpTool
{
    protected const OP = 'mailer.domains';

    protected const INPUTS = [
    ];
}
