<?php

namespace CipiApi\Services;

/**
 * The server's firewall (Cipi CLI ≥ 5.14.0): UFW, fail2ban and CrowdSec.
 *
 * One read — `cipi firewall status --json` — and the changes the panel may
 * make: open a port (`firewall allow`), remove what allow made (`firewall
 * remove`), block or unblock an address, the fail2ban threshold, unban, and
 * CrowdSec's allowlist; enabling and disabling CrowdSec are jobs (see the
 * controller). Everything is validated here before a command is built, and
 * the CLI checks it again: it never closes the ports the server is reached
 * on, never undoes a Zero Trust lock, and ignores --force from the panel.
 *
 * What the API adds on top: it never blocks the address the request comes
 * from (the panel would lose the server), and enabling CrowdSec allowlists it.
 *
 * CrowdSec's rescue listener can be left off (Cipi 5.32.0): the CLI refuses
 * unless there is another way back after a ban — a mesh network, SSH through
 * the Cloudflare Tunnel, an allowlisted address such as the panel's — or
 * `console_access` says the provider's console is one. Reading or rotating
 * the token stays on the box.
 */
class CipiFirewallService
{
    /** The core whose `cipi firewall status --json` and panel sudoers this needs. */
    public const MIN_CIPI = '5.14.0';

    /** The core that reports `real_ip` and lets the panel run `cipi nginx real-ip`. */
    public const REAL_IP_MIN_CIPI = '5.15.0';

    /** The core that reports `protocols` and lets the panel run `cipi nginx http2|http3`. */
    public const PROTOCOLS_MIN_CIPI = '5.22.0';

    /** `cipi ban lift --from` (one source) and `cipi ban check` (5.31.0). */
    public const BAN_MIN_CIPI = '5.31.0';

    /** CrowdSec without its rescue listener: `enable --no-rescue`, `rescue on|off` (5.32.0, issue #627). */
    public const RESCUE_MIN_CIPI = '5.32.0';

    /** A fail2ban jail (sshd, recidive, …) or crowdsec: what `--from` takes. */
    private const SOURCE_RE = '/^[A-Za-z0-9_.-]{1,64}$/';

    public function __construct(
        protected CipiCliService $cli,
        protected CipiVersionService $version,
        protected CipiIpWhitelistService $ips,
    ) {}

    /** @throws \RuntimeException on a core older than 5.14.0 */
    public function requireCore(string $feature = 'The firewall from the panel'): void
    {
        $this->version->require(self::MIN_CIPI, $feature);
    }

    // ── read ──────────────────────────────────────────────────────

    /**
     * @return array{ufw: array, protected_ports: list<int>, zero_trust: array, fail2ban: array, crowdsec: array, real_ip: ?array, protocols: ?array}
     */
    public function status(): array
    {
        $this->requireCore();
        $result = $this->cli->run('firewall status --json');
        if ($result['exit_code'] !== 0) {
            throw new \RuntimeException(self::plain($result['output'] ?? '') ?: 'cipi firewall status failed');
        }
        $decoded = json_decode(trim((string) ($result['output'] ?? '')), true);
        if (! is_array($decoded)) {
            throw new \RuntimeException('cipi firewall status --json returned invalid JSON');
        }

        return self::normalizeStatus($decoded);
    }

    /**
     * The CLI's JSON with every key present and typed: a client can read it
     * without checking what an older or partial answer left out.
     */
    public static function normalizeStatus(array $s): array
    {
        $ufw = is_array($s['ufw'] ?? null) ? $s['ufw'] : [];
        $f2b = is_array($s['fail2ban'] ?? null) ? $s['fail2ban'] : [];
        $cs = is_array($s['crowdsec'] ?? null) ? $s['crowdsec'] : [];
        $zt = is_array($s['zero_trust'] ?? null) ? $s['zero_trust'] : [];
        $int = static fn ($v): ?int => is_numeric($v) ? (int) $v : null;
        $strings = static fn ($v): array => array_values(array_map('strval', array_filter(is_array($v) ? $v : [], 'is_scalar')));

        $rules = [];
        foreach (is_array($ufw['rules'] ?? null) ? $ufw['rules'] : [] as $r) {
            if (! is_array($r)) {
                continue;
            }
            $rules[] = [
                'action' => (string) ($r['action'] ?? ''),
                'port' => (string) ($r['port'] ?? 'any'),
                'proto' => (string) ($r['proto'] ?? 'any'),
                'from' => (string) ($r['from'] ?? 'any'),
                'to' => (string) ($r['to'] ?? 'any'),
                'direction' => (string) ($r['direction'] ?? 'in'),
                'interface' => (string) ($r['interface'] ?? ''),
                'app' => (string) ($r['app'] ?? ''),
                'comment' => (string) ($r['comment'] ?? ''),
                'family' => in_array($r['family'] ?? null, ['both', 'v4', 'v6'], true) ? $r['family'] : 'both',
                'log' => (bool) ($r['log'] ?? false),
                'kind' => in_array($r['kind'] ?? null, ['port', 'block', 'other'], true) ? $r['kind'] : 'other',
                'managed_by' => (string) ($r['managed_by'] ?? ''),
                'protected' => (bool) ($r['protected'] ?? false),
                'removable' => (bool) ($r['removable'] ?? false),
            ];
        }

        $jails = [];
        foreach (is_array($f2b['jails'] ?? null) ? $f2b['jails'] : [] as $j) {
            if (is_array($j) && is_string($j['jail'] ?? null)) {
                $banned = $strings($j['banned'] ?? []);
                $jails[] = [
                    'jail' => $j['jail'],
                    'banned' => $banned,
                    'count' => (int) ($j['count'] ?? 0),
                    'total' => (int) ($j['total'] ?? 0),
                    'failed' => (int) ($j['failed'] ?? 0),
                    // 5.31.0: recidive keeps repeat offenders out for longer; each ban with its times
                    // (an older core: the addresses, no times).
                    'repeat_offenders' => (bool) ($j['repeat_offenders'] ?? ($j['jail'] === 'recidive')),
                    'bans' => self::normalizeBans($j['bans'] ?? null, $banned),
                ];
            }
        }

        $decisions = [];
        foreach (is_array($cs['decisions'] ?? null) ? $cs['decisions'] : [] as $d) {
            if (is_array($d) && ($d['ip'] ?? '') !== '') {
                $decisions[] = [
                    'ip' => (string) $d['ip'],
                    'scope' => (string) ($d['scope'] ?? ''),
                    'type' => (string) ($d['type'] ?? ''),
                    'reason' => (string) ($d['reason'] ?? ''),
                    'origin' => (string) ($d['origin'] ?? ''),
                    'duration' => (string) ($d['duration'] ?? ''),
                ];
            }
        }

        $rip = is_array($s['real_ip'] ?? null) ? $s['real_ip'] : null;
        $proto = is_array($s['protocols'] ?? null) ? $s['protocols'] : null;
        $h2 = is_array($proto['http2'] ?? null) ? $proto['http2'] : [];
        $h3 = is_array($proto['http3'] ?? null) ? $proto['http3'] : [];
        $ngx = is_array($proto['nginx'] ?? null) ? $proto['nginx'] : [];
        $reason = static fn ($v): ?string => is_string($v) && $v !== '' ? $v : null;

        return [
            'ufw' => [
                'installed' => (bool) ($ufw['installed'] ?? false),
                'active' => (bool) ($ufw['active'] ?? false),
                'default_incoming' => isset($ufw['default_incoming']) ? (string) $ufw['default_incoming'] : null,
                'default_outgoing' => isset($ufw['default_outgoing']) ? (string) $ufw['default_outgoing'] : null,
                'rules' => $rules,
            ],
            'protected_ports' => array_values(array_map('intval', array_filter(is_array($s['protected_ports'] ?? null) ? $s['protected_ports'] : [], 'is_numeric'))),
            'zero_trust' => [
                'lock_http' => (bool) ($zt['lock_http'] ?? false),
                'lock_ssh' => (bool) ($zt['lock_ssh'] ?? false),
                // Who holds each lock (Cipi ≥ 5.18.0): cloudflare, tailscale, netbird.
                // An older core says nothing, and a lock is then Cloudflare's.
                'by' => [
                    'http' => $strings(is_array($zt['by'] ?? null) ? ($zt['by']['http'] ?? []) : []),
                    'ssh' => $strings(is_array($zt['by'] ?? null) ? ($zt['by']['ssh'] ?? []) : []),
                ],
            ],
            'fail2ban' => [
                'installed' => (bool) ($f2b['installed'] ?? false),
                'running' => (bool) ($f2b['running'] ?? false),
                'attempts' => $int($f2b['attempts'] ?? null),
                'attempts_default' => $int($f2b['attempts_default'] ?? null),
                'attempts_custom' => $int($f2b['attempts_custom'] ?? null),
                'attempts_pending' => (bool) ($f2b['attempts_pending'] ?? false),
                'findtime' => $int($f2b['findtime'] ?? null),
                'bantime' => $int($f2b['bantime'] ?? null),
                'jails' => $jails,
            ],
            'crowdsec' => [
                'installed' => (bool) ($cs['installed'] ?? false),
                'running' => (bool) ($cs['running'] ?? false),
                'bouncer' => (string) ($cs['bouncer'] ?? 'not installed'),
                'mode' => (string) ($cs['mode'] ?? ''),
                'rescue' => (string) ($cs['rescue'] ?? 'stopped'),
                'rescue_port' => $int($cs['rescue_port'] ?? null),
                // Left off by the operator (Cipi 5.32.0), and the ways back after a
                // ban other than the rescue: false and [] from an older core.
                'rescue_off' => (bool) ($cs['rescue_off'] ?? false),
                'rescue_console_access' => (bool) ($cs['rescue_console_access'] ?? false),
                'recovery' => self::recovery($cs['recovery'] ?? []),
                'allowlist' => $strings($cs['allowlist'] ?? []),
                'decisions' => $decisions,
                'ram_available_mb' => $int($cs['ram_available_mb'] ?? null),
                'ram_required_mb' => $int($cs['ram_required_mb'] ?? null),
                'enable_blockers' => $strings($cs['enable_blockers'] ?? []),
            ],
            // null: a core that does not report it (and does not let the panel change it).
            'real_ip' => $rip === null ? null : [
                'enabled' => (bool) ($rip['enabled'] ?? false),
                'provider' => is_string($rip['provider'] ?? null) ? $rip['provider'] : null,
                'header' => is_string($rip['header'] ?? null) ? $rip['header'] : null,
                'kept_by' => in_array($rip['kept_by'] ?? null, ['real-ip', 'zero-trust', 'both', 'other'], true) ? $rip['kept_by'] : null,
                'ranges' => (int) ($rip['ranges'] ?? 0),
                'refreshed_at' => is_string($rip['refreshed_at'] ?? null) ? $rip['refreshed_at'] : null,
                'nightly_refresh' => (bool) ($rip['nightly_refresh'] ?? false),
                'can_disable' => (bool) ($rip['can_disable'] ?? false),
                'bans_active' => (bool) ($rip['bans_active'] ?? false),
            ],
            // HTTP/2 and HTTP/3 (`cipi nginx http2|http3`). null: a core that does
            // not report them (and does not let the panel change them).
            'protocols' => $proto === null ? null : [
                'nginx' => [
                    'version' => $reason($ngx['version'] ?? null),
                    'security' => in_array($ngx['security'] ?? null, ['patched', 'vulnerable', 'distro', 'none'], true) ? $ngx['security'] : null,
                    'floor' => $reason($ngx['floor'] ?? null),
                    // Its patch releases every night (`cipi autoupdate`); null: not said.
                    'autoupdate' => is_bool($ngx['autoupdate'] ?? null) ? $ngx['autoupdate'] : null,
                ],
                'http2' => [
                    'enabled' => (bool) ($h2['enabled'] ?? false),
                    'available' => (bool) ($h2['available'] ?? false),
                    'reason' => $reason($h2['reason'] ?? null),
                    'elsewhere' => $strings($h2['elsewhere'] ?? []),
                ],
                'http3' => [
                    'enabled' => (bool) ($h3['enabled'] ?? false),
                    'available' => (bool) ($h3['available'] ?? false),
                    'reason' => $reason($h3['reason'] ?? null),
                    'elsewhere' => $strings($h3['elsewhere'] ?? []),
                    'https_vhosts' => (int) ($h3['https_vhosts'] ?? 0),
                    'vhosts' => (int) ($h3['vhosts'] ?? 0),
                    'without' => $strings($h3['without'] ?? []),
                    // 443/udp in the firewall; who keeps it closed with 80/443.
                    'udp' => in_array($h3['udp'] ?? null, ['open', 'closed', 'no-firewall'], true) ? $h3['udp'] : 'closed',
                    'held_by' => $strings($h3['held_by'] ?? []),
                ],
            ],
        ];
    }

    // ── validation ────────────────────────────────────────────────

    /** A port (1–65535) or a range (8000:8100), without leading zeros; null when it is neither. */
    public static function normalizePort(mixed $port): ?string
    {
        $port = trim((string) (is_scalar($port) ? $port : ''));
        if (! preg_match('/^(\d{1,5})(?::(\d{1,5}))?$/', $port, $m)) {
            return null;
        }
        $lo = (int) $m[1];
        if ($lo < 1 || $lo > 65535) {
            return null;
        }
        if (! isset($m[2]) || $m[2] === '') {
            return (string) $lo;
        }
        $hi = (int) $m[2];

        return $hi > $lo && $hi <= 65535 ? $lo.':'.$hi : null;
    }

    /** An IPv4/IPv6 address or CIDR range, as the CLI accepts it. */
    public function isAddress(mixed $net): bool
    {
        return is_string($net) && $net !== '' && $net !== '*' && strlen($net) <= 49 && $this->ips->isValidEntry($net);
    }

    /** Wider than IPv4 /8 or IPv6 /16: blocking it would take in a good part of the Internet. */
    public static function tooWide(string $net): bool
    {
        if (! str_contains($net, '/')) {
            return false;
        }
        $mask = (int) substr($net, strpos($net, '/') + 1);

        return str_contains($net, ':') ? $mask < 16 : $mask < 8;
    }

    /** The request's address, IPv4-mapped IPv6 written as IPv4. */
    public function clientIp(?string $ip): string
    {
        return $this->ips->normalizeClientIp((string) $ip);
    }

    /** True when blocking $net would take in $client — the panel, or whoever calls the API. */
    public function takesIn(string $net, string $client): bool
    {
        return $client !== '' && $this->ips->ipMatches($client, $net);
    }

    // ── changes ───────────────────────────────────────────────────

    public function allow(string $port, ?string $from, string $proto = 'tcp'): string
    {
        $cmd = 'firewall allow '.escapeshellarg($port);
        if ($from !== null && $from !== '') {
            $cmd .= ' --from='.escapeshellarg($from);
        }
        if ($proto !== 'tcp') {
            $cmd .= ' --proto='.escapeshellarg($proto);
        }

        return $this->change($cmd, 'cipi firewall allow failed');
    }

    /** $action allow|deny — the rule made by `firewall allow` or `deny`. */
    public function remove(string $port, ?string $from, string $proto = 'tcp', string $action = 'allow'): string
    {
        $cmd = 'firewall remove '.escapeshellarg($port);
        if ($from !== null && $from !== '') {
            $cmd .= ' --from='.escapeshellarg($from);
        }
        if ($proto !== 'tcp') {
            $cmd .= ' --proto='.escapeshellarg($proto);
        }
        if ($action === 'deny') {
            $cmd .= ' --deny';
        }

        return $this->change($cmd, 'cipi firewall remove failed');
    }

    public function block(string $net): string
    {
        return $this->change('firewall block '.escapeshellarg($net), 'cipi firewall block failed');
    }

    public function unblock(string $net): string
    {
        return $this->change('firewall unblock '.escapeshellarg($net), 'cipi firewall unblock failed');
    }

    /** null: back to the default (3). */
    public function attempts(?int $attempts): string
    {
        return $this->change('firewall attempts '.($attempts === null ? 'default' : (string) $attempts), 'cipi firewall attempts failed');
    }

    /**
     * fail2ban's jails and CrowdSec's decisions alike (`cipi ban unban`, any core), or one
     * source with `$from` — a jail (recidive, sshd, …) or crowdsec (`cipi ban lift --from`, 5.31.0).
     */
    public function unban(string $ip, ?string $from = null): string
    {
        if ($from === null) {
            $out = $this->change('ban unban '.escapeshellarg($ip), 'cipi ban unban failed');
            if (str_contains($out, 'is not currently banned')) {
                throw new \InvalidArgumentException("{$ip} is not currently banned");
            }

            return $out;
        }
        $this->version->require(self::BAN_MIN_CIPI, 'Lifting one ban of an address (cipi ban lift --from)');
        $out = $this->change('ban lift '.escapeshellarg($ip).' --from='.escapeshellarg($from), 'cipi ban lift failed');
        if (str_contains($out, "is not banned in {$from}")) {
            throw new \InvalidArgumentException("{$ip} is not banned in {$from}");
        }

        return $out;
    }

    /**
     * Where an address is banned now (`cipi ban check --json`, 5.31.0): {ip, banned, bans: [{source:
     * fail2ban, jail, repeat_offenders, since, until, bantime, left, permanent} | {source: crowdsec,
     * reason, duration, origin}], fail2ban, crowdsec}.
     */
    public function checkBan(string $ip): array
    {
        $this->version->require(self::BAN_MIN_CIPI, 'Checking where an address is banned (cipi ban check)');
        $result = $this->cli->run('ban check '.escapeshellarg($ip).' --json');
        if ($result['exit_code'] !== 0) {
            throw new \InvalidArgumentException(self::plain($result['output'] ?? '') ?: 'cipi ban check failed');
        }
        $d = json_decode(trim((string) ($result['output'] ?? '')), true);
        if (! is_array($d)) {
            throw new \RuntimeException('cipi ban check --json returned invalid JSON');
        }
        $bans = [];
        foreach (is_array($d['bans'] ?? null) ? $d['bans'] : [] as $b) {
            if (! is_array($b)) {
                continue;
            }
            $bans[] = ($b['source'] ?? '') === 'crowdsec'
                ? ['source' => 'crowdsec', 'reason' => (string) ($b['reason'] ?? ''), 'duration' => (string) ($b['duration'] ?? ''), 'origin' => (string) ($b['origin'] ?? '')]
                : ['source' => 'fail2ban', 'jail' => (string) ($b['jail'] ?? ''), 'repeat_offenders' => (bool) ($b['repeat_offenders'] ?? false)]
                    + self::banTimes($b);
        }

        return [
            'ip' => (string) ($d['ip'] ?? $ip),
            'banned' => $bans !== [],
            'bans' => $bans,
            'fail2ban' => (bool) ($d['fail2ban'] ?? false),
            'crowdsec' => (bool) ($d['crowdsec'] ?? false),
        ];
    }

    /** A jail or crowdsec, as `--from` takes it. */
    public static function isSource(string $from): bool
    {
        return preg_match(self::SOURCE_RE, $from) === 1;
    }

    /** @return array{since: ?string, until: ?string, bantime: ?int, left: ?int, permanent: bool} */
    private static function banTimes(array $b): array
    {
        return [
            'since' => is_string($b['since'] ?? null) ? $b['since'] : null,
            'until' => is_string($b['until'] ?? null) ? $b['until'] : null,
            'bantime' => is_numeric($b['bantime'] ?? null) ? (int) $b['bantime'] : null,
            'left' => is_numeric($b['left'] ?? null) ? (int) $b['left'] : null,
            'permanent' => (bool) ($b['permanent'] ?? false),
        ];
    }

    /** A jail's bans with their times; from the addresses alone when the core gives no times. */
    private static function normalizeBans(mixed $bans, array $banned): array
    {
        $out = [];
        foreach (is_array($bans) ? $bans : [] as $b) {
            if (is_array($b) && is_string($b['ip'] ?? null) && $b['ip'] !== '') {
                $out[] = ['ip' => $b['ip']] + self::banTimes($b);
            }
        }
        if ($out === []) {
            foreach ($banned as $ip) {
                $out[] = ['ip' => $ip] + self::banTimes([]);
            }
        }

        return $out;
    }

    public function crowdsecAllow(string $net): string
    {
        return $this->change('crowdsec allow '.escapeshellarg($net), 'cipi crowdsec allow failed');
    }

    public function crowdsecUnallow(string $net): string
    {
        $out = $this->change('crowdsec unallow '.escapeshellarg($net), 'cipi crowdsec unallow failed');
        if (str_contains($out, 'is not on the extra allowlist')) {
            throw new \InvalidArgumentException("{$net} is not on the CrowdSec allowlist");
        }

        return $out;
    }

    // ── the visitor's address behind Cloudflare (`cipi nginx real-ip`) ──

    /** nginx takes the visitor's address from Cloudflare (CF-Connecting-IP); again: the ranges refreshed. */
    public function realIpEnable(): string
    {
        $this->version->require(self::REAL_IP_MIN_CIPI, 'Cloudflare real IP from the panel');

        return $this->change('nginx real-ip cloudflare', 'cipi nginx real-ip cloudflare failed');
    }

    /** Cloudflare's ranges fetched again (nginx, fail2ban, CrowdSec); the server does it every night too. */
    public function realIpRefresh(): string
    {
        $this->version->require(self::REAL_IP_MIN_CIPI, 'Cloudflare real IP from the panel');

        return $this->change('nginx real-ip refresh', 'cipi nginx real-ip refresh failed');
    }

    /**
     * Back to the address of each connection. --yes: the panel asked first,
     * with what the CLI warns of (fail2ban or CrowdSec could ban Cloudflare).
     * Zero Trust keeps it on; the CLI says so and changes nothing.
     */
    public function realIpDisable(): string
    {
        $this->version->require(self::REAL_IP_MIN_CIPI, 'Cloudflare real IP from the panel');

        return $this->change('nginx real-ip off --yes', 'cipi nginx real-ip off failed');
    }

    // ── HTTP/2 and HTTP/3 (`cipi nginx http2|http3`) ──────────────

    /**
     * One of the two, on or off, for the whole server. HTTP/2: every HTTPS
     * vhost. HTTP/3: QUIC on 443/udp for every app with a certificate, and the
     * port in the firewall. The CLI tests nginx before it reloads and puts
     * every file back when nginx refuses; it refuses an nginx that cannot do
     * it or is below its security floor, and there is no --force from here.
     *
     * @param  'http2'|'http3'  $protocol
     */
    public function protocol(string $protocol, bool $on): string
    {
        if (! in_array($protocol, ['http2', 'http3'], true)) {
            throw new \InvalidArgumentException('The protocol is http2 or http3.');
        }
        $label = $protocol === 'http3' ? 'HTTP/3' : 'HTTP/2';
        $this->version->require(self::PROTOCOLS_MIN_CIPI, "{$label} from the panel");
        $command = "nginx {$protocol} ".($on ? 'on' : 'off');

        return $this->change($command, "cipi {$command} failed");
    }

    /**
     * `crowdsec enable`, for a job: the caller's address goes on the allowlist.
     * `$rescue`: true starts the rescue listener, false leaves it off, null
     * keeps what the server was left with (on unless turned off).
     */
    public static function crowdsecEnableCommand(string $client, ?bool $rescue = null, bool $consoleAccess = false): string
    {
        return 'crowdsec enable'
            .($rescue === false ? ' --no-rescue'.($consoleAccess ? ' --console-access' : '') : '')
            .($rescue === true ? ' --rescue' : '')
            .($client !== '' ? ' --allow='.escapeshellarg($client) : '');
    }

    /** The rescue choice needs a core that knows it: an older one would start the listener all the same. */
    public function requireRescueChoice(): void
    {
        $this->version->require(self::RESCUE_MIN_CIPI, 'CrowdSec without its rescue listener');
    }

    /**
     * The rescue listener on (a new token, mailed) or off (no port, no token).
     * Off is refused by the CLI without another way back after a ban, unless
     * `$consoleAccess` says the provider's console is one: a 422 with its words.
     */
    public function crowdsecRescue(bool $on, bool $consoleAccess = false): string
    {
        $this->requireRescueChoice();
        $command = $on ? 'crowdsec rescue on' : 'crowdsec rescue off'.($consoleAccess ? ' --console-access' : '');

        return $this->change($command, "cipi {$command} failed");
    }

    /**
     * The ways back after a ban, as the CLI lists them: {kind, detail}.
     *
     * @return list<array{kind: string, detail: string}>
     */
    public static function recovery(mixed $list): array
    {
        $out = [];
        foreach (is_array($list) ? $list : [] as $r) {
            if (is_array($r) && in_array($r['kind'] ?? null, ['mesh', 'cloudflare-ssh', 'allowlist'], true)) {
                $out[] = ['kind' => $r['kind'], 'detail' => is_string($r['detail'] ?? null) ? $r['detail'] : ''];
            }
        }

        return $out;
    }

    /**
     * Run a change; the CLI's refusal (a protected port, a Zero Trust lock,
     * a rule that is not there) is an InvalidArgumentException with its
     * message, without colours.
     */
    protected function change(string $command, string $fallback): string
    {
        $this->requireCore();
        $result = $this->cli->run($command);
        $out = self::plain($result['output'] ?? '');
        if ($result['exit_code'] !== 0) {
            throw new \InvalidArgumentException($out !== '' ? $out : $fallback);
        }

        return $out;
    }

    /** The CLI's output for people: no colours, no [INFO]/[ERROR] tags, no blank lines. */
    public static function plain(string $output): string
    {
        $text = preg_replace('/\x1b\[[0-9;]*[A-Za-z]/', '', $output) ?? $output;
        $text = preg_replace('/^\[(INFO|WARN|ERROR)\]\s*/m', '', $text) ?? $text;
        $text = preg_replace('/^[✓✗→]\s*/mu', '', $text) ?? $text;

        return trim(preg_replace('/\n\s*\n+/', "\n", $text) ?? $text);
    }
}
