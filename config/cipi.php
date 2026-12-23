<?php

return [
    'apps_json' => env('CIPI_APPS_JSON', '/etc/cipi/apps.json'),

    // Client IP allowlist for API + MCP (Cipi CLI ≥ 5.0.8). "*" or missing file = allow all.
    'panel_access_file' => '/etc/cipi/panel-access',
    'ip_whitelist_file' => env('CIPI_API_IP_WHITELIST', '/etc/cipi/api-ip-whitelist'),

    // Installable / assignable PHP versions (Cipi CLI ≥ 4.5.4 — Deployer 8 requires ≥ 8.3).
    // 7.4–8.2 (CipiValidationService::PHP_LEGACY) are not in it on purpose: where a server
    // still has them they are listed and reported, and never installed or assigned.
    // 8.6 needs Cipi ≥ 5.9.1 (CipiValidationService::PHP_MIN_CIPI): an older core refuses it.
    'php_versions' => ['8.3', '8.4', '8.5', '8.6'],

    // The audit trail (1.57.0): every request that changes something, reads a
    // secret or is refused, hash-chained in cipi_audit_log and sent to syslog
    // (cipi-api, authpriv) — Cipi ≥ 5.29.0 keeps a root copy of it.
    'audit' => [
        'retention_days' => (int) env('CIPI_AUDIT_RETENTION_DAYS', 365),
        'syslog' => (bool) env('CIPI_AUDIT_SYSLOG', true),
    ],

    /*
    | Canonical REST token abilities (ability => description).
    | Consumed by `php artisan cipi:token-abilities` — `cipi api token create` reads this list.
    */
    'token_abilities' => [
        'apps-view' => 'Read apps',
        'apps-create' => 'Create apps',
        'apps-edit' => 'Edit apps (includes webhook recreate, limits, JIT)',
        'apps-delete' => 'Delete apps',
        'apps-suspend' => 'Suspend / unsuspend apps',
        'apps-basicauth' => 'HTTP Basic Auth',
        'apps-env' => 'Read / update app .env keys',
        'apps-auth' => 'Manage shared auth.json (not HTTP Basic Auth)',
        'apps-artisan' => 'Run Artisan commands (async jobs)',
        'apps-run' => 'Run whitelisted non-interactive app commands (async)',
        'apps-deploy-config' => 'Read / update structured deploy.php options',
        'deploy-manage' => 'Deploy, rollback, unlock',
        'ssl-manage' => 'SSL certificates',
        'aliases-view' => 'Read aliases',
        'aliases-create' => 'Add aliases',
        'aliases-delete' => 'Remove aliases',
        'www-manage' => 'WWW / apex redirects',
        'dbs-view' => 'List databases; point-in-time recovery (state, bases, from when each database can be brought back); the slow query log and its digest',
        'dbs-create' => 'Create databases',
        'dbs-manage' => 'Backup, restore (file or uploaded dump), DB password, install engines, link to an app; point-in-time recovery on/off, bases, a database recovered to a moment into a new database (the job\'s output holds its password); the slow query log on/off',
        'dbs-download' => 'Download the dump of a backup, a whole database off the server (with dbs-manage) — full access does not include it: a token has it only when it names it',
        'php-view' => 'List installed PHP versions, the FrankenPHP build of each Octane app, the PHP an Octane app runs',
        'php-manage' => 'Install PHP versions, upgrade the FrankenPHP builds of Octane apps, put an Octane app on a PHP version, restart Octane',
        'ssh-view' => 'List SSH keys (cipi user); the port SSH answers on',
        'ssh-manage' => 'Add / remove SSH keys (cipi user); move the SSH port (two steps: both ports answer until the change is confirmed)',
        'services-view' => 'List system services, Valkey per app (who is on the shared instance, who has its own)',
        'services-manage' => 'Restart system services; give an app its own Valkey instance or move it back, empty the shared one; resize swap, turn it on and off, its swappiness; send a test line to the syslog server',
        'smtp-view' => 'View SMTP notification settings',
        'smtp-manage' => 'Configure SMTP, test, enable/disable',
        'health-view' => 'View app HTTP healthchecks',
        'health-manage' => 'Set / unset / run app HTTP healthchecks',
        'redirects-view' => 'View app + path redirects',
        'redirects-manage' => 'Manage app + path redirects',
        'proxies-view' => 'View prefix reverse proxies',
        'proxies-manage' => 'Manage prefix reverse proxies',
        'nginx-view' => 'View an app\'s own nginx directives and its page cache',
        'nginx-manage' => 'Replace or remove an app\'s own nginx directives (a subset of nginx\'s language; tested with nginx -t); turn its page cache on and off, empty it, set the paths it never caches; an app\'s own tracking parameters; warm its cache',
        'node-view' => 'View Node app status and runtimes',
        'node-manage' => 'Restart Node apps (blue/green)',
        'node-runtimes-manage' => 'Install / upgrade / remove Node runtimes, set the server default',
        'backups-view' => 'View backup destinations, profiles and runs',
        'backups-manage' => 'Run and verify backups, manage backup profiles',
        'search-view' => 'View Meilisearch status',
        'search-manage' => 'Enable / disable search per app',
        'packages-view' => 'View optional host packages catalog',
        'packages-manage' => 'Install and remove optional host packages (closed catalog: browsershot, ffmpeg, libreoffice, …)',
        'monitor-view' => 'View system monitor checks',
        'metrics-view' => 'Read metrics and health history: series, uptime, events, collector settings; traffic per app from nginx\'s logs (requests, bandwidth, statuses, top addresses)',
        'metrics-manage' => 'Metrics retention, healthcheck probe, collector on/off, heartbeat URL; request timing in the access logs on/off',
        'notifications-view' => 'View notification channels (no secrets), triggers, time zone and server name',
        'notifications-manage' => 'Add, change, test, enable/disable and remove notification channels; turn triggers on and off; set the time zone and the server name notifications use',
        'zt-view' => 'View Zero Trust status: Cloudflare Tunnel and the mesh network (Tailscale, NetBird)',
        'zt-manage' => 'Join and leave a mesh network (Tailscale, NetBird), close and reopen the SSH port and 80/443 to the world, Tailscale SSH — as strong as ssh-manage',
        'sync-manage' => 'Move apps to another server (cipi sync): send them from here to a host of your choosing, and trust another server\'s key so that it can send here — as strong as ssh-manage',
        'firewall-view' => 'View the firewall: UFW rules, fail2ban threshold and bans, CrowdSec state, allowlist and decisions; what nginx can be told it is behind (real-ip sources)',
        'firewall-manage' => 'Open ports, block addresses, unban, set the fail2ban threshold, turn CrowdSec on/off and edit its allowlist; say what nginx is behind — a proxy or balancer, a tunnel, a CDN, a list of addresses, the PROXY protocol',
        'disk-view' => 'View disk usage: server, apps, databases',
        'yml-view' => 'Read cipi.yml status and plan',
        'yml-manage' => 'Apply cipi.yml, turn auto-apply on/off',
        'shield-view' => 'View Shield per app (rate limits, IP rules, blocked paths, refused bots), the WAF: its state, what it refused, a request tried against it',
        'shield-manage' => 'Change an app\'s Shield and its WAF mode and exclusions; install, upgrade and restart the WAF engine, what nginx does when it does not answer',
        'secscan-view' => 'View the Security Scanner: each app\'s settings, reports, register of issues, errors read from its logs; the engines installed',
        'secscan-manage' => 'Turn the Security Scanner on and off per app, scan now (the pentest profile submits forms), mark issues, install and update the engines, set the WPScan token',
        'balancer-view' => 'View balancers: backends and their state, method, health checks, canary, routes, statistics',
        'balancer-manage' => 'Create, change and delete balancers; drain and return backends; maintenance; their certificates',
        'optimizer-view' => 'View the Optimizer per app: its rules, versions, translation memories, a page before and after',
        'optimizer-manage' => 'Apply and roll back an app\'s Optimizer rules, turn it on and off, edit translation memories, make WebP/AVIF copies, install nginx\'s JavaScript module',
        'analytics-view' => 'View analytics per app: requests, visitors, countries, client addresses, paths, referrers, for any period kept',
        'analytics-manage' => 'Turn analytics on and off per app, set what is kept and for how long, delete what was collected, download the country list',
        'wordpress-view' => 'View WordPress per app: core, plugins and themes with the updates that wait, snapshots',
        'wordpress-manage' => 'Update WordPress core, plugins and themes (with a snapshot), roll a snapshot back, make a one-time link into wp-admin as an administrator',
        'docker-view' => 'View Docker services: state, image, ports, limits, logs (the values of their variables stay hidden)',
        'docker-manage' => 'Install Docker; add services from the presets, start, stop, pull and remove them; read the values of their variables (passwords)',
        'mailer-view' => 'View the mail service: state, the checks of the server and of each domain\'s DNS, domains, users (never a password), the queue, the delivery log',
        'mailer-manage' => 'Install the mail service; set its ports, who reaches them and a relay; add and remove domains and users (a new password is shown once); send a test; flush and delete the queue',
        'storage-view' => 'View the S3 storage: buckets, what each holds, quotas, keys and their scopes (never a secret), lifecycle, CORS, what is public',
        'storage-manage' => 'Install the storage; create and delete buckets and keys (a new key\'s secret is shown once); link apps; set scopes, quotas, lifecycle and CORS; make a bucket public or put the S3 API on a domain',
        'status-view' => 'Server status; the state of encryption at rest, swap, whether the logs are copied to a syslog server',
        'aws-view' => 'View AWS on this server: EC2 or not, the account, the role, the metadata guard, the IAM policies to create, the RDS and ElastiCache instances; an app\'s SES identity (DKIM records, sandbox), S3 bucket, database on RDS, cache on ElastiCache and SQS queues, and what its code still needs',
        'aws-manage' => 'Set up AWS on the server (the role checked, a firewall rule letting only root use it); turn an app\'s SES mail, S3 storage, RDS database (copied there, or back to the server), ElastiCache cache and SQS queues on and off, copy its files to its bucket, rotate its access key — never delete an identity, a bucket, a database, a cache, a queue, an instance or AWS from the server',
        'serverless-view' => 'View Lambda on this server and for an app: the subnet, the NAT, the proxy; an app\'s mode, the version live and its release, the routes on Lambda, the certificate and CloudFront in primary mode, what the app still needs, the logs of its function, a serverless.yml for plain Bref',
        'serverless-manage' => 'Set up Lambda on the server; turn it on (offload or primary) and off for an app, change its settings, deploy to it, sync its .env, cut over to CloudFront and back — never run artisan on Lambda nor remove Lambda from the server',
        'audit-view' => 'Read the audit trail of the API: what was changed, read or refused through the panel, the API and MCP — by which token, from which address — and verify its hash chain',
        'updates-view' => 'View how the server updates Cipi: the release signature check, the delay, the trusted keys, what is waiting',
        'updates-manage' => 'Turn the release signature check and the update delay on or off (trusting the shipped keys takes their fingerprint)',
        'ip-whitelist-view' => 'View API IP whitelist',
        'ip-whitelist-manage' => 'Manage API IP whitelist',
        'mcp-access' => 'MCP server',
    ],

    /*
    | The abilities `*` does not cover (CipiNamedAbility): a token has them only when it names them, so no
    | token made before they existed can do what they allow. Cipi ≥ 6.0.5 leaves them out of a token made
    | without saying which abilities it is for.
    */
    'token_abilities_by_name' => ['dbs-download'],

    /*
    | Database dumps uploaded through the API (POST /api/dbs/uploads, Cipi CLI ≥ 5.9.0).
    | max_mb    largest dump accepted (the file as sent: .sql.gz or .sql)
    | chunk_mb  size of one piece; must fit upload_max_filesize / post_max_size (64M on a stock panel)
    | spool_mb  how much the uploads waiting to be restored may take together
    */
    'db_upload' => [
        'max_mb' => (int) env('CIPI_DB_UPLOAD_MAX_MB', 2048),
        'chunk_mb' => (int) env('CIPI_DB_UPLOAD_CHUNK_MB', 8),
        'spool_mb' => (int) env('CIPI_DB_UPLOAD_SPOOL_MB', 4096),
    ],

    /*
    | The dump of a finished backup, downloaded (GET /dbs/{name}/dumps/{job}; Cipi CLI ≥ 6.0.5).
    |
    | max_mb        largest dump: a request lasts 300 seconds at most, and nginx holds up to 1 GB for a slow
    |               client — past it the client's own speed counts
    | link_minutes  how long a link lasts, 1 to 60
    */
    'db_download' => [
        'max_mb' => (int) env('CIPI_DB_DOWNLOAD_MAX_MB', 1024),
        'link_minutes' => (int) env('CIPI_DB_DOWNLOAD_LINK_MINUTES', 5),
    ],

    'reserved_usernames' => [
        'root', 'admin', 'www', 'nginx', 'mysql', 'mariadb', 'redis',
        'git', 'deploy', 'cipi', 'ubuntu', 'debian', 'supervisor',
        'nobody', 'postfix', 'sshd', 'clamav', 'daemon', 'bin', 'sys',
    ],
];
