<?php

namespace CipiApi\Services;

/**
 * The WordPress object cache of an app (`cipi cache <app> object`, Cipi CLI ≥ 5.20.0).
 *
 * The page cache answers the visitors who are not signed in without PHP;
 * everything it does not answer — wp-admin, a signed-in visitor, the cart and
 * the checkout — still runs WordPress, which asks MariaDB the same things at
 * every request. The object cache keeps those answers in a Valkey of the
 * app's own (`cipi-valkey@<app>`, the "cache" profile: a memory limit, least
 * recently used keys evicted, nothing saved to disk). Cipi writes its port and
 * password in wp-config.php as the `WP_REDIS_*` constants of the plugin Redis
 * Object Cache, as the app's user; the plugin's drop-in is enabled from
 * WordPress (Settings → Redis → Enable Object Cache): `dropin` and `ready` in
 * the status say whether that step is done.
 *
 * No password is ever in an answer: the status names the port, the memory,
 * the keys and the reads found, never the instance's password.
 */
class CipiObjectCacheService
{
    public const MIN_CIPI = '5.20.0';

    /** What `cipi cache <app> object memory` takes: 16 MB to 8 GB. */
    public const MEMORY_PATTERN = '/^([1-9][0-9]{0,4})(m|mb|g|gb)$/i';

    public const RULES = [
        'enabled' => 'required|boolean',
        'memory' => ['sometimes', 'nullable', 'string', 'max:8'],
    ];

    public function __construct(
        protected CipiCliService $cli,
        protected CipiVersionService $version,
        protected CipiOutputParser $parser,
    ) {}

    /**
     * @return array{app: string, supported: bool, wordpress: bool, enabled: bool, memory: string,
     *               memory_mb: int, ready: bool, config: array{path: ?string, state: string, conflict: ?string},
     *               dropin: string, plugin: string, instance: ?string, port: ?int, used_memory: ?string,
     *               used_bytes: ?int, keys: ?int, hits: ?int, misses: ?int, evicted: ?int, hit_ratio: ?float,
     *               ram: array<string, int>, flush_command: string}
     */
    public function show(string $app): array
    {
        $this->version->require(self::MIN_CIPI, 'The WordPress object cache');

        $result = $this->cli->run('cache ' . escapeshellarg($app) . ' object status --json');
        $plain = $this->plain($result);
        if ($result['exit_code'] !== 0) {
            throw new \RuntimeException($this->unsupported($plain) ?? $this->firstError($plain) ?? 'cipi cache object failed');
        }
        $decoded = CipiAppJitService::decode((string) ($result['output'] ?? ''));
        if (! is_array($decoded) || ! array_key_exists('supported', $decoded)) {
            throw new \RuntimeException('cipi cache object returned no status (Cipi CLI ≥ ' . self::MIN_CIPI . ' required)');
        }

        return $decoded;
    }

    /** Error for validated input, or null. */
    public static function inputError(array $input): ?string
    {
        $memory = $input['memory'] ?? null;
        if (! ($input['enabled'] ?? false) && $memory !== null && $memory !== '') {
            return 'memory applies when enabled is true';
        }
        if ($memory !== null && $memory !== '' && self::memoryNormalize((string) $memory) === null) {
            return 'memory: megabytes or gigabytes, 16mb to 8gb (64mb, 256mb, 1gb)';
        }

        return null;
    }

    /** "64m", "64MB", "1g" → "64mb", "1gb"; null when it is not a size from 16 MB to 8 GB. */
    public static function memoryNormalize(string $memory): ?string
    {
        if (! preg_match(self::MEMORY_PATTERN, trim($memory), $m)) {
            return null;
        }
        $unit = strtolower($m[2][0]);
        $mb = (int) $m[1] * ($unit === 'g' ? 1024 : 1);
        if ($mb < 16 || $mb > 8192) {
            return null;
        }

        return $m[1] . $unit . 'b';
    }

    /**
     * On (a Valkey of its own, WP_REDIS_* in wp-config.php) or off (the lines
     * go — or say WP_REDIS_DISABLED while the plugin's drop-in is there — then
     * the instance). With `memory` on an app whose cache is on, its limit
     * changes and what it holds stays.
     *
     * @throws ObjectCacheRefusedException what the caller can act on
     * @throws \RuntimeException an older core, or a failure of the CLI
     */
    public function update(string $app, array $input): array
    {
        $this->version->require(self::MIN_CIPI, 'The WordPress object cache');
        if (($error = self::inputError($input)) !== null) {
            throw new ObjectCacheRefusedException($error);
        }

        $command = 'cache ' . escapeshellarg($app) . ' object ';
        if ($input['enabled'] ?? false) {
            $command .= 'on';
            if (! empty($input['memory'])) {
                $command .= ' --memory=' . escapeshellarg((string) self::memoryNormalize((string) $input['memory']));
            }
        } else {
            $command .= 'off';
        }
        $this->change($command, 'cipi cache object failed');

        return $this->show($app);
    }

    /**
     * Empties the app's object cache (FLUSHALL on its own instance: no other
     * app's keys are there).
     *
     * @return array<string, mixed> the status after it, with `flushed` (keys deleted)
     */
    public function flush(string $app): array
    {
        $this->version->require(self::MIN_CIPI, 'The WordPress object cache');

        $plain = $this->change('cache ' . escapeshellarg($app) . ' object flush', 'cipi cache object flush failed');
        $flushed = preg_match('/emptied\s+—\s+(\d+)\s+key/u', $plain, $m) ? (int) $m[1] : 0;

        return $this->show($app) + ['flushed' => $flushed];
    }

    /** Runs a change; the CLI's plain output when it went through. */
    protected function change(string $command, string $fallback): string
    {
        $result = $this->cli->run($command);
        $plain = $this->plain($result);
        if ($result['exit_code'] === 0) {
            return $plain;
        }
        if ($unsupported = $this->unsupported($plain)) {
            throw new \RuntimeException($unsupported);
        }
        $message = $this->firstError($plain) ?? $fallback;
        // What the user can act on: the kind of app, wp-config.php, the RAM, a value.
        if (preg_match('/Laravel app|Node app|No WordPress|defines WP_REDIS|not a plain file|php -l refused|stop editing|In memory, the caches|Invalid|not installed|no systemctl|not an object cache|not a custom PHP app|not found|Could not read/i', $plain)) {
            throw new ObjectCacheRefusedException($message);
        }

        throw new \RuntimeException($message);
    }

    /** The API's sudoers or the core are older: `cipi cache <app> object` is not there yet. */
    protected function unsupported(string $detail): ?string
    {
        return preg_match('/sudo: .*(not allowed|a password is required|a terminal is required)|Unknown command|Use: cipi cache <app> on/i', $detail)
            ? 'This server cannot manage the WordPress object cache yet: Cipi ' . self::MIN_CIPI . '+ is required (cipi self-update, then cipi api update).'
            : null;
    }

    protected function firstError(string $plain): ?string
    {
        if (preg_match('/^\s*(?:\[ERROR\]|✗|✖|Error:)\s*(.+)$/mu', $plain, $m)) {
            return mb_substr(trim($m[1]), 0, 400);
        }
        $line = trim((string) strtok($plain, "\n"));

        return $line !== '' ? mb_substr($line, 0, 400) : null;
    }

    /** @param  array{output?: string}  $result */
    protected function plain(array $result): string
    {
        return trim($this->parser->stripAnsi((string) ($result['output'] ?? '')));
    }
}
