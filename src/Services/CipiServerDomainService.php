<?php

namespace CipiApi\Services;

/**
 * The server's own domain (`cipi server domain`, Cipi CLI ≥ 5.24.0): a
 * wildcard record that points at the server — `*.example.com`, or a level
 * down, `*.cipi.example.com` — under which Cipi makes names of its own:
 * `webhooks.<domain>/<app>` (the Git webhook of every app, answered by Cipi,
 * so cipi/agent is optional), `api.<domain>` (what `cipi api` suggests) and
 * `<app>-<branch>-<random>.<domain>` (the previews of a branch).
 *
 * Read from `sudo cipi server domain status --json`. Setting and removing
 * are commands for a job (setCommand, removeCommand): the CLI asks the DNS
 * and a certificate, and its refusal — a record that is not a wildcard, a
 * name an app already has — is the job's error, in its words.
 */
class CipiServerDomainService
{
    public const MIN_CIPI = '5.24.0';

    public function __construct(
        protected CipiCliService $cli,
        protected CipiVersionService $version,
    ) {}

    /**
     * @return array{configured: bool, domain: ?string, wildcard: ?string, webhooks: ?array{host: string, url: string, certificate: bool, https: bool, apps: list<string>}, api_suggestion: ?string, api_domain: ?string, preview_pattern: ?string, previews: list<array{name: string, app: string, branch: string, domain: string}>}
     */
    public function status(): array
    {
        $this->version->require(self::MIN_CIPI, 'The server domain');
        $result = $this->cli->run('server domain status --json');
        $plain = $this->plain($result['output'] ?? '');
        if (($result['exit_code'] ?? 1) !== 0) {
            throw new \RuntimeException($plain !== '' ? $plain : 'cipi server domain status failed');
        }
        $decoded = json_decode($plain, true);
        if (! is_array($decoded) || ! array_key_exists('configured', $decoded)) {
            throw new \RuntimeException('Cipi CLI returned invalid JSON (Cipi CLI ≥ '.self::MIN_CIPI.' required)');
        }

        return $this->normalize($decoded);
    }

    /**
     * `server domain set <*.domain> …`, for a job: the DNS check, a
     * certificate and each app's webhook on its Git provider take longer than
     * a request should wait — and the pools of the server, the API's own
     * included, are reloaded on the way. What cannot work is refused here,
     * before anything is queued.
     */
    public function setCommand(string $domain, bool $ssl = true, bool $skipDnsCheck = false): string
    {
        $this->version->require(self::MIN_CIPI, 'The server domain');
        $base = self::base($domain);
        if ($base === null) {
            throw new \InvalidArgumentException('The domain is a wildcard record that points at the server: *.example.com, or *.cipi.example.com');
        }
        $now = $this->status();
        if ($now['configured'] && $now['domain'] !== $base && $now['previews'] !== []) {
            throw new ServerDomainRefusedException("The server's domain is {$now['domain']}, and previews live under it: "
                .implode(', ', array_column($now['previews'], 'name')).'. Delete them first, then set the new domain.');
        }
        $command = 'server domain set '.escapeshellarg('*.'.$base);
        if (! $ssl) {
            $command .= ' --no-ssl';
        }
        if ($skipDnsCheck) {
            $command .= ' --skip-dns-check';
        }

        return $command;
    }

    /**
     * `server domain remove --yes`, for a job. Refused here while previews
     * live under the domain, as the CLI would; null when there is no domain
     * to remove.
     */
    public function removeCommand(): ?string
    {
        $this->version->require(self::MIN_CIPI, 'The server domain');
        $now = $this->status();
        if (! $now['configured']) {
            return null;
        }
        if ($now['previews'] !== []) {
            throw new ServerDomainRefusedException("Previews live under {$now['domain']}: "
                .implode(', ', array_column($now['previews'], 'name')).'. Delete them first.');
        }

        return 'server domain remove --yes';
    }

    /**
     * `cipi server domain sync`: the webhook endpoints written again.
     *
     * @return array<string, mixed>
     */
    public function sync(): array
    {
        $this->version->require(self::MIN_CIPI, 'The server domain');
        $result = $this->cli->run('server domain sync');
        $plain = $this->plain($result['output'] ?? '');
        if (($result['exit_code'] ?? 1) !== 0) {
            throw new ServerDomainRefusedException(self::lastError($plain) ?? 'cipi server domain sync failed');
        }

        return $this->status();
    }

    /** "*.Example.com" → "example.com"; null for what is not a domain. */
    public static function base(string $domain): ?string
    {
        $d = strtolower(trim($domain));
        if (str_starts_with($d, '*.')) {
            $d = substr($d, 2);
        }
        $d = rtrim($d, '.');
        if ($d === '' || strlen($d) > 253
            || ! preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)*\.[a-z]{2,}$/', $d)) {
            return null;
        }

        return $d;
    }

    /** The CLI's own words for a refusal: its first [ERROR] line, with the hint under it. */
    public static function lastError(string $plain): ?string
    {
        $lines = preg_split("/\r\n|\r|\n/", $plain) ?: [];
        foreach ($lines as $i => $line) {
            if (preg_match('/^\[ERROR\]\s*(.+)$/', trim($line), $m)) {
                $message = trim($m[1]);
                $next = trim($lines[$i + 1] ?? '');
                if ($next !== '' && ! str_starts_with($next, '[')) {
                    $message .= ' '.$next;
                }

                return $message;
            }
        }
        $plain = trim($plain);

        return $plain !== '' ? $plain : null;
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    protected function normalize(array $d): array
    {
        $configured = (bool) $d['configured'];
        $webhooks = null;
        if ($configured && is_array($d['webhooks'] ?? null)) {
            $w = $d['webhooks'];
            $webhooks = [
                'host' => (string) ($w['host'] ?? ''),
                'url' => (string) ($w['url'] ?? ''),
                'certificate' => (bool) ($w['certificate'] ?? false),
                'https' => (bool) ($w['https'] ?? false),
                'apps' => array_values(array_filter((array) ($w['apps'] ?? []), 'is_string')),
            ];
        }
        $previews = [];
        foreach ((array) ($d['previews'] ?? []) as $row) {
            if (is_array($row) && is_string($row['name'] ?? null)) {
                $previews[] = [
                    'name' => $row['name'],
                    'app' => (string) ($row['app'] ?? ''),
                    'branch' => (string) ($row['branch'] ?? ''),
                    'domain' => (string) ($row['domain'] ?? ''),
                ];
            }
        }
        $str = fn (string $k): ?string => is_string($d[$k] ?? null) && $d[$k] !== '' ? $d[$k] : null;

        return [
            'configured' => $configured,
            'domain' => $str('domain'),
            'wildcard' => $str('wildcard'),
            'webhooks' => $webhooks,
            'api_suggestion' => $str('api_suggestion'),
            'api_domain' => $str('api_domain'),
            'preview_pattern' => $str('preview_pattern'),
            'previews' => $previews,
        ];
    }

    protected function plain(string $output): string
    {
        return trim((string) preg_replace('/\x1b\[[0-9;]*m/', '', $output));
    }
}
