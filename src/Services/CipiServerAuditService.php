<?php

namespace CipiApi\Services;

/**
 * The server's own ledger of changes (`cipi audit`, Cipi CLI ≥ 5.30.0): every
 * change made through cipi, however it was asked for — `sudo cipi …` over SSH,
 * cron, systemd timers, a console, and this API itself (origin `api`). Root
 * writes it, hash-chained, in /var/log/cipi/actions.jsonl; who and from where
 * are read by root from /proc (the user PAM logged in, the SSH key and address
 * of the session), never taken from the caller.
 *
 * Read-only, synchronous: `cipi audit list --json`, `cipi audit verify --json`.
 * The audit trail of the API (CipiAuditTrailService) shows these records next
 * to its own — without origin `api`, which the API has recorded already, with
 * the token and the person signed in.
 */
class CipiServerAuditService
{
    public const MIN_CIPI = '5.30.0';

    /** What the CLI returns at most in one call (its own limit). */
    public const MAX_FETCH = 5000;

    public const ORIGINS = ['ssh', 'api', 'cron', 'systemd', 'console', 'local'];

    public function __construct(
        protected CipiCliService $cli,
        protected CipiVersionService $version,
    ) {}

    public function available(): bool
    {
        return $this->version->atLeast(self::MIN_CIPI);
    }

    /** Why there are no server records here, or null. */
    public function unavailableReason(): ?string
    {
        if ($this->available()) {
            return null;
        }
        $installed = $this->version->installed();

        return 'Changes made over SSH are listed from Cipi ' . self::MIN_CIPI . ' on — this server runs '
            . ($installed !== null ? "Cipi {$installed}" : 'an unknown Cipi version') . '. Run: sudo cipi self-update';
    }

    /** The `cipi audit list` command for validated filters. */
    public static function listCommand(int $days, int $limit, ?string $app = null, ?string $operator = null, bool $withApi = false): string
    {
        $cmd = 'audit list --json --days=' . max(1, min(3650, $days)) . ' --per-page=' . max(1, min(self::MAX_FETCH, $limit)) . ' --page=1';
        if ($app !== null && $app !== '') {
            $cmd .= ' --app=' . escapeshellarg($app);
        }
        if ($operator !== null && $operator !== '') {
            $cmd .= ' --operator=' . escapeshellarg($operator);
        }
        if (! $withApi) {
            $cmd .= ' --not-origin=api';
        }

        return $cmd;
    }

    /** A record of the ledger, as the API lists it. */
    public static function normalize(array $r): array
    {
        $out = [
            'source' => 'server',
            'seq' => isset($r['seq']) ? (int) $r['seq'] : null,
            'ts' => is_string($r['ts'] ?? null) ? $r['ts'] : null,
            'event' => 'cli.action',
        ];
        foreach (['origin', 'operator', 'sudo_user', 'key', 'key_fp', 'ip', 'app', 'action', 'command', 'host'] as $k) {
            $v = $r[$k] ?? null;
            if (is_string($v) && $v !== '') {
                $out[$k] = mb_substr($v, 0, 500);
            }
        }

        return $out;
    }

    /**
     * The newest $limit records of the period (newest first) and how many the
     * period has.
     *
     * @return array{records: list<array>, total: int, ledger: bool}
     *
     * @throws \RuntimeException on an older core or a CLI failure
     */
    public function newest(int $days, int $limit, ?string $app = null, ?string $operator = null, bool $withApi = false): array
    {
        $this->version->require(self::MIN_CIPI, 'The changes made over SSH');
        $result = $this->cli->run(self::listCommand($days, $limit, $app, $operator, $withApi));
        $output = (string) ($result['output'] ?? '');
        if (($result['exit_code'] ?? 1) !== 0) {
            throw new \RuntimeException(self::firstLine($output, 'cipi audit failed'));
        }
        $doc = CipiAppJitService::decode($output);
        if (! is_array($doc) || ! isset($doc['data']) || ! is_array($doc['data'])) {
            throw new \RuntimeException('cipi audit returned no list (Cipi CLI ≥ ' . self::MIN_CIPI . ' required)');
        }
        $records = [];
        foreach ($doc['data'] as $r) {
            if (is_array($r)) {
                $records[] = self::normalize($r);
            }
        }

        return [
            'records' => $records,
            'total' => (int) ($doc['meta']['total'] ?? count($records)),
            'ledger' => (bool) ($doc['meta']['ledger'] ?? true),
        ];
    }

    /**
     * The hash chain of the ledger: records, first_seq, last_seq, chain (ok,
     * empty, broken, unavailable), broken_at, reason.
     */
    public function verify(): array
    {
        if (! $this->available()) {
            return ['records' => null, 'first_seq' => null, 'last_seq' => null, 'chain' => 'unavailable', 'broken_at' => null, 'reason' => $this->unavailableReason()];
        }
        $result = $this->cli->run('audit verify --json');
        $doc = CipiAppJitService::decode((string) ($result['output'] ?? ''));
        if (! is_array($doc) || ! isset($doc['chain'])) {
            return ['records' => null, 'first_seq' => null, 'last_seq' => null, 'chain' => 'unavailable', 'broken_at' => null,
                'reason' => self::firstLine((string) ($result['output'] ?? ''), 'cipi audit verify failed')];
        }

        return [
            'records' => isset($doc['records']) ? (int) $doc['records'] : null,
            'first_seq' => isset($doc['first_seq']) ? (int) $doc['first_seq'] : null,
            'last_seq' => isset($doc['last_seq']) ? (int) $doc['last_seq'] : null,
            'chain' => in_array($doc['chain'], ['ok', 'empty', 'broken'], true) ? $doc['chain'] : 'unavailable',
            'broken_at' => isset($doc['broken_at']) ? (int) $doc['broken_at'] : null,
            'reason' => is_string($doc['reason'] ?? null) ? $doc['reason'] : null,
        ];
    }

    protected static function firstLine(string $output, string $fallback): string
    {
        foreach (preg_split('/\R/', $output) ?: [] as $line) {
            $line = trim((string) preg_replace('/\e\[[0-9;]*m/', '', $line));
            $line = (string) preg_replace('/^\[(ERROR|WARN)\]\s*/', '', $line);
            if ($line !== '') {
                return mb_substr($line, 0, 300);
            }
        }

        return $fallback;
    }
}
