<?php

namespace CipiApi\Services;

use CipiApi\Exceptions\MysqlDatabaseListingUnavailableException;

/**
 * A database server taken off the machine (`cipi db uninstall`, Cipi CLI ≥
 * 5.34.0): replaced — MariaDB ⇄ MySQL on port 3306, on a server with no
 * databases — or removed, for a server whose apps read their database
 * elsewhere (RDS).
 *
 * The plan is read first and is what a person is shown: the databases, the
 * apps whose .env still points at this server, what the default engine
 * becomes. A removal keeps a last dump of every database and moves the data
 * directory aside; the CLI refuses it, and so does this class before a job
 * is queued, when an app still reads the server and `force` was not given,
 * or when the server does not answer and `no_dump` was not given.
 *
 * On the command line the name is the server that runs: `mariadb` or `mysql`
 * for port 3306, `pgsql`. A client that knows engine ids only sends
 * `mariadb` and gets the one that runs.
 */
class CipiDbUninstallService
{
    public const MIN_CIPI = '5.34.0';

    public const FEATURE = 'Uninstalling a database server';

    public const NAMES = ['mariadb', 'mysql', 'pgsql'];

    public const ACTIONS = ['remove', 'switch'];

    public function __construct(
        protected CipiCliService $cli,
        protected CipiDatabaseEnginesCliService $engines,
        protected CipiVersionService $version,
    ) {}

    /**
     * The name the CLI takes for what the client sent: `pgsql`, or the server
     * that runs on port 3306.
     *
     * @throws \InvalidArgumentException not one of mariadb, mysql, pgsql
     * @throws DbUninstallRefusedException not installed, or `mysql` where MariaDB runs
     * @throws \RuntimeException an older core, or the engines could not be read
     */
    public function resolve(string $name): string
    {
        $name = strtolower(trim($name));
        if (! in_array($name, self::NAMES, true)) {
            throw new \InvalidArgumentException("Invalid engine '{$name}'. Allowed: mariadb, mysql, pgsql");
        }
        $this->version->require(self::MIN_CIPI, self::FEATURE);
        $engine = $name === 'pgsql' ? 'pgsql' : 'mariadb';
        try {
            $list = $this->engines->list();
        } catch (MysqlDatabaseListingUnavailableException $e) {
            throw new \RuntimeException($e->getMessage());
        }
        foreach ($list['engines'] as $row) {
            if (($row['engine'] ?? null) !== $engine) {
                continue;
            }
            $server = (string) ($row['server'] ?? $engine);
            $label = (string) ($row['label'] ?? $server);
            if (($row['status'] ?? '') !== 'installed') {
                throw new DbUninstallRefusedException(($engine === 'pgsql' ? 'PostgreSQL' : $label).' is not installed');
            }
            if ($engine === 'pgsql') {
                return 'pgsql';
            }
            // `mariadb` is also the engine id of port 3306: it means the server that runs there.
            if ($name === 'mysql' && $server !== 'mysql') {
                throw new DbUninstallRefusedException("Port 3306 runs {$label}, not MySQL");
            }

            return in_array($server, ['mariadb', 'mysql'], true) ? $server : 'mariadb';
        }

        throw new DbUninstallRefusedException(($engine === 'pgsql' ? 'PostgreSQL' : 'The server on port 3306').' is not installed');
    }

    /**
     * What uninstalling would do (`--plan --json`): nothing changes.
     *
     * @return array<string, mixed>
     */
    public function plan(string $name): array
    {
        return $this->planOf($this->resolve($name));
    }

    /**
     * The command of the job, after the plan said it can run.
     *
     * @return array{command: string, name: string, plan: array<string, mixed>}
     *
     * @throws DbUninstallRefusedException what the plan refuses
     */
    public function prepare(string $name, string $action, bool $force = false, bool $noDump = false): array
    {
        if (! in_array($action, self::ACTIONS, true)) {
            throw new \InvalidArgumentException("Invalid action '{$action}'. Allowed: remove, switch");
        }
        if ($action === 'switch' && ($force || $noDump)) {
            throw new \InvalidArgumentException('force and no_dump go with action: remove');
        }
        $server = $this->resolve($name);
        $plan = $this->planOf($server);
        $label = (string) $plan['label'];

        if ($action === 'switch') {
            if ($plan['switch'] === null) {
                throw new DbUninstallRefusedException("{$label} has no other server to become: switch is MariaDB ⇄ MySQL, on port 3306");
            }
            if (! $plan['switch']['possible']) {
                throw new DbUninstallRefusedException(
                    "{$label} cannot be replaced with {$plan['switch']['label']}: that runs only on a server with no databases on port 3306 (data is not converted)"
                );
            }
        } else {
            if ($plan['remove']['needs_force'] && ! $force) {
                throw new DbUninstallRefusedException(
                    'Apps still read their database on this server: '.implode(', ', $plan['apps_local'])
                    .'. Point them elsewhere first, or send force: true — they stop working'
                );
            }
            if (! $plan['answers'] && ! $noDump) {
                throw new DbUninstallRefusedException(
                    "{$label} does not answer: its databases cannot be dumped first. Start it, or send no_dump: true — the data directory is kept all the same"
                );
            }
        }

        return ['command' => self::command($server, $action, $force, $noDump), 'name' => $server, 'plan' => $plan];
    }

    /** `--yes` always: the client asked the person; the CLI never asks from here. */
    public static function command(string $server, string $action, bool $force = false, bool $noDump = false): string
    {
        $command = 'db uninstall '.escapeshellarg($server).($action === 'switch' ? ' --switch' : ' --remove').' --yes';
        if ($action === 'remove' && $force) {
            $command .= ' --force';
        }
        if ($action === 'remove' && $noDump) {
            $command .= ' --no-dump';
        }

        return $command.' --json';
    }

    /**
     * @return array<string, mixed>
     */
    protected function planOf(string $server): array
    {
        $result = $this->cli->run('db uninstall '.escapeshellarg($server).' --plan --json');
        $plain = trim((string) preg_replace('/\x1b\[[0-9;]*m/', '', (string) ($result['output'] ?? '')));
        if (($result['exit_code'] ?? 1) !== 0) {
            throw new DbUninstallRefusedException(CipiDeployKeyService::lastError($plain) ?? 'cipi db uninstall --plan failed');
        }
        $decoded = CipiSslCaService::lastJson($plain);
        if (! is_array($decoded) || ! isset($decoded['engine'], $decoded['remove'])) {
            throw new \RuntimeException('cipi db uninstall --plan returned invalid JSON (Cipi CLI ≥ '.self::MIN_CIPI.' required)');
        }

        return self::normalizePlan($decoded);
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array{engine: string, server: string, label: string, default: bool, answers: bool, databases: list<string>, registry: list<string>, apps: list<array{app: string, database: string}>, apps_local: list<string>, apps_elsewhere: list<string>, switch: ?array{to: string, label: string, possible: bool}, remove: array{needs_force: bool, default_after: ?string, engines_after: list<string>}}
     */
    public static function normalizePlan(array $d): array
    {
        $strings = fn (mixed $v): array => array_values(array_map('strval', array_filter((array) $v, fn ($x) => is_string($x) && $x !== '')));
        $apps = [];
        foreach ((array) ($d['apps'] ?? []) as $row) {
            if (is_array($row) && is_string($row['app'] ?? null)) {
                $apps[] = ['app' => $row['app'], 'database' => (string) ($row['database'] ?? '')];
            }
        }
        $switch = null;
        if (is_array($d['switch'] ?? null) && is_string($d['switch']['to'] ?? null)) {
            $switch = [
                'to' => $d['switch']['to'],
                'label' => (string) ($d['switch']['label'] ?? ($d['switch']['to'] === 'mysql' ? 'MySQL' : 'MariaDB')),
                'possible' => (bool) ($d['switch']['possible'] ?? false),
            ];
        }
        $remove = is_array($d['remove'] ?? null) ? $d['remove'] : [];
        $after = $remove['default_after'] ?? null;
        $engine = (string) ($d['engine'] ?? '');
        $server = (string) ($d['server'] ?? $engine);

        return [
            'engine' => $engine,
            'server' => $server,
            'label' => (string) ($d['label'] ?? $server),
            'default' => (bool) ($d['default'] ?? false),
            'answers' => (bool) ($d['answers'] ?? true),
            'databases' => $strings($d['databases'] ?? []),
            'registry' => $strings($d['registry'] ?? []),
            'apps' => $apps,
            'apps_local' => $strings($d['apps_local'] ?? []),
            'apps_elsewhere' => $strings($d['apps_elsewhere'] ?? []),
            'switch' => $switch,
            'remove' => [
                'needs_force' => (bool) ($remove['needs_force'] ?? false),
                'default_after' => is_string($after) && $after !== '' ? $after : null,
                'engines_after' => $strings($remove['engines_after'] ?? []),
            ],
        ];
    }
}
