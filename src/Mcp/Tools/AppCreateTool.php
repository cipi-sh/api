<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Mcp\Support\McpArgValidator;
use CipiApi\Services\CipiJobService;
use CipiApi\Services\CipiValidationService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Create a new app: Laravel (default), custom (SFTP/classic deploy), Node frontend (spa/static/ssr via node/framework, Cipi 5.4.0+), or — with framework, Cipi 5.23.0+ — WordPress (wordpress), Symfony (symfony) with zero-downtime releases from Git, Laravel Rust (laravel-rust, experimental) or, with Cipi 5.25.0+, Laravel Go (laravel-go, experimental). Optional env label (production by default, e.g. staging; Cipi 5.8.0+ reads cipi-<env>.yml before cipi.yml). Validates domain/username/PHP/env synchronously and dispatches async job. Returns job_id for polling. The job result reports repository_access: whether the deploy key can read the repository (Cipi 5.6.0+).')]
class AppCreateTool extends Tool
{
    public function __construct(
        protected CipiJobService $jobs,
        protected CipiValidationService $validator,
    ) {}

    public function handle(Request $request): Response
    {
        [$user, $error] = McpArgValidator::requiredString($request, 'user');
        if ($error !== null) {
            return $error;
        }
        [$domain, $error] = McpArgValidator::requiredString($request, 'domain');
        if ($error !== null) {
            return $error;
        }

        $repositoryRaw = $request->get('repository');
        $repository = is_string($repositoryRaw) ? trim($repositoryRaw) : $repositoryRaw;
        if ($repository === '') {
            $repository = null;
        }
        $custom = (bool) $request->get('custom', false);
        $hasRepo = $repository !== null && $repository !== '';
        $branch = $request->get('branch');
        if ($branch === null && $hasRepo) {
            $branch = 'main';
        }
        $docroot = $request->get('docroot');
        $engineRaw = $request->get('engine');
        $engine = is_string($engineRaw) && $engineRaw !== '' ? $engineRaw : null;
        $octaneRaw = $request->get('octane');
        // Environment label (Cipi 5.8.0+): passed only when given, production otherwise.
        $envRaw = $request->get('env');
        $env = is_string($envRaw) && trim($envRaw) !== '' ? trim($envRaw) : null;

        // Node frontend app (Cipi 5.4.0+): node=spa|static|ssr and/or framework preset.
        $node = is_string($request->get('node')) && $request->get('node') !== '' ? $request->get('node') : null;
        $framework = is_string($request->get('framework')) && $request->get('framework') !== '' ? $request->get('framework') : null;
        // A framework that is WordPress or Symfony is a PHP app; laravel-rust is a Node-family server (Cipi 5.23.0+).
        $phpFw = $this->validator->phpFramework($framework);
        $isRust = $this->validator->isCompiledFramework($framework);   // Laravel Rust or Laravel Go
        $goMain = is_string($request->get('go_main')) && trim($request->get('go_main')) !== '' ? trim($request->get('go_main')) : null;
        $isNode = $node !== null || ($framework !== null && $phpFw === null);
        $noDb = (bool) $request->get('no_db', false);
        // A public repository that is not yours (Cipi 5.24.0+): read over https, no key, no webhook.
        $publicRepo = $request->get('public') === true;
        $rustQueue = is_bool($request->get('queue')) ? $request->get('queue') : null;
        $rustScheduler = is_bool($request->get('scheduler')) ? $request->get('scheduler') : null;
        $ssr = $request->get('ssr') === true;
        // Symfony: true → the async transport; a string → the transports it names.
        $worker = $request->get('worker');
        $worker = $worker === true ? 'async' : (is_string($worker) && trim($worker) !== '' ? trim($worker) : null);
        // No version asked: the server's PHP (`cipi app create` without --php), as on POST /api/apps.
        $php = $isNode || ! is_string($request->get('php')) || $request->get('php') === '' ? null : $request->get('php');

        if ($err = $this->validator->usernameError($user ?? '')) {
            return Response::text("Error: {$err}");
        }
        // Cipi 5.26.0+: directories shared between releases beyond what the type shares, and
        // how a deploy of an app with a server of its own moves to the new release.
        $sharedDirs = '';
        if ($request->get('shared_dirs') !== null) {
            $sharedDirs = $this->validator->sharedDirsNormalize($request->get('shared_dirs'), $sharedErr);
            if ($sharedDirs === null) {
                return Response::text("Error: {$sharedErr}");
            }
            if ($sharedDirs !== '' && $custom && $phpFw === null) {
                return Response::text("Error: shared_dirs is for apps deployed in releases: Laravel, Symfony, WordPress, Laravel Rust, Laravel Go and Node (a custom app's folder is the app)");
            }
        }
        $switch = null;
        if (is_string($request->get('switch')) && trim($request->get('switch')) !== '') {
            $switch = $this->validator->switchNormalize($request->get('switch'));
            if ($switch === null) {
                return Response::text('Error: switch is bluegreen (the new release starts beside the one serving) or recreate (the one serving stops first)');
            }
            if (! ($isRust || $node === 'ssr')) {
                return Response::text('Error: switch is for apps that run a server of their own: node ssr, Laravel Rust, Laravel Go');
            }
        }
        if (($sharedDirs !== '' || $switch === 'recreate') && $this->validator->coreOlderThan('5.26.0')) {
            return Response::text('Error: shared_dirs and switch need Cipi 5.26.0+ on the server (cipi self-update)');
        }
        if ($publicRepo && ! $hasRepo) {
            return Response::text("Error: public is for an app with a repository");
        }
        if ($publicRepo && $this->validator->coreOlderThan('5.24.0')) {
            return Response::text('Error: A public repository that is not yours needs Cipi 5.24.0+ on the server (cipi self-update)');
        }
        if ($err = $this->validator->domainError($domain ?? '')) {
            return Response::text("Error: {$err}");
        }
        if ($err = $this->validator->phpInstalledError($php)) {
            return Response::text("Error: {$err}");
        }
        if ($err = $this->validator->engineError($engine)) {
            return Response::text("Error: {$err}");
        }
        if ($err = $this->validator->octaneError($octaneRaw)) {
            return Response::text("Error: {$err}");
        }
        if ($err = $this->validator->envError($env)) {
            return Response::text("Error: {$err}");
        }
        if ($engine !== null) {
            $engine = $this->validator->normalizeEngine($engine);
        }
        $octane = $this->validator->normalizeOctane($octaneRaw);
        // A database made with a custom or a Node app, and linked to it (Cipi 5.18.0+).
        $db = is_string($request->get('db')) && trim($request->get('db')) !== '' ? trim($request->get('db')) : null;
        if ($err = $this->validator->appDbError($db, $phpFw ?? ($isNode ? 'node' : ($custom ? 'custom' : 'laravel')))) {
            return Response::text("Error: {$err}");
        }
        // The app's database when it is not one of this server's (Cipi 6.3.0+): the checks of POST /api/apps.
        $fields = ['engine' => $engine, 'db' => $db, 'no_db' => $noDb];
        foreach (CipiValidationService::DB_ELSEWHERE_FIELDS as $k) {
            $fields[$k] = $request->get($k);
        }
        $elsewhere = $this->validator->databaseElsewhere($fields, $phpFw ?? ($isRust ? $framework : ($custom ? 'custom' : ($isNode ? 'node' : 'laravel'))));
        if ($elsewhere['error'] !== null) {
            return Response::text("Error: {$elsewhere['error']}");
        }
        if ($phpFw !== null || $isRust) {
            $err = $this->validator->frameworkAppError([
                'framework' => $framework, 'custom' => $custom, 'octane' => $octane, 'node' => $node,
                'repository' => $repository, 'docroot' => $docroot, 'engine' => $engine, 'db' => $db, 'no_db' => $noDb,
                'php' => $isRust ? $request->get('php') : null, 'queue' => $rustQueue, 'scheduler' => $rustScheduler,
                'ssr' => $ssr, 'worker' => $worker, 'go_main' => $goMain,
                'node_version' => $request->get('node_version'), 'build' => $request->get('build'), 'start' => $request->get('start'),
                'output' => $request->get('output'), 'health_path' => $request->get('health_path'),
            ]);
            if ($err !== null) {
                return Response::text("Error: {$err}");
            }
        } elseif ($rustQueue !== null || $rustScheduler !== null || $ssr) {
            return Response::text('Error: queue, scheduler and ssr are for Laravel Rust and Laravel Go apps (framework: laravel-rust, laravel-go); a Symfony app takes worker and scheduler');
        } elseif ($goMain !== null) {
            return Response::text('Error: go_main is for Laravel Go apps (framework: laravel-go)');
        } elseif ($worker !== null) {
            return Response::text('Error: worker is for Symfony apps (framework: symfony)');
        } elseif ($noDb && ! $isNode && ! $custom) {
            return Response::text('Error: no_db is for apps that take db: a Laravel app is created with its own database');
        }
        if ($custom) {
            // The engine of a custom app is the one of its database, when it is created with one.
            $engine = $db !== null ? $engine : null;
            if ($octane !== null) {
                return Response::text('Error: Octane is only available for Laravel apps (not custom)');
            }
        }

        $nodeVersion = $build = $start = $output = $healthPath = null;
        if ($isNode) {
            if ($custom || $octane !== null) {
                return Response::text('Error: A Node app cannot be combined with custom or octane');
            }
            if ($engine !== null && $db === null && ! $isRust) {
                return Response::text("Error: engine names the engine of a database: pass db with it to create one with the Node app (Cipi 5.18.0+), or use DbCreate after creation.");
            }
            if (! $hasRepo) {
                return Response::text('Error: repository is required for Node apps');
            }
            $nodeVersion = is_string($request->get('node_version')) && $request->get('node_version') !== '' ? $request->get('node_version') : null;
            $build = is_string($request->get('build')) && $request->get('build') !== '' ? $request->get('build') : null;
            $start = is_string($request->get('start')) && $request->get('start') !== '' ? $request->get('start') : null;
            $output = is_string($request->get('output')) && $request->get('output') !== '' ? $request->get('output') : null;
            $healthPath = is_string($request->get('health_path')) && $request->get('health_path') !== '' ? $request->get('health_path') : null;
            foreach ([
                $this->validator->nodeModeError($node),
                $isRust ? null : $this->validator->nodeFrameworkError($framework),
                $this->validator->nodeVersionError($nodeVersion),
                $this->validator->nodeCommandError($build, 'build command'),
                $this->validator->nodeCommandError($start, 'start command'),
                $this->validator->nodeOutputError($output),
                $healthPath !== null ? $this->validator->routePathError($healthPath) : null,
            ] as $err) {
                if ($err !== null) {
                    return Response::text("Error: {$err}");
                }
            }
        }

        // Laravel asset build run inside every deploy (Cipi 5.6.0+)
        $nodeBuild = is_string($request->get('node_build')) && $request->get('node_build') !== '' ? $request->get('node_build') : null;
        if ($nodeBuild !== null) {
            if ($custom || $isNode) {
                return Response::text("Error: node_build is for Laravel apps (Node apps take 'build'; custom apps have no build step)");
            }
            if ($err = $this->validator->nodeBuildError($nodeBuild)) {
                return Response::text("Error: {$err}");
            }
        }

        if (! $custom && ! $isNode && ! $hasRepo) {
            return Response::text('Error: repository is required for Laravel apps (set custom=true for SFTP-only apps without Git)');
        }
        if ($docroot && ! preg_match('/^[a-zA-Z0-9_\-\/]+$/', $docroot)) {
            return Response::text('Error: Invalid docroot format. Use alphanumeric characters, dashes, underscores, and slashes only.');
        }
        if ($this->validator->appExists($user)) {
            return Response::text("Error: App '{$user}' already exists");
        }
        $usedBy = $this->validator->domainUsedBy($domain);
        if ($usedBy) {
            return Response::text("Error: Domain '{$domain}' is already used by app '{$usedBy}'");
        }

        $params = compact('user', 'domain', 'repository', 'branch', 'php', 'custom', 'docroot', 'engine', 'octane');
        if ($nodeBuild !== null) {
            $params['node_build'] = $nodeBuild;
        }
        if ($env !== null) {
            $params['env'] = $env;
        }
        if ($db !== null) {
            $params['db'] = $db;
        }
        if ($phpFw !== null) {
            $params['framework'] = $phpFw;
        }
        if ($isNode) {
            $params += array_filter([
                'node' => $node,
                'framework' => $framework,
                'node_version' => $nodeVersion,
                'build' => $build,
                'start' => $start,
                'output' => $output,
                'health_path' => $healthPath,
            ], fn ($v) => $v !== null);
        }
        $flagNames = [
            'node_version' => 'node-version',
            'health_path' => 'health-path',
            'node_build' => 'node-build',
        ];
        $args = ['app create'];
        if ($custom) {
            $args[] = '--custom';
        }
        if ($octane !== null) {
            $args[] = '--octane=' . escapeshellarg($octane);
        }
        if ($noDb) {
            $args[] = '--no-db';
        }
        if ($publicRepo) {
            $args[] = '--public';
        }
        if ($isRust && $rustQueue === false) {
            $args[] = '--no-queue';
        }
        if ($isRust && $rustScheduler === false) {
            $args[] = '--no-scheduler';
        }
        if ($isRust && $ssr) {
            $args[] = '--ssr';
        }
        if ($goMain !== null) {
            $args[] = '--go-main=' . escapeshellarg($goMain);
        }
        if ($phpFw === 'symfony' && $worker !== null) {
            $args[] = '--worker=' . escapeshellarg($worker);
        }
        if ($phpFw === 'symfony' && $rustScheduler === true) {
            $args[] = '--scheduler';
        }
        if ($sharedDirs !== '') {
            $args[] = '--shared-dirs=' . escapeshellarg($sharedDirs);
        }
        if ($switch === 'recreate') {
            $args[] = '--switch=recreate';
        }
        foreach ($params as $k => $v) {
            if ($k === 'custom' || $k === 'octane') {
                continue;
            }
            if ($v !== null && $v !== '') {
                $args[] = '--' . ($flagNames[$k] ?? $k) . '=' . escapeshellarg((string) $v);
            }
        }

        $job = $this->jobs->dispatch('app-create', implode(' ', array_merge($args, $elsewhere['flags'])), $params + $elsewhere['params'], $elsewhere['secret']);
        return Response::text("Job dispatched: {$job->id} (status: pending). Poll JobShow with id {$job->id} for result.");
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'user' => $schema->string()->description('App username (slug, 3-32 lowercase alphanumeric)')->required(),
            'domain' => $schema->string()->description('Primary domain')->required(),
            'repository' => $schema->string()->description('Git repository URL (SSH). Required for Laravel, Node, WordPress, Symfony and Laravel Rust apps; optional for custom apps (omit for SFTP-only / no Git, aligned with Cipi 4.4.4+)'),
            'branch' => $schema->string()->description('Git branch when a repository is set (default: main). Omitted when no repository (SFTP-only custom apps)'),
            'php' => $schema->string()->description("PHP version: 8.3, 8.4, 8.5 or 8.6, installed on the server (PhpList). Omit it for the server's PHP"),
            'custom' => $schema->boolean()->description('Create a custom (non-Laravel) app with classic deploy (no zero-downtime)'),
            'docroot' => $schema->string()->description('Document root path for custom apps (e.g. dist, www, public). Default: /'),
            'engine' => $schema->string()->description('Database engine for Laravel apps: mariadb (default) or pgsql. Requires Cipi 4.8+ and installed engine. With db: the engine of that database.'),
            'db' => $schema->string()->description('Custom, Node, WordPress, Symfony and Laravel Rust apps (Cipi 5.18.0+): the name of a new database to create with the app and link to it — user of the same name, generated password in the job result. A Laravel app always gets its own database; a WordPress and a Laravel Rust app get one named like the app unless no_db.'),
            'sqlite' => $schema->boolean()->description('The app\'s database is an SQLite file in shared/, kept across deploys (Laravel, Symfony, Laravel Rust, Laravel Go; Cipi 6.3.0+). What a Laravel app gets by itself on a server without a database server.'),
            'db_host' => $schema->string()->description('The app\'s database is one elsewhere, a managed one or another server\'s (Laravel, WordPress, Symfony, Laravel Rust, Laravel Go; Cipi 6.3.0+): its address, a name or an IPv4. db_password is required with it; engine names MySQL/MariaDB or PostgreSQL (from the port when omitted). Cipi creates nothing there: the database has to exist, and the connection is tried before the app is made.'),
            'db_port' => $schema->integer()->description('With db_host: the port (3306, or 5432 on PostgreSQL)'),
            'db_name' => $schema->string()->description('With db_host: the database (default: the app\'s name)'),
            'db_user' => $schema->string()->description('With db_host: the user (default: the database\'s name)'),
            'db_password' => $schema->string()->description('With db_host: the user\'s password. It goes into the app\'s .env and is not shown with the job.'),
            'db_ssl' => $schema->boolean()->description('With db_host, a Laravel app on MySQL/MariaDB: connect over TLS, checked against the public CAs'),
            'db_check' => $schema->boolean()->description('With db_host: false creates the app without trying the connection first'),
            'no_db' => $schema->boolean()->description('No database with the app (WordPress, Symfony, Laravel Rust, custom, Node). Not with db.'),
            'public' => $schema->boolean()->description('The repository is a public one that is not yours (Cipi 5.24.0+): read over https, no deploy key and no webhook on it, so the app deploys by hand (AppDeploy) and never on push.'),
            'queue' => $schema->boolean()->description('Laravel Rust and Laravel Go apps: false for no queue worker (on by default)'),
            'scheduler' => $schema->boolean()->description('Laravel Rust and Laravel Go apps: false for no scheduler (on by default). Symfony apps: true for a worker on the Scheduler transport, scheduler_default (off by default)'),
            'ssr' => $schema->boolean()->description('Laravel Rust and Laravel Go apps: Inertia server-side rendering, a Node process beside the app. Laravel Rust: one app per server; Laravel Go: each app on a port of its own.'),
            'go_main' => $schema->string()->description('Laravel Go apps (Cipi 5.25.0+): the main package when it is not the repository\'s root, e.g. ./cmd/server'),
            'worker' => $schema->string()->description('Symfony apps: Messenger transports to run a worker for, separated by commas (async, or high,async). Off by default.'),
            'octane' => $schema->boolean()->description('Serve Laravel via Octane (FrankenPHP) instead of PHP-FPM. Requires Cipi 5.0+, laravel/octane in the repo. Not compatible with custom apps.'),
            'node' => $schema->string()->description('Create a Node frontend app: spa, static or ssr (Cipi 5.4.0+). Not compatible with custom/octane/engine/php.'),
            'framework' => $schema->string()->description('Node framework preset: next, nuxt, sveltekit, astro, remix or vite (fills mode/build/start/output defaults). Or an app type of its own (Cipi 5.23.0+, repository required): wordpress (zero-downtime releases from Git; docroot web for Bedrock, public for Radicle from Cipi 5.27.0; MySQL/MariaDB), symfony (releases, Doctrine migrations; db to create a database), laravel-rust (Laravel for Rust, compiled on deploy, blue/green; experimental), laravel-go (Laravel for Go, the same way with go build; Cipi 5.25.0+; experimental).'),
            'node_version' => $schema->string()->description('Node major for the app (even LTS major, e.g. 22 or 24)'),
            'build' => $schema->string()->description('Node build command (npm/npx/yarn/pnpm/bun/node + args)'),
            'start' => $schema->string()->description('Start command for ssr apps (Node runner + args, e.g. "npm run start")'),
            'output' => $schema->string()->description('Build output directory for spa/static apps (e.g. dist)'),
            'health_path' => $schema->string()->description('Health path for ssr apps (blue/green switch checks it, default /)'),
            'node_build' => $schema->string()->description('Laravel apps: asset build run inside every deploy before the release goes live, e.g. "npm ci && npm run build" (npm/npx/yarn/pnpm/bun/node; && and ; allowed). Cipi 5.6.0+.'),
            'env' => $schema->string()->description('Environment label (Cipi 5.8.0+): lowercase letters, digits, - and _, max 32 chars, e.g. production (default when omitted) or staging. Cipi reads cipi-<env>.yml (or .yaml) before cipi.yml for the app.'),
            'shared_dirs' => $schema->string()->description('Cipi 5.26.0+: directories the app writes to while it runs, kept in shared/ and linked into every release, beyond what the type shares (storage/ for Laravel, Laravel Rust and Laravel Go; var/log and var/sessions for Symfony; the uploads for WordPress), separated by commas: public/uploads,var/data. Not for custom apps.'),
            'switch' => $schema->string()->description('Cipi 5.26.0+, apps with a server of their own (node ssr, laravel-rust, laravel-go): bluegreen (default — the new release starts beside the one serving) or recreate (the serving release stops first: for an app that cannot run twice, e.g. on an SQLite file or a fixed port; the site answers 502 for the seconds in between).'),
        ];
    }
}
