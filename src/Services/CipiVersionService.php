<?php

namespace CipiApi\Services;

/**
 * The Cipi version installed on this server, for routes that must not run a
 * CLI flag the installed core does not know. `cipi deploy <app> --status`
 * is the case in point: on a core older than 5.8.4 the flag is unknown,
 * `deploy_command` falls through to a real deploy, and a status poll would
 * publish a release. So the flag is sent only once the version is known to
 * carry it; an unknown version counts as too old.
 */
class CipiVersionService
{
    public const VERSION_FILE = '/etc/cipi/version';

    protected ?string $installed = null;

    protected bool $resolved = false;

    /** Where it was read: 'file', 'sudo' — or why not: 'unreadable', 'missing'. */
    protected ?string $source = null;

    /**
     * What one instance found, for every other of this request: each service
     * has one of its own, and the fallbacks below run commands.
     *
     * @var array{0: ?string, 1: string}|null
     */
    protected static ?array $found = null;

    /**
     * Installed version ("5.8.4"), null when it cannot be read.
     *
     * The file first. When the API cannot read it (#651: written with a umask
     * stricter than 022, before Cipi 6.0.2 made it 644), Cipi itself, through
     * the panel's sudoers — the binary is root's alone, so `cipi version`
     * without sudo never answers: `sudo cipi version` (in the sudoers from
     * Cipi 6.0.2), then `sudo cipi status` (there long before), which prints
     * it among the rest.
     */
    public function installed(): ?string
    {
        if ($this->resolved) {
            return $this->installed;
        }
        $this->resolved = true;
        [$this->installed, $this->source] = static::$found ??= $this->find();

        return $this->installed;
    }

    /** Why the version is not known: the file is there and the API may not read it, or it is not there. */
    public function unreadable(): bool
    {
        $this->installed();

        return $this->source === 'unreadable';
    }

    /** Forget what this request found (a test, or after `cipi self-update`). */
    public static function forget(): void
    {
        static::$found = null;
    }

    /** @return array{0: ?string, 1: string} */
    protected function find(): array
    {
        $file = $this->readFile();
        if ($file !== false && preg_match('/\d+\.\d+\.\d+/', $file, $m)) {
            return [$m[0], 'file'];
        }

        foreach (['version', 'status'] as $command) {
            $output = preg_replace('/\e\[[0-9;]*m/', '', $this->askCipi($command)) ?? '';
            if (preg_match('/\bCipi\s+v?(\d+\.\d+\.\d+)/', $output, $m)) {
                return [$m[1], 'sudo'];
            }
        }

        return [null, $this->fileExists() ? 'unreadable' : 'missing'];
    }

    protected function readFile(): string|false
    {
        return @file_get_contents(self::VERSION_FILE);
    }

    protected function fileExists(): bool
    {
        return @file_exists(self::VERSION_FILE);
    }

    /** `sudo -n cipi <command>`: what the panel's sudoers allow, never a password asked. */
    protected function askCipi(string $command): string
    {
        return (string) @shell_exec('sudo -n /usr/local/bin/cipi '.escapeshellarg($command).' 2>/dev/null');
    }

    /** True only when the installed version is known and not older than $minimum. */
    public function atLeast(string $minimum): bool
    {
        $installed = $this->installed();

        return $installed !== null && version_compare($installed, $minimum, '>=');
    }

    /**
     * @throws \RuntimeException when the installed core is older than $minimum or unknown
     */
    public function require(string $minimum, string $feature): void
    {
        if ($this->atLeast($minimum)) {
            return;
        }
        $installed = $this->installed();

        if ($installed === null && $this->unreadable()) {
            // Not an old Cipi: one the API could not ask (#651).
            throw new \RuntimeException(
                "{$feature} needs Cipi {$minimum}+ — the API could not read which Cipi this server runs ("
                . self::VERSION_FILE . ' is not readable by it). Run: sudo cipi self-update (6.0.2+ makes it readable), or: sudo chmod 644 '
                . self::VERSION_FILE
            );
        }

        throw new \RuntimeException(
            "{$feature} needs Cipi {$minimum}+ — this server runs "
            . ($installed !== null ? "Cipi {$installed}" : 'an unknown Cipi version')
            . '. Run: cipi self-update'
        );
    }
}
