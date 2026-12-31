<?php

namespace CipiApi\Services;

use CipiApi\Exceptions\AppsJsonUnreadableException;

class CipiValidationService
{
    /**
     * PHP versions a core learned after the list in config/cipi.php was written:
     * version => the first Cipi release whose `cipi php install` accepts it.
     */
    public const PHP_MIN_CIPI = ['8.6' => '5.9.1'];

    /**
     * Versions Cipi installed before 4.5.4 and no longer does (Deployer 8
     * needs PHP 8.3). A server set up back then can still have them, with apps
     * on them: they are listed and reported, and an app keeps the one it has,
     * but none can be installed or given to an app.
     */
    public const PHP_LEGACY = ['7.4', '8.0', '8.1', '8.2'];

    public function __construct(protected ?CipiVersionService $cipiVersion = null) {}

    public function getApps(): array
    {
        $path = config('cipi.apps_json', '/etc/cipi/apps.json');

        $json = $this->readAppsJson($path);
        if ($json === null) {
            throw new AppsJsonUnreadableException($path);
        }

        return json_decode($json, true) ?: [];
    }

    protected function readAppsJson(string $path): ?string
    {
        if (! file_exists($path)) {
            return null;
        }

        if (is_readable($path)) {
            $content = file_get_contents($path);
            return $content !== false ? $content : null;
        }

        return $this->readViaSudo($path);
    }

    protected function readViaSudo(string $path): ?string
    {
        $escaped = escapeshellarg($path);
        $output = [];
        exec("sudo /bin/cat {$escaped} 2>/dev/null", $output, $exitCode);

        return $exitCode === 0 ? implode("\n", $output) : null;
    }

    public function appExists(string $name): bool
    {
        return array_key_exists($name, $this->getApps());
    }

    public function isValidUsername(string $name): bool
    {
        return $this->usernameError($name) === null;
    }

    public function usernameError(string $name): ?string
    {
        if (strlen($name) < 3 || strlen($name) > 32) {
            return 'Username must be 3-32 characters long';
        }
        if (! preg_match('/^[a-z][a-z0-9]*$/', $name)) {
            return 'Username must start with a lowercase letter and contain only lowercase letters and numbers';
        }
        $reserved = config('cipi.reserved_usernames', []);
        if (in_array($name, $reserved, true)) {
            return "Username '{$name}' is reserved by the system";
        }
        return null;
    }

    public function isValidDomain(string $domain): bool
    {
        return $this->domainError($domain) === null;
    }

    public function domainError(string $domain): ?string
    {
        if (strlen($domain) === 0) {
            return 'Domain is required';
        }
        if (strlen($domain) > 253) {
            return 'Domain must be at most 253 characters';
        }
        // Wildcard primary domains (*.example.com) are supported since Cipi 5.1.1.
        $host = str_starts_with($domain, '*.') ? substr($domain, 2) : $domain;
        if (! preg_match(
            '/^[a-zA-Z0-9]([a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?(\.[a-zA-Z0-9]([a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?)*\.[a-zA-Z]{2,}$/',
            $host
        )) {
            return "Invalid domain format '{$domain}'. Must be a valid FQDN (e.g. app.example.com) or wildcard (*.example.com)";
        }
        return null;
    }

    public function isValidPhpVersion(?string $version): bool
    {
        return $this->phpVersionError($version) === null;
    }

    public function phpVersionError(?string $version): ?string
    {
        if ($version === null || $version === '') {
            return null;
        }
        $allowed = config('cipi.php_versions', []);
        if (! in_array($version, $allowed, true)) {
            if (in_array($version, self::PHP_LEGACY, true)) {
                return "PHP {$version} is a legacy version: an app that already runs on it keeps it, but it can no longer be installed or assigned (Deployer 8 needs PHP 8.3+). Allowed: " . implode(', ', $allowed);
            }

            return "Invalid PHP version '{$version}'. Allowed: " . implode(', ', $allowed);
        }

        return $this->phpCoreError($version);
    }

    /**
     * A version in the list that the installed core is known not to accept yet.
     * A core whose version cannot be read is let through: the worst that
     * follows is a job that fails with the CLI's own "Invalid PHP version".
     */
    protected function phpCoreError(string $version): ?string
    {
        $minimum = self::PHP_MIN_CIPI[$version] ?? null;
        if ($minimum === null) {
            return null;
        }
        $installed = ($this->cipiVersion ??= new CipiVersionService)->installed();
        if ($installed === null || version_compare($installed, $minimum, '>=')) {
            return null;
        }

        return "PHP {$version} needs Cipi {$minimum}+ — this server runs Cipi {$installed}. Run: cipi self-update";
    }

    /**
     * Whether a PHP version appears installed on this host (binary or FPM tree).
     *
     * Must stay open_basedir-safe: the API FPM pool only allows the app root,
     * /tmp, /etc/cipi, /proc, /usr/local/bin — not /usr/bin or /etc/php.
     * Bare is_file()/is_dir() on those paths emit E_WARNING which Laravel
     * converts to ErrorException → HTTP 500 "Server Error" on
     * POST /api/php/install and app create/edit PHP checks.
     */
    public function isPhpInstalled(string $version): bool
    {
        if (! preg_match('/^\d+\.\d+$/', $version)) {
            return false;
        }

        $bin = "/usr/bin/php{$version}";
        $dir = "/etc/php/{$version}";

        if ($this->pathWithinOpenBasedir($bin) && @is_file($bin)) {
            return true;
        }
        if ($this->pathWithinOpenBasedir($dir) && @is_dir($dir)) {
            return true;
        }

        // Shell test is not subject to PHP open_basedir (API FPM pool).
        $output = [];
        $code = 1;
        @exec(
            'test -e ' . escapeshellarg($bin) . ' -o -d ' . escapeshellarg($dir),
            $output,
            $code,
        );

        return $code === 0;
    }

    /**
     * Whether PHP may stat/read {@see $path} without triggering open_basedir errors.
     */
    protected function pathWithinOpenBasedir(string $path): bool
    {
        $basedir = ini_get('open_basedir');
        if (! is_string($basedir) || $basedir === '') {
            return true;
        }

        $path = str_replace('\\', '/', $path);
        foreach (explode(PATH_SEPARATOR, $basedir) as $allowed) {
            $allowed = rtrim(str_replace('\\', '/', $allowed), '/');
            if ($allowed === '') {
                continue;
            }
            if ($path === $allowed || str_starts_with($path, $allowed . '/')) {
                return true;
            }
        }

        return false;
    }

    public function phpInstalledError(?string $version): ?string
    {
        if ($version === null || $version === '') {
            return null;
        }
        if ($err = $this->phpVersionError($version)) {
            return $err;
        }
        if (! $this->isPhpInstalled($version)) {
            return "PHP {$version} is not installed on this server. Install it first (cipi php install {$version}).";
        }

        return null;
    }

    /**
     * Drop edit fields that match the current app state (avoids no-op CLI side effects).
     *
     * @param  array<string, mixed>  $fields
     * @return array<string, string>
     */
    public function filterUnchangedAppEditFields(string $name, array $fields): array
    {
        $apps = $this->getApps();
        $current = $apps[$name] ?? [];
        $out = [];

        foreach ($fields as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $value = is_string($value) ? trim($value) : (string) $value;
            if ($value === '') {
                continue;
            }
            $cur = trim((string) ($current[$key] ?? ''));
            if ($key === 'env' && $cur === '') {
                // Missing on cores < 5.8.0 and on apps created before: production.
                $cur = 'production';
            }
            if ($value === $cur) {
                continue;
            }
            $out[$key] = $value;
        }

        return $out;
    }

    /**
     * Returns the app name using this domain, or null if free.
     */
    public function domainUsedBy(string $domain, ?string $excludeApp = null): ?string
    {
        foreach ($this->getApps() as $appName => $app) {
            if ($excludeApp && $appName === $excludeApp) {
                continue;
            }
            if (($app['domain'] ?? '') === $domain) {
                return $appName;
            }
            if (in_array($domain, $app['aliases'] ?? [], true)) {
                return $appName;
            }
        }
        return null;
    }

    public function getAppAliases(string $name): array
    {
        $apps = $this->getApps();
        return $apps[$name]['aliases'] ?? [];
    }

    public function getAppDomain(string $name): ?string
    {
        $apps = $this->getApps();
        return $apps[$name]['domain'] ?? null;
    }

    public function isSuspended(string $name): bool
    {
        $apps = $this->getApps();
        $value = $apps[$name]['suspended'] ?? false;

        return $value === true || $value === 'true' || $value === 1 || $value === '1';
    }

    public function isBasicAuthEnabled(string $name): bool
    {
        $apps = $this->getApps();

        return ($apps[$name]['basic_auth'] ?? '') === 'true';
    }

    public function isCustomApp(string $name): bool
    {
        $apps = $this->getApps();
        $value = $apps[$name]['custom'] ?? false;

        return $value === true || $value === 'true' || $value === 1 || $value === '1';
    }

    /**
     * App kind: `node` (runtime: node), `custom` (non-Laravel PHP/static), or `laravel`.
     * Cipi stores `custom: true` on Node apps too, so `node` is checked first.
     */
    public function getAppType(string $name): string
    {
        if ($this->isNodeApp($name)) {
            return 'node';
        }

        return $this->isCustomApp($name) ? 'custom' : 'laravel';
    }

    /**
     * What an app is, in one word — as `cipi app run --commands <app>` and
     * `cipi app logs` tell it (Cipi 5.24.0): `laravel`, `wordpress`,
     * `symfony`, `laravel-rust`, `node` or `custom`.
     */
    public function getAppKind(string $name): string
    {
        $framework = $this->getAppFramework($name);
        if ($framework !== null) {
            return $framework;
        }
        if ($this->isNodeApp($name)) {
            return 'node';
        }

        return $this->isCustomApp($name) ? 'custom' : 'laravel';
    }

    /**
     * Whether the installed core is known to be older than $minimum — for a
     * flag an older CLI would not know. False where no version service was
     * given (the CLI then answers for itself).
     */
    public function coreOlderThan(string $minimum): bool
    {
        return $this->cipiVersion !== null && ! $this->cipiVersion->atLeast($minimum);
    }

    /** The app this one is the preview of (`cipi preview`, Cipi 5.24.0), or null. */
    public function getPreviewOf(string $name): ?string
    {
        $v = $this->getApps()[$name]['preview_of'] ?? null;

        return is_string($v) && $v !== '' ? $v : null;
    }

    /** A public repository that is not the server's to administer (`--public`, Cipi 5.24.0): no webhook, deploys by hand. */
    public function isPublicRepository(string $name): bool
    {
        $v = $this->getApps()[$name]['git_public'] ?? false;

        return $v === true || $v === 'true';
    }

    /** Whether a push deploys by itself (`cipi app webhook auto`, Cipi 5.24.0): on unless turned off. */
    public function isWebhookAuto(string $name): bool
    {
        return ($this->getApps()[$name]['webhook_auto'] ?? 'on') !== 'off';
    }

    /**
     * Environment label of an app (Cipi 5.8.0, `env` in apps.json): `production`
     * when the projection has no key (older cores) or an empty one.
     */
    public function getAppEnv(string $name): string
    {
        $apps = $this->getApps();
        $env = $apps[$name]['env'] ?? null;

        return is_string($env) && $env !== '' ? $env : 'production';
    }

    /**
     * Validate an environment label for app create/edit (`cipi app create|edit --env`):
     * lowercase letters, digits, '-' and '_', 32 characters at most — the CLI's own rule.
     */
    public function envError(?string $env): ?string
    {
        if ($env === null || $env === '') {
            return null;
        }
        if (! preg_match('/^[a-z0-9][a-z0-9_-]{0,31}$/', $env)) {
            return "Invalid env '{$env}'. Use lowercase letters, digits, '-' and '_' (max 32 chars), such as production or staging";
        }

        return null;
    }

    /** The Cipi that takes `cipi app create --db=NAME`. */
    public const APP_DB_MIN_CIPI = '5.18.0';

    /**
     * A database made with the app (`db` of POST /api/apps → `--db=NAME`):
     * for a custom or a Node app. A Laravel app is created with its own.
     *
     * @param  'laravel'|'custom'|'node'  $kind
     */
    public function appDbError(?string $db, string $kind): ?string
    {
        if ($db === null || $db === '') {
            return null;
        }
        if ($kind === 'laravel') {
            return "'db' is for custom and Node apps: a Laravel app is created with its own database, named like the app. One more for it, afterwards: POST /api/dbs with `app`.";
        }
        if (! preg_match('/^[a-z][a-z0-9_]{1,63}$/', $db)) {
            return "Invalid db '{$db}'. A database name: lowercase letters, digits and '_', starting with a letter (2-64 characters)";
        }
        if ($this->cipiVersion !== null && ! $this->cipiVersion->atLeast(self::APP_DB_MIN_CIPI)) {
            return "'db' needs Cipi " . self::APP_DB_MIN_CIPI . '+ on the server (cipi self-update). Until then: create the app, then POST /api/dbs.';
        }

        return null;
    }

    /** The Cipi that makes an app on SQLite or on a database elsewhere (`--sqlite`, `--db-host=`). */
    public const DB_ELSEWHERE_MIN_CIPI = '6.3.0';

    /** The server's own list of public CAs, for a database that wants TLS. */
    public const SYSTEM_CA_FILE = '/etc/ssl/certs/ca-certificates.crt';

    /** The fields of POST /api/apps that {@see databaseElsewhere()} reads. */
    public const DB_ELSEWHERE_FIELDS = ['sqlite', 'db_host', 'db_port', 'db_name', 'db_user', 'db_password', 'db_ssl', 'db_check'];

    /**
     * An app whose database is not one of this server's: `sqlite`, or `db_host` with the
     * login. What `cipi app create` checks itself is checked here first, so that a wrong
     * field is an answer and not a job that fails. The connection is tried by Cipi, in the job.
     *
     * @param  array<string, mixed>  $f  the request's fields ({@see DB_ELSEWHERE_FIELDS}, `engine` normalized, `db`, `no_db`)
     * @param  string  $kind  laravel, wordpress, symfony, laravel-rust, laravel-go, custom or node
     * @return array{error: ?string, flags: list<string>, params: array<string, mixed>, secret: ?string}
     */
    public function databaseElsewhere(#[\SensitiveParameter] array $f, string $kind): array
    {
        $no = static fn (?string $error): array => ['error' => $error, 'flags' => [], 'params' => [], 'secret' => null];
        $text = static fn (string $k): string => isset($f[$k]) && is_scalar($f[$k]) ? trim((string) $f[$k]) : '';
        $sqlite = filter_var($f['sqlite'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $host = $text('db_host');
        $password = isset($f['db_password']) && is_string($f['db_password']) ? $f['db_password'] : '';

        if (! $sqlite && $host === '') {
            foreach (['db_port', 'db_name', 'db_user', 'db_password'] as $k) {
                if (($f[$k] ?? null) !== null && $f[$k] !== '') {
                    return $no("'{$k}' goes with 'db_host': the address of the database");
                }
            }

            return $no(null);
        }
        if ($sqlite && $host !== '') {
            return $no("'sqlite' and 'db_host' exclude each other");
        }
        $field = $sqlite ? 'sqlite' : 'db_host';
        if (in_array($kind, ['custom', 'node'], true)) {
            return $no("'{$field}' is for the apps whose .env Cipi writes: Laravel, WordPress, Symfony, Laravel Rust and Laravel Go");
        }
        if ($text('db') !== '' || filter_var($f['no_db'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return $no("'{$field}' excludes 'db' (a new database on this server) and 'no_db'");
        }
        if ($this->cipiVersion !== null && ! $this->cipiVersion->atLeast(self::DB_ELSEWHERE_MIN_CIPI)) {
            return $no("'{$field}' needs Cipi " . self::DB_ELSEWHERE_MIN_CIPI . '+ on the server (cipi self-update)');
        }
        if ($sqlite) {
            return $kind === 'wordpress'
                ? $no("WordPress runs on MySQL or MariaDB, not on SQLite: 'db_host' for one elsewhere")
                : ['error' => null, 'flags' => ['--sqlite'], 'params' => ['sqlite' => true], 'secret' => null];
        }

        $engine = $text('engine');
        $port = $text('db_port');
        if (preg_match('/^([^:]+):([0-9]{1,5})$/', $host, $m) && $port === '') {
            [$host, $port] = [$m[1], $m[2]];
        }
        if (! preg_match('/^[A-Za-z0-9_]([A-Za-z0-9._-]{0,251}[A-Za-z0-9])?$/D', $host)) {
            return $no("Invalid 'db_host': a name or an IPv4 address, without a scheme");
        }
        if ($port !== '' && (! preg_match('/^[0-9]{1,5}$/D', $port) || (int) $port < 1 || (int) $port > 65535)) {
            return $no("Invalid 'db_port'");
        }
        $name = $text('db_name');
        if ($name !== '' && ! preg_match('/^[A-Za-z0-9_][A-Za-z0-9_$.-]{0,63}$/D', $name)) {
            return $no("Invalid 'db_name'");
        }
        $user = $text('db_user');
        if ($user !== '' && ! preg_match('/^[^\s\x00-\x1f\x7f\'"\\\\`#]{1,128}$/Du', $user)) {
            return $no("Invalid 'db_user'");
        }
        if ($password === '') {
            return $no("'db_password' is required with 'db_host'");
        }
        if (strlen($password) > 256 || preg_match('/[\x00-\x1f\x7f]/', $password)) {
            return $no("Invalid 'db_password': 256 characters at most, on one line");
        }
        if ($kind === 'wordpress' && ($engine === 'pgsql' || ($engine === '' && $port === '5432'))) {
            return $no('WordPress runs on MySQL/MariaDB only');
        }
        if ($kind === 'wordpress' && str_contains($password, "'") && str_contains($password, '"')) {
            return $no("A 'db_password' with both ' and \" cannot be written in WordPress's .env: give the user another one");
        }
        $ssl = filter_var($f['db_ssl'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($ssl && ($kind !== 'laravel' || $engine === 'pgsql' || ($engine === '' && $port === '5432'))) {
            return $no("'db_ssl' is for Laravel apps on MySQL or MariaDB (PostgreSQL uses TLS by itself when the server offers it)");
        }
        $check = ! array_key_exists('db_check', $f) || $f['db_check'] === null || filter_var($f['db_check'], FILTER_VALIDATE_BOOLEAN);

        $flags = ['--db-host=' . escapeshellarg($host)];
        $params = ['db_host' => $host];
        foreach (['db_port' => $port, 'db_name' => $name, 'db_user' => $user] as $k => $v) {
            if ($v !== '') {
                $flags[] = '--' . str_replace('_', '-', $k) . '=' . escapeshellarg($v);
                $params[$k] = $v;
            }
        }
        // Never on the command line: every local user reads it there.
        $flags[] = '--db-password-stdin';
        if ($ssl) {
            $flags[] = '--db-ssl-ca=' . escapeshellarg(self::SYSTEM_CA_FILE);
            $params['db_ssl'] = true;
        }
        if (! $check) {
            $flags[] = '--db-no-check';
            $params['db_check'] = false;
        }

        return ['error' => null, 'flags' => $flags, 'params' => $params, 'secret' => $password];
    }

    /**
     * Where an app's database is when it was not made on this server (`db_at`, Cipi CLI ≥
     * 6.3.0): `sqlite` or `external`. Null: this server's, as for every app before.
     */
    public function getDbAt(string $name): ?string
    {
        $at = $this->getApps()[$name]['db_at'] ?? null;

        return in_array($at, ['sqlite', 'external'], true) ? $at : null;
    }

    /**
     * The application of the marketplace an app was installed from (Cipi CLI ≥ 6.3.0), with
     * the user name of its administrator. Null for every other app.
     *
     * @return array{id: string, login: ?string}|null
     */
    public function getMarketplace(string $name): ?array
    {
        $app = $this->getApps()[$name] ?? [];
        $id = $app['marketplace'] ?? null;
        if (! is_string($id) || $id === '') {
            return null;
        }
        $login = $app['marketplace_login'] ?? null;

        return ['id' => $id, 'login' => is_string($login) && $login !== '' ? $login : null];
    }

    public function isForceHttps(string $name): bool
    {
        $apps = $this->getApps();
        $value = $apps[$name]['force_https'] ?? false;

        return $value === true || $value === 'true' || $value === 1 || $value === '1';
    }

    /**
     * Database engine for a Laravel app (`mariadb` / `pgsql`), or null when unset (e.g. custom apps).
     */
    public function getAppEngine(string $name): ?string
    {
        $apps = $this->getApps();
        $engine = $apps[$name]['engine'] ?? null;
        if (! is_string($engine) || $engine === '') {
            return null;
        }

        return $this->normalizeEngine($engine) ?? $engine;
    }

    /**
     * WWW redirect mode from apps.json: `to-root`, `from-root`, or null when none.
     */
    public function getWwwRedirect(string $name): ?string
    {
        $apps = $this->getApps();
        $mode = $apps[$name]['www_redirect'] ?? null;
        if ($mode === 'to-root' || $mode === 'from-root') {
            return $mode;
        }

        return null;
    }

    /**
     * Structured www/apex status for an app (derived from domain + www_redirect).
     *
     * @return array{app: string, primary: string, apex: string, www: string, redirect: string|null}
     */
    public function getWwwStatus(string $name): array
    {
        $primary = $this->getAppDomain($name) ?? '';
        [$apex, $www] = $this->resolveWwwPair($primary);

        return [
            'app' => $name,
            'primary' => $primary,
            'apex' => $apex,
            'www' => $www,
            'redirect' => $this->getWwwRedirect($name),
        ];
    }

    /**
     * @return array{0: string, 1: string} [apex, www]
     */
    public function resolveWwwPair(string $primary): array
    {
        if (str_starts_with(strtolower($primary), 'www.')) {
            $www = $primary;
            $apex = substr($primary, 4);

            return [$apex, $www];
        }

        return [$primary, $primary !== '' ? 'www.' . $primary : ''];
    }

    public function engineError(?string $engine): ?string
    {
        if ($engine === null || $engine === '') {
            return null;
        }
        if ($this->normalizeEngine($engine) === null) {
            return "Invalid engine '{$engine}'. Allowed: mariadb, pgsql";
        }

        return null;
    }

    /**
     * Normalize CLI/API engine aliases to `mariadb` or `pgsql`.
     */
    public function normalizeEngine(?string $engine): ?string
    {
        if ($engine === null || $engine === '') {
            return null;
        }

        return match (strtolower(trim($engine))) {
            'mariadb', 'mysql' => 'mariadb',
            'pgsql', 'postgres', 'postgresql' => 'pgsql',
            default => null,
        };
    }

    /**
     * Octane server for an app (`frankenphp`), or null when the app uses PHP-FPM.
     */
    public function getAppOctane(string $name): ?string
    {
        $apps = $this->getApps();
        $octane = $apps[$name]['octane'] ?? null;
        if (! is_string($octane) || $octane === '') {
            return null;
        }

        return $this->normalizeOctane($octane) ?? $octane;
    }

    public function getAppOctanePort(string $name): ?int
    {
        $apps = $this->getApps();
        $port = $apps[$name]['octane_port'] ?? null;
        if ($port === null || $port === '') {
            return null;
        }
        if (! is_numeric($port)) {
            return null;
        }

        return (int) $port;
    }

    /**
     * Validate optional Octane flag/server. Accepts bool-ish true or `frankenphp`.
     */
    public function octaneError(mixed $octane): ?string
    {
        if ($octane === null || $octane === '' || $octane === false || $octane === 0 || $octane === '0') {
            return null;
        }
        if ($this->normalizeOctane($octane) === null) {
            $label = is_scalar($octane) ? (string) $octane : gettype($octane);

            return "Invalid octane '{$label}'. Allowed: true, frankenphp";
        }

        return null;
    }

    /**
     * Normalize API/CLI Octane values to `frankenphp`, or null when disabled.
     */
    public function normalizeOctane(mixed $octane): ?string
    {
        if ($octane === null || $octane === '' || $octane === false || $octane === 0 || $octane === '0' || $octane === 'false' || $octane === 'off' || $octane === 'no') {
            return null;
        }
        if ($octane === true || $octane === 1 || $octane === '1' || $octane === 'true' || $octane === 'on' || $octane === 'yes') {
            return 'frankenphp';
        }
        if (! is_string($octane)) {
            return null;
        }

        return match (strtolower(trim($octane))) {
            'frankenphp' => 'frankenphp',
            default => null,
        };
    }

    /**
     * Whether the app is a Node frontend app (Cipi 5.4.0, `runtime: node`).
     */
    public function isNodeApp(string $name): bool
    {
        $apps = $this->getApps();

        return ($apps[$name]['runtime'] ?? '') === 'node';
    }

    /** A Laravel Rust app: in the Node family, compiled with the server's Rust (Cipi CLI ≥ 5.23.0). */
    public function isRustApp(string $name): bool
    {
        return $this->getAppFramework($name) === self::RUST_FRAMEWORK;
    }

    /** A Laravel Go app: in the Node family, compiled with the server's Go (Cipi CLI ≥ 5.25.0). */
    public function isGoApp(string $name): bool
    {
        return $this->getAppFramework($name) === self::GO_FRAMEWORK;
    }

    /** Laravel Rust or Laravel Go: the app is a binary Cipi builds, with its commands compiled in. */
    public function isCompiledApp(string $name): bool
    {
        return $this->isCompiledFramework($this->getAppFramework($name));
    }

    /**
     * `shared_dirs` as the CLI takes it (Cipi CLI ≥ 5.26.0): a list, or a string with
     * commas — "public/uploads,var/data" — or "" / "none" / [] for only what the type
     * shares. Returns the comma list, or null with $error set. What overlaps what the
     * type shares (storage/, var/log…) is the CLI's to say, in its words.
     *
     * @param  string|list<string>|null  $value
     */
    public function sharedDirsNormalize(string|array|null $value, ?string &$error = null): ?string
    {
        $error = null;
        if ($value === null) {
            return '';
        }
        $parts = is_array($value) ? $value : explode(',', $value);
        if (count($parts) === 1 && in_array(trim((string) $parts[0]), ['', 'none'], true)) {
            return '';
        }
        $out = [];
        foreach ($parts as $d) {
            if (! is_string($d)) {
                $error = 'shared_dirs: directories as strings';

                return null;
            }
            $d = preg_replace('#^(\./)+#', '', rtrim(trim($d), '/'));
            if ($d === '') {
                continue;
            }
            $bad = ! preg_match('#^[A-Za-z0-9_][A-Za-z0-9._/-]{0,120}$#', $d) || str_contains($d, '..') || str_contains($d, '//');
            foreach (explode('/', $d) as $seg) {
                if ($seg === '.' || $seg === '.ssh' || $seg === 'node_modules' || $seg === 'vendor' || str_starts_with($seg, '.git') || str_starts_with($seg, '.env')) {
                    $bad = true;
                }
            }
            if ($bad) {
                $error = "shared_dirs: '{$d}' is not a directory inside the repository (e.g. public/uploads)";

                return null;
            }
            $out[] = $d;
        }
        if (count($out) > 10) {
            $error = 'shared_dirs: at most 10 directories';

            return null;
        }

        return implode(',', array_values(array_unique($out)));
    }

    /**
     * Whether the app is deployed in releases, with directories to share between them:
     * Laravel (Octane too), Symfony, WordPress, Laravel Rust, Laravel Go and Node — not a
     * custom app, whose folder is the app itself.
     */
    public function takesSharedDirs(string $name): bool
    {
        $app = $this->getApps()[$name] ?? null;
        if (! is_array($app)) {
            return false;
        }
        $custom = ($app['custom'] ?? false) === true || ($app['custom'] ?? '') === 'true';

        return ! $custom || $this->isNodeApp($name) || $this->getAppFramework($name) !== null;
    }

    /** The directories shared beyond what the type shares, as apps.json keeps them. @return list<string> */
    public function getSharedDirs(string $name): array
    {
        $app = $this->getApps()[$name] ?? [];
        $raw = $this->isNodeApp($name) && ! $this->isCompiledApp($name)
            ? ($app['node_shared_dirs'] ?? '')
            : ($app['shared_dirs'] ?? '');

        return array_values(array_filter(explode(',', is_string($raw) ? $raw : ''), fn ($d) => $d !== ''));
    }

    /**
     * `switch` (Cipi CLI ≥ 5.26.0): how a deploy of an app with a server of its own
     * moves to the new release — "bluegreen" (the default) or "recreate" (the serving
     * release stops first). Null for anything else.
     */
    public function switchNormalize(?string $value): ?string
    {
        return match (strtolower(trim((string) $value))) {
            'bluegreen', 'blue-green', 'blue/green', 'default' => 'bluegreen',
            'recreate', 'stop-start', 'stop-then-start' => 'recreate',
            default => null,
        };
    }

    /** An app with a server of its own: Node SSR, Laravel Rust, Laravel Go. */
    public function hasOwnServer(string $name): bool
    {
        return $this->isNodeApp($name) && $this->getNodeMode($name) === 'ssr';
    }

    /** bluegreen | recreate for an app with a server of its own, null for the others. */
    public function getAppSwitch(string $name): ?string
    {
        if (! $this->hasOwnServer($name)) {
            return null;
        }

        return ($this->getApps()[$name]['node_switch'] ?? '') === 'recreate' ? 'recreate' : 'bluegreen';
    }

    /**
     * Node mode for a Node app (`spa`, `static`, `ssr`), or null.
     */
    public function getNodeMode(string $name): ?string
    {
        if (! $this->isNodeApp($name)) {
            return null;
        }
        $apps = $this->getApps();
        $mode = $apps[$name]['node_mode'] ?? null;

        return is_string($mode) && $mode !== '' ? $mode : null;
    }

    /**
     * Node major for an app (Node apps, or Laravel apps pinned via `cipi app edit --node-version=`).
     */
    public function getNodeVersion(string $name): ?string
    {
        $apps = $this->getApps();
        $version = $apps[$name]['node_version'] ?? null;

        return is_string($version) && $version !== '' ? $version : null;
    }

    /**
     * App redirect object from apps.json (`cipi redirect set`), or null.
     */
    public function getAppRedirect(string $name): ?array
    {
        $apps = $this->getApps();
        $redirect = $apps[$name]['redirect'] ?? null;

        return is_array($redirect) && $redirect !== [] ? $redirect : null;
    }

    /**
     * Path redirects from apps.json (`cipi redirect add`).
     */
    public function getAppRedirects(string $name): array
    {
        $apps = $this->getApps();
        $redirects = $apps[$name]['redirects'] ?? [];

        return is_array($redirects) ? array_values($redirects) : [];
    }

    /**
     * Prefix proxies from apps.json (`cipi proxy add`).
     */
    public function getAppProxies(string $name): array
    {
        $apps = $this->getApps();
        $proxies = $apps[$name]['proxies'] ?? [];

        return is_array($proxies) ? array_values($proxies) : [];
    }

    /**
     * Validate a Node mode for app create/edit (`spa`, `static`, `ssr`).
     */
    public function nodeModeError(?string $mode): ?string
    {
        if ($mode === null || $mode === '') {
            return null;
        }
        if (! in_array($mode, ['spa', 'static', 'ssr'], true)) {
            return "Invalid node mode '{$mode}'. Allowed: spa, static, ssr";
        }

        return null;
    }

    /**
     * Validate a Node framework preset.
     */
    /** WordPress, Symfony and Laravel Rust apps: `cipi app create --framework=…` (Cipi CLI ≥ 5.23.0). */
    public const APP_FRAMEWORKS_MIN_CIPI = '5.23.0';

    /** PHP frameworks deployed in releases: a `framework` that is not a Node preset. */
    public const PHP_FRAMEWORKS = ['wordpress', 'symfony'];

    public const RUST_FRAMEWORK = 'laravel-rust';

    /** Laravel Go apps: `cipi app create --framework=laravel-go` (Cipi CLI ≥ 5.25.0). */
    public const GO_FRAMEWORK = 'laravel-go';

    public const GO_MIN_CIPI = '5.25.0';

    /**
     * WordPress laid out by the docroot: none for classic WordPress, web for Bedrock (Cipi 5.23.0+),
     * public for Radicle (WordPress in public/wp, the content in public/content).
     */
    public const WORDPRESS_DOCROOTS = ['web' => 'Bedrock', 'public' => 'Radicle'];

    /** Radicle: `cipi app create --framework=wordpress --docroot=public`. */
    public const RADICLE_MIN_CIPI = '5.27.0';

    /** The main package of a Laravel Go app when it is not the repository's root: `./cmd/server`. */
    public const GO_MAIN_PATTERN = '/^\.\/[A-Za-z0-9_][A-Za-z0-9_.\/-]{0,127}$/';

    /** `wordpress` or `symfony` when the request names one, null otherwise. */
    public function phpFramework(mixed $framework): ?string
    {
        return is_string($framework) && in_array($framework, self::PHP_FRAMEWORKS, true) ? $framework : null;
    }

    public function isRustFramework(mixed $framework): bool
    {
        return $framework === self::RUST_FRAMEWORK;
    }

    public function isGoFramework(mixed $framework): bool
    {
        return $framework === self::GO_FRAMEWORK;
    }

    /**
     * Laravel Rust or Laravel Go: an app compiled at every deploy into a binary
     * that serves HTTP itself, in the Node family (blue/green), with a queue
     * worker, a scheduler and Inertia SSR of its own.
     */
    public function isCompiledFramework(mixed $framework): bool
    {
        return $this->isRustFramework($framework) || $this->isGoFramework($framework);
    }

    /** What is wrong with a `go_main`, or null: `.` or a directory of the repository, `./cmd/server`. */
    public function goMainError(mixed $main): ?string
    {
        if ($main === null || $main === '' || $main === '.') {
            return null;
        }
        if (! is_string($main) || ! preg_match(self::GO_MAIN_PATTERN, $main) || str_contains($main, '..')) {
            return "Invalid 'go_main': the main package as a directory of the repository, e.g. ./cmd/server";
        }

        return null;
    }

    public function frameworkLabel(string $framework): string
    {
        return ['wordpress' => 'WordPress', 'symfony' => 'Symfony', self::RUST_FRAMEWORK => 'Laravel Rust', self::GO_FRAMEWORK => 'Laravel Go'][$framework] ?? $framework;
    }

    /**
     * What a WordPress, a Symfony or a Laravel Rust app may be created with: the checks
     * `cipi app create` makes, before a job is queued. $f holds the request's fields
     * (`framework`, `custom`, `octane` normalized, `node`, `repository`, `docroot`, `engine`
     * normalized, `db`, `no_db`, `php`, and the Node fields). Null for any other framework.
     */
    public function frameworkAppError(array $f): ?string
    {
        $framework = $f['framework'] ?? null;
        $phpFw = $this->phpFramework($framework);
        // Laravel Rust and Laravel Go take the same things; what differs is said by name.
        $rust = $this->isCompiledFramework($framework);
        if ($phpFw === null && ! $rust) {
            return null;
        }
        $label = $this->frameworkLabel((string) $framework);
        $minCipi = $this->isGoFramework($framework) ? self::GO_MIN_CIPI : self::APP_FRAMEWORKS_MIN_CIPI;
        if ($this->cipiVersion !== null && ! $this->cipiVersion->atLeast($minCipi)) {
            return "A {$label} app needs Cipi {$minCipi}+ on the server (cipi self-update).";
        }
        if (isset($f['go_main']) && $f['go_main'] !== '' && $f['go_main'] !== null) {
            if (! $this->isGoFramework($framework)) {
                return "'go_main' is for Laravel Go apps";
            }
            if ($err = $this->goMainError($f['go_main'])) {
                return $err;
            }
        }
        $filled = static fn (string $k): bool => isset($f[$k]) && $f[$k] !== '' && $f[$k] !== false;
        if ($filled('custom') || $filled('octane')) {
            return "A {$label} app cannot be combined with custom or octane";
        }
        if (! $filled('repository')) {
            return "repository is required for {$label} apps: each deploy is a release of it. A site uploaded over SFTP, with no repository, is a custom app (custom: true).";
        }
        $noDb = $filled('no_db');
        if ($noDb && $filled('db')) {
            return "'db' and 'no_db' exclude each other";
        }
        if ($rust) {
            if ($filled('node') && $f['node'] !== 'ssr') {
                return "A {$label} app is a server: 'node' does not apply (it is created as ssr)";
            }
            foreach (['start', 'output'] as $k) {
                if ($filled($k)) {
                    return "'{$k}' is not for {$label} apps: the app starts the binary Cipi builds";
                }
            }
            if ($filled('php')) {
                return "PHP version does not apply to {$label} apps";
            }
            if ($noDb && $filled('engine')) {
                return "'engine' names the engine of the app's database: not with 'no_db'";
            }
            if ($filled('worker')) {
                return "'worker' is for Symfony apps (a {$label} app has 'queue')";
            }

            return null;
        }
        if ($filled('node')) {
            return "'node' is for Node apps: a {$label} app is served by PHP-FPM";
        }
        foreach (['node_version', 'build', 'start', 'output', 'health_path'] as $k) {
            if ($filled($k)) {
                return "'{$k}' requires a Node app (a {$label} app takes 'node_build' for its assets)";
            }
        }
        if (array_key_exists('queue', $f) && $f['queue'] !== null) {
            return "'queue' is for Laravel Rust and Laravel Go apps (a Symfony app takes 'worker')";
        }
        if ($filled('ssr')) {
            return "'ssr' is for Laravel Rust and Laravel Go apps";
        }
        // Symfony: Messenger workers and the Scheduler's, made with the app.
        if ($phpFw !== 'symfony') {
            if ($filled('worker')) {
                return "'worker' is for Symfony apps";
            }
            if (array_key_exists('scheduler', $f) && $f['scheduler'] !== null) {
                return "'scheduler' is for Symfony, Laravel Rust and Laravel Go apps: WordPress's cron already runs from the app's crontab";
            }
        } elseif ($filled('worker') && ! preg_match('/^[A-Za-z0-9_][A-Za-z0-9_.-]{0,62}(,[A-Za-z0-9_][A-Za-z0-9_.-]{0,62}){0,7}$/', (string) $f['worker'])) {
            return "Invalid 'worker': Messenger transport names separated by commas, e.g. async or high,async";
        }
        if ($phpFw === 'wordpress') {
            if ($filled('engine') && $f['engine'] !== 'mariadb') {
                return 'WordPress runs on MySQL/MariaDB only: leave engine out, or send mariadb';
            }
            $docroot = $filled('docroot') ? trim((string) $f['docroot'], '/') : '';
            if ($docroot !== '' && ! isset(self::WORDPRESS_DOCROOTS[$docroot])) {
                return "A WordPress app is served from the root of its repository, from web (Bedrock) or from public (Radicle): docroot 'web' or 'public'";
            }
            if ($docroot === 'public' && $this->cipiVersion !== null && ! $this->cipiVersion->atLeast(self::RADICLE_MIN_CIPI)) {
                return 'A Radicle app (docroot public) needs Cipi '.self::RADICLE_MIN_CIPI.'+ on the server (cipi self-update).';
            }
        } elseif ($noDb && $filled('engine')) {
            // A Symfony app has a database named after it unless no_db: engine alone names its engine.
            return "'engine' names the engine of the app's database: not with 'no_db'";
        }

        return null;
    }

    /**
     * The framework of an app made with one: `wordpress`, `symfony` or `laravel-rust`.
     * Null for Laravel, custom and Node apps (a Node preset is `node_framework`, not a type).
     */
    public function getAppFramework(string $name): ?string
    {
        $app = $this->getApps()[$name] ?? [];
        $fw = $app['framework'] ?? null;
        if ($this->phpFramework($fw) !== null) {
            return $fw;
        }

        $nodeFw = $app['node_framework'] ?? null;

        return $this->isCompiledFramework($nodeFw) ? $nodeFw : null;
    }

    public function nodeFrameworkError(?string $framework): ?string
    {
        if ($framework === null || $framework === '') {
            return null;
        }
        if (! in_array($framework, ['next', 'nuxt', 'sveltekit', 'astro', 'remix', 'vite'], true)) {
            return "Invalid framework '{$framework}'. Allowed: next, nuxt, sveltekit, astro, remix, vite";
        }

        return null;
    }

    /**
     * Validate a Node major (even LTS majors only, e.g. 22, 24).
     * `default` is accepted for app edit (follow the server default again).
     */
    public function nodeVersionError(?string $version, bool $allowDefault = false): ?string
    {
        if ($version === null || $version === '') {
            return null;
        }
        if ($allowDefault && $version === 'default') {
            return null;
        }
        if (! preg_match('/^[2-9][0-9]$/', $version) || ((int) $version) % 2 !== 0) {
            return "Invalid node version '{$version}'. Use an even (LTS) major, e.g. 22 or 24";
        }

        return null;
    }

    /**
     * Validate a Node build/start command: an allowlisted runner plus plain
     * arguments, no shell metacharacters (mirrors the Cipi CLI check).
     */
    public function nodeCommandError(?string $command, string $label = 'command'): ?string
    {
        if ($command === null || $command === '') {
            return null;
        }
        if (! preg_match('#^[A-Za-z0-9 ._/@:=+-]+$#', $command)) {
            return "Invalid {$label}. Use npm/npx/yarn/pnpm/bun/node and safe characters only";
        }
        $runner = strtok(trim($command), ' ');
        if (! in_array($runner, ['node', 'npm', 'npx', 'pnpm', 'pnpx', 'yarn', 'bun'], true)) {
            return "Invalid {$label}. It must start with node, npm, npx, pnpm, yarn or bun";
        }

        return null;
    }

    /**
     * Validate a Laravel asset build (`node_build`, e.g. "npm ci && npm run build").
     * Mirrors the Cipi CLI check (_validate_node_build_cmd): it runs in a shell
     * script inside the deploy, so `&&` and `;` are allowed, pipes, redirects,
     * backticks and $( ) are not, and it must start with a Node runner.
     */
    public function nodeBuildError(?string $command): ?string
    {
        if ($command === null || $command === '') {
            return null;
        }
        if (strlen($command) > 200) {
            return 'Invalid build command. At most 200 characters';
        }
        if (preg_match('/[|<>`]|\$\(/', $command)) {
            return 'Invalid build command. Pipes, redirects, backticks and $( ) are not allowed';
        }
        if (! preg_match('/^[a-zA-Z0-9_.\/= :&;\'"-]+$/', $command)) {
            return 'Invalid build command. Use npm/npx/yarn/pnpm/bun/node and safe characters only';
        }
        if (! preg_match('/^(npm|npx|yarn|pnpm|bun|node)( |$)/', $command)) {
            return 'Invalid build command. It must start with npm, npx, yarn, pnpm, bun or node';
        }

        return null;
    }

    /**
     * Validate a relative output directory (spa/static build output).
     */
    public function nodeOutputError(?string $output): ?string
    {
        if ($output === null || $output === '') {
            return null;
        }
        if (! preg_match('#^[A-Za-z0-9._/-]+$#', $output) || str_contains($output, '..') || str_starts_with($output, '/')) {
            return "Invalid output '{$output}'. Use a relative path such as dist or build/client";
        }

        return null;
    }

    /**
     * Validate a source path / prefix for redirects and proxies.
     * Same charset as the Cipi CLI: no quotes, '$', ';', braces or whitespace,
     * written decoded (nginx matches the decoded URI).
     */
    public function routePathError(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return 'Path is required';
        }
        if (str_contains($path, '%')) {
            return "Write '{$path}' decoded (nginx matches the decoded path), without %-escapes";
        }
        if (! preg_match('#^/[A-Za-z0-9._~/+@:,=-]*$#', $path) || str_contains($path, '//') || str_contains($path, '..')) {
            return "Invalid path '{$path}'. Use an absolute path such as /blog/ (letters, digits and . _ ~ / + @ : , = -)";
        }

        return null;
    }

    /**
     * Validate a redirect target URL (http(s)://host[:port][/path][?query]).
     */
    public function redirectUrlError(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return 'Target URL is required';
        }
        if (! preg_match('#^https?://[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?(:[0-9]{1,5})?(/[A-Za-z0-9._~%/+@:,=&?\#!-]*)?$#', $url)) {
            return "Invalid URL '{$url}'. Expected http(s)://host[/path]";
        }

        return null;
    }

    /**
     * Validate a proxy upstream (http(s)://host[:port][/path] — no query, no fragment).
     */
    public function proxyUpstreamError(?string $upstream): ?string
    {
        if ($upstream === null || $upstream === '') {
            return 'Upstream is required';
        }
        if (! preg_match('#^https?://[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?(:[0-9]{1,5})?(/[A-Za-z0-9._~%/+-]*)?$#', $upstream)) {
            return "Invalid upstream '{$upstream}'. Expected http(s)://host[:port][/path]";
        }

        return null;
    }
}
