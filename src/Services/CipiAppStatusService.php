<?php

namespace CipiApi\Services;

/**
 * How an app is doing inside, beyond the HTTP check (`cipi app status <app> --json`,
 * Cipi CLI ≥ 5.26.0): the last run of the scheduler and how it ended, the queue
 * workers, Horizon, Reverb, Octane and the app's own server as supervisor sees them,
 * the size of each database, the app's Valkey (memory, keys), and checks on the .env
 * (APP_DEBUG on in production, an empty APP_KEY, a queue with no worker, Horizon
 * not running, an SQLite file inside the release …), each `crit`, `warn` or `info`.
 *
 * Read-only and measured on request — a large database takes a moment to size.
 */
class CipiAppStatusService
{
    public const MIN_CIPI = '5.26.0';

    public function __construct(
        protected CipiCliService $cli,
        protected CipiVersionService $version,
    ) {}

    /**
     * @return array<string, mixed>
     *
     * @throws \RuntimeException on an older core or a CLI failure
     */
    public function status(string $app): array
    {
        $this->version->require(self::MIN_CIPI, 'App status');

        $result = $this->cli->run('app status ' . escapeshellarg($app) . ' --json');
        if ($result['exit_code'] !== 0) {
            $detail = trim($result['output'] ?? '');

            throw new \RuntimeException($detail !== '' ? $detail : 'cipi app status failed');
        }
        $decoded = json_decode(trim($result['output'] ?? ''), true);
        if (! is_array($decoded) || ! isset($decoded['app'])) {
            throw new \RuntimeException('cipi app status --json returned invalid JSON (Cipi CLI ≥ 5.26.0 required)');
        }
        foreach (['processes', 'databases', 'checks'] as $list) {
            $decoded[$list] = is_array($decoded[$list] ?? null) ? array_values($decoded[$list]) : [];
        }

        return $decoded;
    }
}
