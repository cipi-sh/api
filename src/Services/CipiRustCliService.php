<?php

namespace CipiApi\Services;

/**
 * The Rust toolchain of a server (`cipi rust`, Cipi CLI ≥ 5.23.0): one stable
 * Rust that Laravel Rust apps are compiled with, and the toolchains an app's
 * rust-toolchain.toml pins beside it.
 *
 * Read from `sudo cipi rust status --json`. Installing, updating, pruning and
 * cleaning an app's build cache are jobs; removing Rust is not offered here
 * (the panel's sudoers do not have it).
 */
class CipiRustCliService
{
    /** The core that has Laravel Rust apps and `cipi rust status --json`. */
    public const MIN_CIPI = '5.23.0';

    public function __construct(
        protected CipiCliService $cli,
        protected CipiVersionService $version,
    ) {}

    /**
     * @return array{installed: bool, version: ?string, cargo: ?string, channel: string, root: ?string, min_version: ?string, meets_minimum: bool, apps: list<array{app: string, queue: bool, scheduler: bool, ssr: bool, reverb: bool, toolchain: string}>, toolchains: list<array{name: string, apps: list<string>}>, toolchains_max: ?int}
     */
    public function status(): array
    {
        $this->version->require(self::MIN_CIPI, 'The Rust toolchain from the panel');
        $result = $this->cli->run('rust status --json');
        $plain = trim((string) preg_replace('/\x1b\[[0-9;]*m/', '', (string) ($result['output'] ?? '')));
        if (($result['exit_code'] ?? 1) !== 0) {
            throw new \RuntimeException($plain !== '' ? $plain : 'cipi rust status failed');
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
            $apps[] = [
                'app' => $row['app'],
                'queue' => (bool) ($row['queue'] ?? false),
                'scheduler' => (bool) ($row['scheduler'] ?? false),
                'ssr' => (bool) ($row['ssr'] ?? false),
                'reverb' => (bool) ($row['reverb'] ?? false),
                'toolchain' => is_string($row['toolchain'] ?? null) && $row['toolchain'] !== '' ? $row['toolchain'] : 'stable',
            ];
        }
        $toolchains = [];
        foreach ((array) ($decoded['toolchains'] ?? []) as $row) {
            if (! is_array($row) || ! is_string($row['name'] ?? null)) {
                continue;
            }
            $toolchains[] = [
                'name' => $row['name'],
                'apps' => array_values(array_filter((array) ($row['apps'] ?? []), 'is_string')),
            ];
        }

        return [
            'installed' => (bool) $decoded['installed'],
            'version' => is_string($decoded['version'] ?? null) ? $decoded['version'] : null,
            'cargo' => is_string($decoded['cargo'] ?? null) ? $decoded['cargo'] : null,
            'channel' => is_string($decoded['channel'] ?? null) ? $decoded['channel'] : 'stable',
            'root' => is_string($decoded['root'] ?? null) ? $decoded['root'] : null,
            'min_version' => is_string($decoded['min_version'] ?? null) ? $decoded['min_version'] : null,
            'meets_minimum' => (bool) ($decoded['meets_minimum'] ?? false),
            'apps' => $apps,
            'toolchains' => $toolchains,
            'toolchains_max' => isset($decoded['toolchains_max']) ? (int) $decoded['toolchains_max'] : null,
        ];
    }

    /** `rust install|update|prune`, for a job. */
    public static function command(string $action): string
    {
        if (! in_array($action, ['install', 'update', 'prune'], true)) {
            throw new \InvalidArgumentException('The action is install, update or prune.');
        }

        return 'rust '.$action;
    }

    /** `rust clean <app>`, for a job. */
    public static function cleanCommand(string $app): string
    {
        return 'rust clean '.escapeshellarg($app);
    }
}
