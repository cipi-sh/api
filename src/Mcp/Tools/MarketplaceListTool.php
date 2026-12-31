<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;

#[Description('The applications Cipi installs ready to use (WordPress, Matomo, Moodle, MediaWiki, IndieStats, Hackly…): what each is for, its PHP and its database, and what it needs on the server, installed already or not. (cipi marketplace list, Cipi CLI ≥ 6.3.0; read-only)')]
class MarketplaceListTool extends OpTool
{
    protected const OP = 'marketplace.list';
}
