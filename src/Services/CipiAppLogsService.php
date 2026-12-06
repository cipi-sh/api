<?php

namespace CipiApi\Services;

/**
 * Reads app log snapshots matching `cipi app logs <app> [--type=T]` (non-blocking tail).
 */
class CipiAppLogsService
{
    /**
     * `app` is the application's own log, whatever the app is (Cipi 5.24.0);
     * each kind is also a type by its name. The CLI refuses the log of
     * another kind of app: so does this service, before the CLI is asked.
     */
    public const TYPES = ['all', 'app', 'nginx', 'php', 'worker', 'deploy', 'laravel', 'symfony', 'wordpress', 'node', 'rust', 'go'];

    /** The type that is the app's own log, by kind of app (`_app_log_own_type` in Cipi `lib/app.sh`). */
    public const OWN_TYPE = [
        'laravel' => 'laravel',
        'symfony' => 'symfony',
        'wordpress' => 'wordpress',
        'node' => 'node',
        'laravel-rust' => 'rust',
        'laravel-go' => 'go',
    ];

    public function __construct(
        protected CipiLogReader $logReader,
        protected CipiValidationService $validator,
        protected CipiCliService $cli,
    ) {}

    public function read(string $app, string $type = 'all', int $lines = CipiLogReader::DEFAULT_LINES): string
    {
        $type = strtolower($type);
        if (! in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException(
                'Invalid type. Allowed: ' . implode(', ', self::TYPES)
            );
        }

        if (! $this->validator->appExists($app)) {
            throw new \RuntimeException("App '{$app}' not found");
        }

        if ($error = $this->typeError($app, $type)) {
            throw new \InvalidArgumentException($error);
        }

        $patterns = $this->resolvePatterns($app, $type);
        $content = $this->logReader->tailViaSudo($patterns, $lines);

        if ($content === '') {
            return "No log output found for app '{$app}' (type: {$type}).";
        }

        return $content;
    }

    /**
     * @return array{
     *     app: string,
     *     type: string,
     *     page: int,
     *     per_page: int,
     *     available_types: list<string>,
     *     files: list<array{path: string, total_lines: int, page: int, per_page: int, total_pages: int, lines: list<string>}>,
     *     warnings?: list<string>
     * }
     */
    public function readPaginated(string $app, string $type = 'all', int $page = 1, int $perPage = CipiLogReader::DEFAULT_PER_PAGE): array
    {
        $type = strtolower($type);
        if (! in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException(
                'Invalid type. Allowed: ' . implode(', ', self::TYPES)
            );
        }

        if (! $this->validator->appExists($app)) {
            throw new \RuntimeException("App '{$app}' not found");
        }

        if ($error = $this->typeError($app, $type)) {
            throw new \InvalidArgumentException($error);
        }

        $page = $this->logReader->clampPage($page);
        $perPage = $this->logReader->clampPerPage($perPage);

        $files = $this->readPaginatedViaCli($app, $type, $page, $perPage);
        $warnings = [];

        // null: the CLI did not answer (not allowed, failed, an older core).
        // An empty list is its answer: the app has no log file of this type —
        // PHP creates php-fpm-error.log at its first error, Laravel its log at
        // its first entry. That is no reason to update the server, so it gets
        // no warning: `files` is empty and says it.
        if ($files === null) {
            $patterns = $this->resolvePatterns($app, $type);
            $files = $this->logReader->tailPaginatedViaSudo($patterns, $page, $perPage);

            if ($files === []) {
                $warnings[] = 'No log output returned. On the server run: sudo cipi self-update && sudo cipi api update, then test: sudo -u www-data sudo /usr/local/bin/cipi app logs read '
                    .$app.' --type='.$type.' --page=1 --per-page=20';
            }
        }

        $payload = [
            'app' => $app,
            'type' => $type,
            'page' => $page,
            'per_page' => $perPage,
            'available_types' => $this->availableTypes($app),
            // The type that is this app's own log (null for a custom app): what `app` reads.
            'app_log' => $this->ownType($app),
            'files' => $files,
        ];

        if ($warnings !== []) {
            $payload['warnings'] = $warnings;
        }

        return $payload;
    }

    /**
     * The files `cipi app logs read` gives — an empty list when the app has
     * none of this type — or null when the CLI did not answer.
     *
     * @return list<array{path: string, total_lines: int, page: int, per_page: int, total_pages: int, lines: list<string>}>|null
     */
    protected function readPaginatedViaCli(string $app, string $type, int $page, int $perPage): ?array
    {
        $command = 'app logs read '
            .escapeshellarg($app)
            .' --type='.$type
            .' --page='.$page
            .' --per-page='.$perPage;

        $result = $this->cli->run($command);
        $output = trim($result['output'] ?? '');

        if (! ($result['success'] ?? false)) {
            return null;
        }
        if ($output === '') {
            return [];
        }

        return $this->logReader->parsePaginatedOutput($output, $page, $perPage);
    }

    /**
     * The logs this app has, its own first (`app_log_types` in Cipi
     * `lib/app.sh`): a Node app has no PHP of its own, a WordPress app no
     * worker, an app without a repository no deploys.
     *
     * @return list<string>
     */
    public function availableTypes(string $app): array
    {
        if (! $this->validator->appExists($app)) {
            throw new \RuntimeException("App '{$app}' not found");
        }

        $kind = $this->validator->getAppKind($app);
        $types = [];
        if (isset(self::OWN_TYPE[$kind])) {
            $types[] = self::OWN_TYPE[$kind];
        }
        $types[] = 'nginx';
        if (! in_array($kind, ['node', 'laravel-rust', 'laravel-go'], true)) {
            $types[] = 'php';
        }
        if (in_array($kind, ['laravel', 'symfony', 'laravel-rust', 'laravel-go'], true)) {
            $types[] = 'worker';
        }
        $repository = (string) ($this->validator->getApps()[$app]['repository'] ?? '');
        if ($kind !== 'custom' || $repository !== '') {
            $types[] = 'deploy';
        }

        return $types;
    }

    /** `laravel`, `symfony`, `wordpress`, `node` or `rust` — null for a custom app, which has no log of its own. */
    public function ownType(string $app): ?string
    {
        return self::OWN_TYPE[$this->validator->getAppKind($app)] ?? null;
    }

    /** Why this app has no log of that type, or null. */
    public function typeError(string $app, string $type): ?string
    {
        if (! in_array($type, self::OWN_TYPE, true)) {
            return null;
        }
        // "laravel" was the name of the app's own log before each kind had one:
        // a client that was not updated still asks for it on a Symfony app,
        // and gets var/log as it did. Only the new names are strict.
        $own = $this->ownType($app);
        if ($type === $own || $type === 'laravel') {
            return null;
        }

        return "App '{$app}' is a ".$this->validator->getAppKind($app)." app: it has no {$type} log. Its types: all, app, "
            .implode(', ', $this->availableTypes($app)).'.';
    }

    /**
     * @return list<string>
     */
    protected function resolvePatterns(string $app, string $type): array
    {
        $home = '/home/' . $app;
        $logsDir = "{$home}/logs";
        $own = $this->ownPatterns($app);

        return match ($type) {
            'nginx' => ["{$logsDir}/nginx-*.log"],
            'php' => ["{$logsDir}/php-fpm-*.log"],
            'worker' => ["{$logsDir}/worker-*.log"],
            'deploy' => ["{$logsDir}/deploy.log"],
            'all' => array_values(array_unique([...array_filter($own, fn (string $p) => ! str_starts_with($p, "{$logsDir}/")), "{$logsDir}/*.log"])),
            // app, and the kinds by name: the app's own log, or ~/logs for a custom app.
            default => $own !== [] ? $own : ["{$logsDir}/*.log"],
        };
    }

    /**
     * Where each kind of app writes its own log (`_app_log_own_patterns` in Cipi `lib/app.sh`).
     *
     * @return list<string>
     */
    protected function ownPatterns(string $app): array
    {
        $home = '/home/' . $app;
        $docroot = trim((string) ($this->validator->getApps()[$app]['docroot'] ?? ''), '/');

        return match ($this->validator->getAppKind($app)) {
            'laravel' => ["{$home}/shared/storage/logs/*.log"],
            'symfony' => ["{$home}/shared/var/log/*.log"],
            // WordPress's debug.log is in its content folder: web/app for Bedrock, public/content
            // for Radicle, whose Acorn also logs to shared/storage/logs.
            'wordpress' => [
                match ($docroot) {
                    'web' => "{$home}/current/web/app/debug.log",
                    'public' => "{$home}/current/public/content/debug.log",
                    default => "{$home}/current/wp-content/debug.log",
                },
                ...($docroot === 'public' ? ["{$home}/shared/storage/logs/*.log"] : []),
                "{$home}/logs/wordpress*.log",
            ],
            'node' => ["{$home}/logs/node-*.log"],
            'laravel-rust' => ["{$home}/logs/node-*.log", "{$home}/shared/storage/logs/*.log"],
            'laravel-go' => ["{$home}/logs/node-*.log", "{$home}/shared/storage/logs/*.log"],
            default => [],
        };
    }
}
