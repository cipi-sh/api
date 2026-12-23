<?php

namespace CipiApi\Services;

use CipiApi\Models\CipiJob;

/**
 * The dump a finished database backup left on the server, downloaded
 * (cipi-sh/cipi#642, Cipi CLI ≥ 6.0.5).
 *
 * A caller never names a file: it names the job of a backup made through this
 * API, and the file is the one that job says it saved. The folder is root's:
 * `cipi db read-dump` prints the dump, a piece at a time through here, so its
 * size never matters to PHP's memory. It is not a command of CipiCliService,
 * whose list is what a job may run: a dump must never end up in a job's output.
 *
 * What bounds the size (config/cipi.php, `db_download`) is time: a request to
 * the API lasts 300 seconds at most, and nginx takes up to 1 GB off PHP's
 * hands for a slow client. Past max_mb the dump is copied from the server.
 */
class CipiDbDumpService
{
    public const MIN_CIPI = '6.0.5';

    /** A token has it only when it names it ({@see CipiNamedAbility}). */
    public const ABILITY = 'dbs-download';

    /** Where `cipi db backup` saves. */
    public const DIR = '/var/log/cipi/backups/';

    /** The names `cipi db backup` gives, and the only ones `cipi db read-dump` takes. */
    protected const FILE_RE = '/^(mariadb|pgsql)_[a-z][a-z0-9_]{1,63}_\d{8}_\d{6}\.sql\.gz$/D';

    public function __construct(
        protected CipiVersionService $version,
        protected CipiOutputParser $parser,
    ) {}

    /** @throws \RuntimeException on an older core */
    public function requireCore(): void
    {
        $this->version->require(self::MIN_CIPI, 'Downloading a database dump');
    }

    public function maxBytes(): int
    {
        return max(1, (int) config('cipi.db_download.max_mb', 1024)) * 1048576;
    }

    /** How long a link lasts: from 1 minute to an hour. */
    public function linkMinutes(): int
    {
        return max(1, min(60, (int) config('cipi.db_download.link_minutes', 5)));
    }

    /** The name of the dump a backup of $database left; null when the job is not one, or says no file. */
    public function fileOf(?CipiJob $job, string $database): ?string
    {
        if ($job === null || $job->type !== 'db-backup' || $job->status !== 'completed' || ($job->params['name'] ?? null) !== $database) {
            return null;
        }
        $path = $this->parser->parse('db-backup', (string) $job->output, true)['file'] ?? null;
        if (! is_string($path) || ! str_starts_with($path, self::DIR)) {
            return null;
        }
        $file = substr($path, strlen(self::DIR));

        return preg_match(self::FILE_RE, $file) === 1 ? $file : null;
    }

    /** The dump's size in bytes; null when it is no longer there (`cipi backup prune` takes the old ones). */
    public function size(string $file): ?int
    {
        [$output, $exitCode] = $this->ask($file);
        $output = trim($output);

        return $exitCode === 0 && ctype_digit($output) && (int) $output > 0 ? (int) $output : null;
    }

    /** Print the dump. Stops when the client is gone: the CLI ends with the pipe. */
    public function send(string $file): void
    {
        $process = @proc_open($this->line($file), [1 => ['pipe', 'w']], $pipes);
        if (! is_resource($process)) {
            return; // Nothing sent under a Content-Length: the client sees a download that failed.
        }
        while (! feof($pipes[1])) {
            $chunk = fread($pipes[1], 1048576);
            if ($chunk === false || connection_aborted()) {
                break;
            }
            echo $chunk;
            flush();
        }
        fclose($pipes[1]);
        proc_close($process);
    }

    /** 3435973837 → "3.2 GB". */
    public static function human(int $bytes): string
    {
        return $bytes >= 1073741824
            ? rtrim(rtrim(number_format($bytes / 1073741824, 1, '.', ''), '0'), '.') . ' GB'
            : max(1, (int) ceil($bytes / 1048576)) . ' MB';
    }

    /** @return array{0: string, 1: int} */
    protected function ask(string $file): array
    {
        exec($this->line($file, ' --size'), $output, $exitCode);

        return [implode("\n", $output), $exitCode];
    }

    /** stderr apart: a word of it inside the dump would spoil it. */
    protected function line(string $file, string $flags = ''): string
    {
        return 'sudo -n /usr/local/bin/cipi db read-dump ' . escapeshellarg($file) . $flags . ' 2>/dev/null';
    }
}
