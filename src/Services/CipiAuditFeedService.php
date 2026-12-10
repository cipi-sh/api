<?php

namespace CipiApi\Services;

/**
 * One list of who changed what (1.58.0): the API's own audit trail (the
 * panel, the API, MCP — token, address, the person signed in) and the
 * server's ledger (`cipi audit`: `sudo cipi …` over SSH, cron, timers — the
 * user PAM logged in, the SSH key and address of the session), newest first.
 *
 * What the panel did through the API is in both: the server's records of
 * origin `api` are left out of the merged list, the API's say more (which
 * token, who was signed in). `source=server` shows them all.
 *
 * Filters that only one side knows narrow the list to it: token, method and
 * status are the API's; event cli.action is the server's.
 */
class CipiAuditFeedService
{
    public const SOURCES = ['all', 'api', 'server'];

    public const API_EVENTS = ['api.request', 'api.read', 'mcp.call', 'auth.denied'];

    public function __construct(
        protected CipiAuditTrailService $trail,
        protected CipiServerAuditService $server,
    ) {}

    /** Which sides a request reads, given its filters. @return list<string> */
    public static function sides(array $f): array
    {
        $source = in_array($f['source'] ?? 'all', self::SOURCES, true) ? ($f['source'] ?? 'all') : 'all';
        $event = (string) ($f['event'] ?? '');
        $apiOnly = ! empty($f['token']) || ! empty($f['method']) || ! empty($f['status']) || in_array($event, self::API_EVENTS, true);
        $serverOnly = $event === 'cli.action';
        $sides = match ($source) {
            'api' => ['api'],
            'server' => ['server'],
            default => ['api', 'server'],
        };
        if ($apiOnly) {
            $sides = array_values(array_diff($sides, ['server']));
        }
        if ($serverOnly) {
            $sides = array_values(array_diff($sides, ['api']));
        }

        return $sides;
    }

    /**
     * Newest first, both sides together: page $page of $perPage out of the
     * newest page×perPage of each side.
     *
     * @param  list<array>  $a
     * @param  list<array>  $b
     * @return list<array>
     */
    public static function mergePage(array $a, array $b, int $page, int $perPage): array
    {
        $all = array_merge($a, $b);
        usort($all, function (array $x, array $y): int {
            $c = strcmp((string) ($y['ts'] ?? ''), (string) ($x['ts'] ?? ''));
            if ($c !== 0) {
                return $c;
            }
            // Same second: the server's record first (the API answers after the CLI it ran), then by number.
            $c = strcmp((string) ($y['source'] ?? ''), (string) ($x['source'] ?? ''));

            return $c !== 0 ? $c : ((int) ($y['seq'] ?? 0) <=> (int) ($x['seq'] ?? 0));
        });

        return array_slice($all, ($page - 1) * $perPage, $perPage);
    }

    /**
     * @return array{data: list<array>, meta: array}
     */
    public function list(array $f): array
    {
        $days = min(3650, max(1, (int) ($f['days'] ?? 7)));
        $perPage = min(200, max(1, (int) ($f['per_page'] ?? 50)));
        $page = max(1, (int) ($f['page'] ?? 1));
        $sides = self::sides($f);
        $source = count($sides) === 2 ? 'all' : ($sides[0] ?? 'api');
        $need = $page * $perPage;
        $truncated = $need > CipiServerAuditService::MAX_FETCH;
        $need = min($need, CipiServerAuditService::MAX_FETCH);

        $meta = ['page' => $page, 'per_page' => $perPage, 'days' => $days, 'source' => $source, 'sources' => []];
        $api = ['records' => [], 'total' => 0];
        $srv = ['records' => [], 'total' => 0];

        if (in_array('api', $sides, true)) {
            if ($sides === ['api']) {
                $one = $this->trail->list(['days' => $days, 'page' => $page, 'per_page' => $perPage] + $f);
                $meta['sources']['api'] = ['total' => $one['meta']['total']];
                $meta['total'] = $one['meta']['total'];
                if (($f['source'] ?? 'all') === 'all') {
                    // Asked for both; the filters (token, method, status, an API event) are the API's.
                    $meta['sources']['server'] = $this->serverState() + ['filtered_out' => true];
                }

                return ['data' => $one['data'], 'meta' => $meta];
            }
            $api = $this->trail->newest(['days' => $days] + $f, $need);
            $meta['sources']['api'] = ['total' => $api['total']];
        }

        if (in_array('server', $sides, true)) {
            $state = $this->serverState();
            $actor = isset($f['actor']) && is_string($f['actor']) && $f['actor'] !== '' ? $f['actor'] : null;
            if ($state['available'] && $actor !== null && preg_match('#^[A-Za-z0-9._@:+=/ -]{1,64}$#', $actor) !== 1) {
                // Not a user or key name the server records: nothing of its matches.
                $state['total'] = 0;
            } elseif ($state['available']) {
                try {
                    $app = isset($f['app']) && is_string($f['app']) ? $f['app'] : null;
                    $srv = $this->server->newest($days, $need, $app, $actor, $source === 'server');
                    if (! empty($f['ip'])) {
                        $srv['records'] = array_values(array_filter($srv['records'], fn ($r) => ($r['ip'] ?? '') === $f['ip']));
                        $srv['total'] = count($srv['records']);
                    }
                    $state['total'] = $srv['total'];
                    $state['ledger'] = $srv['ledger'];
                } catch (\Throwable $e) {
                    $state = ['available' => false, 'total' => 0, 'reason' => mb_substr($e->getMessage(), 0, 300)];
                }
            }
            $meta['sources']['server'] = $state;
        }

        $meta['total'] = $api['total'] + $srv['total'];
        if ($truncated) {
            $meta['truncated'] = 'Only the newest ' . CipiServerAuditService::MAX_FETCH . ' records of each side are paged here: narrow the period or the filters.';
        }

        return ['data' => self::mergePage($api['records'], $srv['records'], $page, $perPage), 'meta' => $meta];
    }

    /** Both chains: the API's (the fields it always had) and the server's ledger under `server`. */
    public function verify(): array
    {
        return $this->trail->verify() + ['server' => $this->server->verify()];
    }

    /** @return array{available: bool, total: int, reason?: string} */
    protected function serverState(): array
    {
        $reason = $this->server->unavailableReason();

        return $reason === null ? ['available' => true, 'total' => 0] : ['available' => false, 'total' => 0, 'reason' => $reason];
    }
}
