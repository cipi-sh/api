<?php

namespace CipiApi\Services;

use Illuminate\Support\Facades\DB;

/**
 * The audit trail of the API (1.57.0): who changed what on the server through
 * the panel, the API or MCP, from where, and when.
 *
 * One record per request that changes something (POST, PUT, PATCH, DELETE),
 * reads a secret (an app's .env, its auth.json, the backup key, a database's
 * dump, this trail)
 * or is refused (401, 403); an MCP `tools/call` too, with the tool's name.
 * Never a body: not the .env sent, not a password, not a key.
 *
 * Kept twice:
 *   - here, in cipi_audit_log: each record carries the SHA-256 of the one
 *     before it (`hash = sha256(prev_hash "\n" record)`), so a row changed or
 *     taken out breaks the chain (`GET /api/audit-log/verify`);
 *   - in syslog, as cipi-api (authpriv): auth.log, and — Cipi ≥ 5.29.0 —
 *     /var/log/cipi/audit.log, root's, which the API's own user cannot write.
 *     `cipi compliance` matches the two by sequence number.
 *
 * Rows older than cipi.audit.retention_days (365) are pruned now and then.
 */
class CipiAuditTrailService
{
    public const TABLE = 'cipi_audit_log';

    /** GET routes that hand out a secret: reading them is recorded too. */
    public const SENSITIVE_READS = [
        '#^api/apps/[^/]+/env(/raw)?$#',
        '#^api/apps/[^/]+/auth$#',
        '#^api/backups/key$#',
        // A dump, downloaded: the whole database.
        '#^api/dbs/[^/]+/dumps/[^/]+$#',
        '#^api/audit-log(/verify)?$#',
    ];

    /** Whether a request ending with $status is recorded. */
    public static function shouldRecord(string $method, string $path, int $status): bool
    {
        $method = strtoupper($method);
        if ($status === 401 || $status === 403) {
            return true;
        }
        if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return true;
        }
        if ($method === 'GET') {
            foreach (self::SENSITIVE_READS as $rx) {
                if (preg_match($rx, ltrim($path, '/')) === 1) {
                    return true;
                }
            }
        }

        return false;
    }

    /** X-Cipi-Actor — who the client says is behind the token: printable, at most 190 characters. */
    public static function sanitizeActor(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $v = trim((string) preg_replace('/[^\x20-\x7E\x{00A0}-\x{FFFF}]/u', '', $value));

        return $v === '' ? null : mb_substr($v, 0, 190);
    }

    /**
     * X-Cipi-Actor-Ip — the address of the person behind the client (1.58.0):
     * the panel calls the API from its own server, often from 127.0.0.1, and
     * says where the browser is. A claim, like X-Cipi-Actor: kept next to the
     * address the API saw, never instead of it. An IP address or nothing.
     */
    public static function sanitizeActorIp(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $v = trim($value);
        if ($v === '' || strlen($v) > 45) {
            return null;
        }

        return filter_var($v, FILTER_VALIDATE_IP) !== false ? $v : null;
    }

    /** The record as it is hashed and sent: keys in a fixed order, no hash. */
    public static function canonical(array $record): string
    {
        // actor_ip (1.58.0) after actor: records written before it have no such
        // key, and their stored form — what the chain is checked against — is
        // never rebuilt.
        $keys = ['v', 'seq', 'ts', 'event', 'method', 'path', 'route', 'status', 'token', 'ip', 'ua', 'actor', 'actor_ip', 'app', 'job_id', 'tool', 'ms', 'prev'];
        $out = [];
        foreach ($keys as $k) {
            if (array_key_exists($k, $record) && $record[$k] !== null && $record[$k] !== '') {
                $out[$k] = $record[$k];
            }
        }

        return (string) json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public static function chainHash(?string $prev, string $canonical): string
    {
        return hash('sha256', ($prev ?? '') . "\n" . $canonical);
    }

    /**
     * Walk rows in sequence order (seq, record, prev_hash, hash). The first row
     * is the anchor: what was before it is pruned or never was.
     *
     * @param  iterable<array{seq:int,record:string,prev_hash:?string,hash:string}>  $rows
     * @return array{records:int, first_seq:?int, last_seq:?int, chain:string, broken_at:?int, reason:?string}
     */
    public static function verifyRows(iterable $rows): array
    {
        $n = 0;
        $first = null;
        $lastSeq = null;
        $lastHash = null;
        foreach ($rows as $row) {
            $row = (array) $row;
            $seq = (int) $row['seq'];
            $n++;
            $first ??= $seq;
            $broken = null;
            if ($lastSeq !== null && $seq !== $lastSeq + 1) {
                $broken = "sequence jumps from {$lastSeq} to {$seq} (a record was taken out)";
            } elseif ($lastHash !== null && ($row['prev_hash'] ?? null) !== $lastHash) {
                $broken = 'it does not follow the record before it (that one was changed)';
            } elseif (self::chainHash($row['prev_hash'] ?? null, (string) $row['record']) !== $row['hash']) {
                $broken = 'its content does not match its hash (it was changed)';
            } elseif ((int) (json_decode((string) $row['record'], true)['seq'] ?? -1) !== $seq) {
                $broken = 'its sequence number was changed';
            }
            if ($broken !== null) {
                return ['records' => $n, 'first_seq' => $first, 'last_seq' => $seq, 'chain' => 'broken', 'broken_at' => $seq, 'reason' => $broken];
            }
            $lastSeq = $seq;
            $lastHash = $row['hash'];
        }

        return ['records' => $n, 'first_seq' => $first, 'last_seq' => $lastSeq, 'chain' => $n === 0 ? 'empty' : 'ok', 'broken_at' => null, 'reason' => null];
    }

    /**
     * Append a record: the next sequence number, the chain, the row, syslog.
     * Never throws: an audit trail that cannot be written is said in the
     * application log, and the request it describes has already been answered.
     */
    public function record(array $entry): ?array
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            try {
                $row = DB::transaction(function () use ($entry) {
                    $last = DB::table(self::TABLE)->orderByDesc('seq')->first(['seq', 'hash']);
                    $seq = $last ? ((int) $last->seq + 1) : 1;
                    $prev = $last?->hash;
                    $record = ['v' => 1, 'seq' => $seq, 'ts' => gmdate('Y-m-d\TH:i:s\Z')] + $entry + ['prev' => $prev];
                    $canonical = self::canonical($record);
                    $hash = self::chainHash($prev, $canonical);
                    DB::table(self::TABLE)->insert([
                        'seq' => $seq,
                        'created_at' => gmdate('Y-m-d H:i:s'),
                        'event' => mb_substr((string) ($entry['event'] ?? 'api.request'), 0, 32),
                        'method' => mb_substr((string) ($entry['method'] ?? ''), 0, 8),
                        'path' => mb_substr((string) ($entry['path'] ?? ''), 0, 255),
                        'status' => (int) ($entry['status'] ?? 0),
                        'token_id' => $entry['token']['id'] ?? null,
                        'token_name' => isset($entry['token']['name']) ? mb_substr((string) $entry['token']['name'], 0, 255) : null,
                        'ip' => isset($entry['ip']) ? mb_substr((string) $entry['ip'], 0, 45) : null,
                        'actor' => $entry['actor'] ?? null,
                        'app' => isset($entry['app']) ? mb_substr((string) $entry['app'], 0, 64) : null,
                        'job_id' => isset($entry['job_id']) ? mb_substr((string) $entry['job_id'], 0, 64) : null,
                        'record' => $canonical,
                        'prev_hash' => $prev,
                        'hash' => $hash,
                    ]);

                    return ['seq' => $seq, 'canonical' => $canonical, 'hash' => $hash];
                });
                $this->toSyslog($row['canonical'], $row['hash']);
                $this->maybePrune();

                return $row;
            } catch (\Throwable $e) {
                // Two requests took the same number (seq is unique): try again.
                if ($attempt === 5) {
                    report($e);
                }
                usleep(random_int(5_000, 40_000));
            }
        }

        return null;
    }

    /** Root's copy: authpriv → auth.log, and (Cipi ≥ 5.29.0) /var/log/cipi/audit.log. */
    protected function toSyslog(string $canonical, string $hash): void
    {
        if (! config('cipi.audit.syslog', true) || ! function_exists('openlog')) {
            return;
        }
        $line = substr($canonical, 0, -1) . ',"hash":"' . $hash . '"}';
        if (@openlog('cipi-api', LOG_PID | LOG_ODELAY, LOG_AUTHPRIV)) {
            @syslog(LOG_NOTICE, $line);
            @closelog();
        }
    }

    protected function maybePrune(): void
    {
        if (random_int(1, 500) !== 1) {
            return;
        }
        $days = max(30, (int) config('cipi.audit.retention_days', 365));
        DB::table(self::TABLE)->where('created_at', '<', gmdate('Y-m-d H:i:s', time() - $days * 86400))->delete();
    }

    /**
     * Records, newest first.
     *
     * @return array{data: list<array>, meta: array}
     */
    public function list(array $f): array
    {
        $days = min(3650, max(1, (int) ($f['days'] ?? 7)));
        $perPage = min(200, max(1, (int) ($f['per_page'] ?? 50)));
        $page = max(1, (int) ($f['page'] ?? 1));
        $q = $this->query($f, $days);
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('seq')->forPage($page, $perPage)->get(['record', 'hash']);

        return ['data' => self::decodeRows($rows), 'meta' => ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'days' => $days]];
    }

    /**
     * The newest $limit records of the period and how many it has: one side of
     * a list merged with the server's ledger (CipiAuditFeedService).
     *
     * @return array{records: list<array>, total: int}
     */
    public function newest(array $f, int $limit): array
    {
        $days = min(3650, max(1, (int) ($f['days'] ?? 7)));
        $q = $this->query($f, $days);
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('seq')->limit(max(1, min(5000, $limit)))->get(['record', 'hash']);

        return ['records' => self::decodeRows($rows), 'total' => $total];
    }

    /** @return list<array> */
    protected static function decodeRows(iterable $rows): array
    {
        $data = [];
        foreach ($rows as $r) {
            $rec = json_decode((string) $r->record, true) ?: [];
            unset($rec['prev']);
            $data[] = ['source' => 'api'] + $rec + ['hash' => $r->hash];
        }

        return $data;
    }

    /** The filtered query of the period. include_audit_reads=false leaves out who opened the trail itself. */
    protected function query(array $f, int $days)
    {
        $q = DB::table(self::TABLE)->where('created_at', '>=', gmdate('Y-m-d H:i:s', time() - $days * 86400));
        if (array_key_exists('include_audit_reads', $f) && ! filter_var($f['include_audit_reads'], FILTER_VALIDATE_BOOLEAN)) {
            $q->where(function ($w) {
                $w->where('path', 'not like', '/api/audit-log%')->orWhere('event', '!=', 'api.read');
            });
        }
        foreach (['token' => 'token_name', 'app' => 'app', 'event' => 'event', 'actor' => 'actor', 'ip' => 'ip'] as $in => $col) {
            if (isset($f[$in]) && $f[$in] !== '') {
                $q->where($col, (string) $f[$in]);
            }
        }
        if (! empty($f['method'])) {
            $q->where('method', strtoupper((string) $f['method']));
        }
        if (! empty($f['status'])) {
            $s = (string) $f['status'];
            if (preg_match('/^([1-5])xx$/i', $s, $m)) {
                $q->whereBetween('status', [(int) $m[1] * 100, (int) $m[1] * 100 + 99]);
            } elseif (ctype_digit($s)) {
                $q->where('status', (int) $s);
            }
        }

        return $q;
    }

    /** The whole chain, walked in chunks. */
    public function verify(): array
    {
        $gen = (function () {
            foreach (DB::table(self::TABLE)->select(['id', 'seq', 'record', 'prev_hash', 'hash'])->lazyById(500, 'seq') as $r) {
                yield (array) $r;
            }
        })();

        return self::verifyRows($gen);
    }
}
