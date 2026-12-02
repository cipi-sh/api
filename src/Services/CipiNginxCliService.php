<?php

namespace CipiApi\Services;

/**
 * An app's own nginx directives (`cipi nginx show|set|reset`, Cipi CLI ≥ 5.14.0).
 *
 * The vhost of an app is Cipi's and is written again at every change; what an
 * app adds — headers, caching, limits, rewrites, locations — is kept apart and
 * included in its server block. The CLI tests every change with `nginx -t` and
 * puts everything back when nginx refuses it.
 *
 * Through the API the CLI takes a subset of nginx's language (it knows the
 * caller from sudo): no access_log or error_log path, no include, listen,
 * server_name, *_pass or certificate — with those a token would be root, or
 * reach another app. The whole language is `cipi nginx edit <app>` at the server.
 */
class CipiNginxCliService
{
    /** The CLI's own limit (lib/nginx.sh). */
    public const MAX_BYTES = 32768;

    public function __construct(
        protected CipiCliService $cli,
        protected CipiOutputParser $parser,
    ) {}

    /**
     * @return array{app: string, config: string, bytes: int, max_bytes: int, active: bool, suspended: bool}
     */
    public function show(string $app): array
    {
        $result = $this->cli->run('nginx show ' . escapeshellarg($app) . ' --json');
        if ($result['exit_code'] !== 0) {
            throw new \RuntimeException($this->unsupported($this->plain($result)) ?? ($this->plain($result) ?: 'cipi nginx show failed'));
        }

        $decoded = json_decode(trim((string) ($result['output'] ?? '')), true);
        if (! is_array($decoded) || ! array_key_exists('config', $decoded)) {
            throw new \RuntimeException('Cipi CLI returned invalid JSON (Cipi CLI ≥ 5.14.0 required)');
        }

        return [
            'app' => $app,
            'config' => is_string($decoded['config']) ? $decoded['config'] : '',
            'bytes' => (int) ($decoded['bytes'] ?? 0),
            'max_bytes' => (int) ($decoded['max_bytes'] ?? self::MAX_BYTES),
            'active' => (bool) ($decoded['active'] ?? false),
            'suspended' => (bool) ($decoded['suspended'] ?? false),
        ];
    }

    /**
     * Replace the app's directives. An empty text removes them.
     *
     * @throws NginxConfigRefusedException the CLI or nginx refused the text: nothing changed
     */
    public function update(string $app, string $config): array
    {
        $config = str_replace(["\r\n", "\r"], "\n", $config);
        if (trim($config) === '') {
            return $this->reset($app);
        }

        $result = $this->cli->run('nginx set ' . escapeshellarg($app) . ' --content-b64=' . escapeshellarg(base64_encode($config)));
        $this->assertApplied($result, 'cipi nginx set failed');

        return $this->show($app);
    }

    public function reset(string $app): array
    {
        $result = $this->cli->run('nginx reset ' . escapeshellarg($app));
        $this->assertApplied($result, 'cipi nginx reset failed');

        return $this->show($app);
    }

    /**
     * The names nginx would have sent to another app (`cipi nginx wildcards
     * --json`, Cipi CLI ≥ 5.23.0): each is under another app's wildcard and
     * its own vhost is missing from a socket the wildcard's is on — no
     * certificate yet, or no HTTP/3. Cipi refuses them there until they are.
     *
     * @return array{active: bool, file: ?string, names: list<array{name: string, wildcard: string, app: ?string, wildcard_app: ?string, https: bool, http3: bool, sockets: list<string>}>}
     */
    public function wildcards(): array
    {
        return $this->wildcardReport($this->cli->run('nginx wildcards --json'));
    }

    /**
     * The guard written again from what nginx loads, and nginx reloaded
     * (`cipi nginx wildcards sync`) — for a vhost changed by hand. Then the report.
     */
    public function wildcardsSync(): array
    {
        $result = $this->cli->run('nginx wildcards sync');
        if (($result['exit_code'] ?? 1) !== 0) {
            $detail = $this->plain($result);
            throw new \RuntimeException($this->wildcardsUnsupported($detail) ?? ($detail !== '' ? $detail : 'cipi nginx wildcards sync failed'));
        }

        return $this->wildcards();
    }

    /** @param  array{output?: string, exit_code: int}  $result */
    protected function wildcardReport(array $result): array
    {
        $plain = $this->plain($result);
        if (($result['exit_code'] ?? 1) !== 0) {
            throw new \RuntimeException($this->wildcardsUnsupported($plain) ?? ($plain !== '' ? $plain : 'cipi nginx wildcards failed'));
        }
        $decoded = json_decode($plain, true);
        if (! is_array($decoded) || ! is_array($decoded['names'] ?? null)) {
            throw new \RuntimeException(self::WILDCARDS_UNSUPPORTED);
        }
        $names = [];
        foreach ($decoded['names'] as $row) {
            if (! is_array($row) || ! is_string($row['name'] ?? null) || ! is_string($row['wildcard'] ?? null)) {
                continue;
            }
            $names[] = [
                'name' => $row['name'],
                'wildcard' => $row['wildcard'],
                // The vhost file is the app's name for an app of Cipi's.
                'app' => is_string($row['vhost'] ?? null) && $row['vhost'] !== '' ? $row['vhost'] : null,
                'wildcard_app' => is_string($row['wildcard_vhost'] ?? null) && $row['wildcard_vhost'] !== '' ? $row['wildcard_vhost'] : null,
                'https' => (bool) ($row['https'] ?? false),
                'http3' => (bool) ($row['http3'] ?? false),
                'sockets' => array_values(array_filter((array) ($row['sockets'] ?? []), 'is_string')),
            ];
        }

        return [
            'active' => (bool) ($decoded['active'] ?? false),
            'file' => is_string($decoded['file'] ?? null) ? $decoded['file'] : null,
            'names' => $names,
        ];
    }

    public const WILDCARDS_UNSUPPORTED = 'This server cannot report names under a wildcard yet: Cipi 5.23.0+ is required (cipi self-update, then cipi api update).';

    /** A CLI before 5.23.0 does not know the command, and its sudoers refuse it. */
    protected function wildcardsUnsupported(string $detail): ?string
    {
        return preg_match('/Use: cipi nginx |sudo: .*(not allowed|a password is required|a terminal is required)/i', $detail)
            ? self::WILDCARDS_UNSUPPORTED
            : null;
    }

    /** @param  array{output?: string, exit_code: int}  $result */
    protected function assertApplied(array $result, string $fallback): void
    {
        if ($result['exit_code'] === 0) {
            return;
        }

        $detail = $this->plain($result);
        if ($unsupported = $this->unsupported($detail)) {
            throw new \RuntimeException($unsupported);
        }
        // What the user can fix: the API's subset, or nginx's own verdict.
        if (preg_match('/Not accepted from the API|nginx refused the directives|too long|control character|not base64/i', $detail)) {
            throw new NginxConfigRefusedException(self::reasons($detail));
        }

        throw new \RuntimeException($detail !== '' ? $detail : $fallback);
    }

    /** A CLI before 5.14.0 does not know the command. */
    protected function unsupported(string $detail): ?string
    {
        return preg_match('/Use: cipi nginx default-server|sudo: .*(not allowed|a password is required|a terminal is required)/i', $detail)
            ? 'This server cannot edit nginx directives yet: Cipi 5.14.0+ is required (cipi self-update, then cipi api update).'
            : null;
    }

    /** @param  array{output?: string}  $result */
    protected function plain(array $result): string
    {
        return trim($this->parser->stripAnsi((string) ($result['output'] ?? '')));
    }

    /**
     * The CLI's message as lines: what was refused first, then one reason per
     * line ("line 3: unknown directive "foo"").
     *
     * @return list<string>
     */
    public static function reasons(string $detail): array
    {
        $lines = [];
        foreach (preg_split('/\R/', $detail) ?: [] as $line) {
            $line = trim((string) preg_replace('/^\s*(?:\[?ERROR\]?:?|✗|✖|Error:)\s*/iu', '', trim($line)));
            if ($line !== '') {
                $lines[] = mb_substr($line, 0, 300);
            }
        }

        return array_slice($lines, 0, 25);
    }
}
