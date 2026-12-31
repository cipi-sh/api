<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;

#[Description('Install an application of the marketplace: the app, its database, what it needs on the server, its first deploy and its administrator. Tell the user first what "needs" of MarketplaceList would add to the server. The result of the job has the address and what to sign in with (a user name and a password, or an API key), shown only there. (cipi marketplace install, Cipi CLI ≥ 6.3.0; async job)')]
class MarketplaceInstallTool extends OpTool
{
    protected const OP = 'marketplace.install';

    protected const INPUTS = [
        'id' => 'Which application: an id of MarketplaceList',
        'domain' => 'Its domain',
        'app' => 'App name (default: the application\'s own, e.g. indiestats)',
        'admin_email' => 'The administrator\'s email, for the applications that sign in with one or keep one in their settings (default admin@<domain>)',
        'admin_user' => 'The administrator\'s user name, for the applications that sign in with one (default admin)',
        'php' => 'PHP version (default: the server\'s own when it runs on it)',
        'engine' => 'mariadb or pgsql, for the applications that take either',
        'sqlite' => 'Its database in a file of the app, for the applications that take one',
        'db_host' => 'The address of a database elsewhere',
        'db_port' => 'Its port',
        'db_name' => 'Its name',
        'db_user' => 'Its user',
        'db_password' => 'Its password',
        'imap_host' => 'For the applications whose "asks" has it (Roundcube): the server the mail is read from, host or host:port',
        'smtp_host' => 'The server it is sent through (default: the same host, port 587)',
        'ssl' => 'Install the certificate too: the domain has to point to the server already',
    ];

    protected const RENAME = [
        'app' => 'user',
    ];
}
