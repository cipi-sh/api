<?php

namespace CipiApi\Services;

/**
 * The Go of a server (`cipi go`, Cipi CLI ≥ 5.25.0): the latest stable Go
 * that Laravel Go apps are compiled with. A `go.mod` that asks for a newer
 * one is followed by the go command itself, in that app's own cache — so
 * each app says which Go its binary was built with.
 *
 * Read from `sudo cipi go status --json`. Installing, updating and cleaning
 * an app's caches are jobs; removing Go is not offered here (the panel's
 * sudoers do not have it).
 */
class CipiGoCliService
{
    /** The core that has Laravel Go apps and `cipi go status --json`. */
    public const MIN_CIPI = '5.25.0';

    public function __construct(
        protected CipiCliService $cli,
        protected CipiVersionService $version,
    ) {}

    /**
     * @return array{installed: bool, version: ?string, channel: string, root: ?string, min_version: ?string, meets_minimum: bool, apps: list<array{app: string, queue: bool, scheduler: bool, ssr: bool, ssr_port: ?int, reverb: bool, main: string, built_with: ?string}>}
     */
    public function status(): array
    {
        $this->version->require(self::MIN_CIPI, 'Go from the panel');
        $result = $this->cli->run('go status --json');
        $plain = trim((string) preg_replace('/\x1b\[[0-9;]*m/', '', (string) ($result['output'] ?? '')));
        if (($result['exit_code'] ?? 1) !== 0) {
            throw new \RuntimeException($plain !== '' ? $plain : 'cipi go status failed');
        }
        $decoded = json_decode($plain, true);
        if (! is_array($decoded) || ! array_key_exists('installed', $decoded)) {
            throw new \RuntimeException('Cipi CLI returned invalid JSON (Cipi CLI ≥ '.self::MIN_CIPI.' required)');
        }

        $apps = [];
        foreach ((array) ($decoded['apps'] ?? []) as $row) {
            if (! is_array($row) || ! is_string($row['app'] ?? null)) {
                continue;
            }
            $ssr = (bool) ($row['ssr'] ?? false);
            $apps[] = [
                'app' => $row['app'],
                'queue' => (bool) ($row['queue'] ?? false),
                'scheduler' => (bool) ($row['scheduler'] ?? false),
                'ssr' => $ssr,
                // The port of the app's own SSR server, on localhost: only while SSR is on.
                'ssr_port' => $ssr && is_numeric($row['ssr_port'] ?? null) ? (int) $row['ssr_port'] : null,
                'reverb' => (bool) ($row['reverb'] ?? false),
                'main' => is_string($row['main'] ?? null) && $row['main'] !== '' ? $row['main'] : '.',
                // The Go the binary being served was built with; null until the first deploy.
                'built_with' => is_string($row['built_with'] ?? null) && $row['built_with'] !== '' ? $row['built_with'] : null,
            ];
        }

        return [
            'installed' => (bool) $decoded['installed'],
            'version' => is_string($decoded['version'] ?? null) ? $decoded['version'] : null,
            'channel' => is_string($decoded['channel'] ?? null) ? $decoded['channel'] : 'stable',
            'root' => is_string($decoded['root'] ?? null) ? $decoded['root'] : null,
            'min_version' => is_string($decoded['min_version'] ?? null) ? $decoded['min_version'] : null,
            'meets_minimum' => (bool) ($decoded['meets_minimum'] ?? false),
            'apps' => $apps,
        ];
    }

    /** `go install|update`, for a job. */
    public static function command(string $action): string
    {
        if (! in_array($action, ['install', 'update'], true)) {
            throw new \InvalidArgumentException('The action is install or update.');
        }

        return 'go '.$action;
    }

    /** `go clean <app>`, for a job. */
    public static function cleanCommand(string $app): string
    {
        return 'go clean '.escapeshellarg($app);
    }
}
