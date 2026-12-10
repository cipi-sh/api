<?php

namespace CipiApi\Services;

/**
 * Lambda for a Laravel app (`cipi serverless`, Cipi CLI ≥ 5.31.0), on a Cipi
 * server set up for AWS (`cipi aws`).
 *
 * The server: what Cipi set up for the functions (`serverless status
 * --json`: the private subnet, the NAT mode, the proxy, the ports open to
 * the functions, the apps on Lambda) and the set-up itself (`serverless
 * setup [--nat=instance|gateway]`).
 *
 * An app: its settings and what is live (`serverless status <app> --json`:
 * mode, version on the alias, the release it came from, the routes, in
 * primary mode the certificate with its DNS records and CloudFront), what
 * the app still needs (`serverless doctor <app> --json`), the logs of its
 * function, a serverless.yml for plain Bref (`eject`); and, as jobs, enable
 * (offload or primary, the settings), disable, deploy, env sync, cutover and
 * failback.
 *
 * Never from the API: `serverless run` (artisan on Lambda) and `serverless
 * uninstall` — not in the allow-list, refused by DENIED_PATTERNS, and the
 * second refused by the CLI for www-data. No answer carries a secret: the
 * function's environment holds references to SSM, and status leaves even
 * those out.
 */
class CipiServerlessService
{
    public const MIN_CIPI = '5.31.0';

    public const FEATURE = 'Lambda (cipi serverless)';

    /** A prefix of the app's URLs: /pdf/, with both slashes, never / alone — what the CLI accepts. */
    private const ROUTE_RE = '/^\/[A-Za-z0-9._~+@:,=\/-]*\/$/';

    /** A file or folder at the top of public/, or inside one: build, favicon.ico, css/filament. */
    private const ASSET_RE = '/^[A-Za-z0-9][A-Za-z0-9._-]*(\/[A-Za-z0-9][A-Za-z0-9._-]*)*$/';

    private const HOST_RE = '/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/';

    public const ENABLE_RULES = [
        'mode' => ['required', 'string', 'in:offload,primary'],
        'routes' => 'nullable|array|max:10',
        'routes.*' => ['required', 'string', 'max:200'],
        'memory' => 'nullable|integer|min:128|max:10240',
        'timeout' => 'nullable|integer|min:1|max:900',
        'concurrency' => 'nullable|integer|min:1|max:1000',
        'assets' => 'nullable|array|max:20',
        'assets.*' => ['required', 'string', 'max:200'],
        'routes_vps' => 'nullable|array|max:4',
        'routes_vps.*' => ['required', 'string', 'max:200'],
        'origin' => ['nullable', 'string', 'max:253'],
        'nat' => ['nullable', 'string', 'in:instance,gateway'],
    ];

    public const SETUP_RULES = [
        'nat' => ['nullable', 'string', 'in:instance,gateway'],
    ];

    public const DEPLOY_RULES = [
        'force' => 'nullable|boolean',
    ];

    public const LOGS_RULES = [
        'since' => ['nullable', 'string', 'regex:/^[0-9]{1,4}[smhdw]$/'],
        'function' => ['nullable', 'string', 'in:web,artisan'],
    ];

    public function __construct(
        protected CipiCliService $cli,
        protected CipiVersionService $version,
    ) {}

    /** @throws \RuntimeException on a core older than 5.31.0 */
    public function requireCore(): void
    {
        $this->version->require(self::MIN_CIPI, self::FEATURE);
    }

    /** `cipi serverless status --json`: setup, nat, vpc, subnet, cidr, private_ip, bucket, proxy, ports, apps. */
    public function server(): array
    {
        return $this->json('serverless status --json', 'cipi serverless status');
    }

    /** `cipi serverless status <app> --json`: mode, version, release, routes, env counts, primary. */
    public function app(string $app): array
    {
        return $this->json('serverless status ' . escapeshellarg($app) . ' --json', 'cipi serverless status');
    }

    /** `cipi serverless doctor <app> --json [--mode=primary]`: {app, mode, ok, checks: [{status, item, hint}]}. */
    public function doctor(string $app, ?string $mode = null): array
    {
        $cmd = 'serverless doctor ' . escapeshellarg($app) . ' --json';
        if ($mode === 'primary') {
            $cmd .= ' --mode=primary';
        }

        return $this->json($cmd, 'cipi serverless doctor');
    }

    /** `cipi serverless logs <app> --since=1h --function=web`: the lines CloudWatch has. */
    public function logs(string $app, array $input): array
    {
        $this->requireCore();
        $since = (string) ($input['since'] ?? '1h');
        $fn = (string) ($input['function'] ?? 'web');
        $result = $this->cli->run('serverless logs ' . escapeshellarg($app) . ' --since=' . escapeshellarg($since) . ' --function=' . escapeshellarg($fn));
        $output = (string) ($result['output'] ?? '');
        if ($result['exit_code'] !== 0) {
            throw new \RuntimeException($this->firstLine($output, 'cipi serverless logs failed'));
        }
        $lines = $output === '' ? [] : explode("\n", rtrim($output, "\n"));

        return ['app' => $app, 'function' => $fn, 'since' => $since, 'lines' => array_slice($lines, -2000)];
    }

    /** `cipi serverless eject <app>`: the serverless.yml, as text. */
    public function eject(string $app): array
    {
        $this->requireCore();
        $result = $this->cli->run('serverless eject ' . escapeshellarg($app));
        $output = (string) ($result['output'] ?? '');
        if ($result['exit_code'] !== 0) {
            throw new \RuntimeException($this->firstLine($output, 'cipi serverless eject failed'));
        }

        return ['app' => $app, 'filename' => 'serverless.yml', 'yaml' => $output];
    }

    /** Error for validated input, or null: what the CLI would refuse, refused before a job. */
    public function inputError(array $input): ?string
    {
        try {
            $this->requireCore();
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }
        $mode = $input['mode'] ?? null;
        foreach ((array) ($input['routes'] ?? []) as $r) {
            if (! self::prefixOk((string) $r)) {
                return "Invalid route '{$r}': a prefix such as /pdf/, with both slashes";
            }
        }
        if ($mode === 'offload' && ($input['routes'] ?? []) === [] && array_key_exists('routes', $input)) {
            return 'offload needs the routes to move to Lambda: /pdf/, /exports/';
        }
        if ($mode === 'primary' && isset($input['timeout']) && (int) $input['timeout'] > 28) {
            return 'timeout is at most 28 seconds in primary mode (API Gateway answers within 30)';
        }
        if ($mode === 'offload' && (($input['assets'] ?? []) !== [] || ($input['routes_vps'] ?? []) !== [] || ($input['origin'] ?? null) !== null)) {
            return 'assets, routes_vps and origin are for primary mode';
        }
        if ($mode === 'primary' && ($input['routes'] ?? []) !== []) {
            return 'routes are for offload mode: in primary mode the whole app is on Lambda (routes_vps sends prefixes back to the server)';
        }
        foreach ((array) ($input['assets'] ?? []) as $a) {
            if (preg_match(self::ASSET_RE, (string) $a) !== 1 || str_contains((string) $a, '..')) {
                return "Invalid asset '{$a}': a file or folder of public/ (build, favicon.ico)";
            }
        }
        foreach ((array) ($input['routes_vps'] ?? []) as $r) {
            if (! self::prefixOk((string) $r) || str_starts_with((string) $r, '/.well-known/')) {
                return "Invalid routes_vps '{$r}': a prefix such as /exports/";
            }
        }
        if (($input['origin'] ?? null) !== null && preg_match(self::HOST_RE, strtolower((string) $input['origin'])) !== 1) {
            return 'Invalid origin: a hostname of this server';
        }

        return null;
    }

    public static function prefixOk(string $p): bool
    {
        return $p !== '/' && preg_match(self::ROUTE_RE, $p) === 1 && ! str_contains($p, '..') && ! str_contains($p, '//') && ! str_contains($p, '%');
    }

    public function setupCommand(array $input): string
    {
        return 'serverless setup' . (($input['nat'] ?? null) !== null ? ' --nat=' . escapeshellarg((string) $input['nat']) : '');
    }

    /** What is given replaces the current setting; what is left out keeps it. */
    public function enableCommand(string $app, array $input): string
    {
        $cmd = 'serverless enable ' . escapeshellarg($app) . ' --mode=' . escapeshellarg((string) $input['mode']);
        $list = fn (array $v) => implode(',', array_values(array_unique(array_map('strval', $v))));
        if (($input['routes'] ?? []) !== []) {
            $cmd .= ' --routes=' . escapeshellarg($list((array) $input['routes']));
        }
        foreach (['memory', 'timeout', 'concurrency'] as $k) {
            if (isset($input[$k])) {
                $cmd .= " --{$k}=" . (int) $input[$k];
            }
        }
        if (($input['assets'] ?? []) !== []) {
            $cmd .= ' --assets=' . escapeshellarg($list((array) $input['assets']));
        }
        // routes_vps: [] means none, left out (or null) means unchanged.
        if (is_array($input['routes_vps'] ?? null) && $input['mode'] === 'primary') {
            $cmd .= ' --routes-vps=' . escapeshellarg(($input['routes_vps'] ?? []) === [] ? 'none' : $list((array) $input['routes_vps']));
        }
        if (($input['origin'] ?? null) !== null) {
            $cmd .= ' --origin=' . escapeshellarg(strtolower((string) $input['origin']));
        }
        if (($input['nat'] ?? null) !== null) {
            $cmd .= ' --nat=' . escapeshellarg((string) $input['nat']);
        }

        return $cmd;
    }

    public function disableCommand(string $app): string
    {
        return 'serverless disable ' . escapeshellarg($app);
    }

    public function deployCommand(string $app, array $input = []): string
    {
        return 'serverless deploy ' . escapeshellarg($app) . (! empty($input['force']) ? ' --force' : '');
    }

    public function envSyncCommand(string $app): string
    {
        return 'serverless env sync ' . escapeshellarg($app);
    }

    public function cutoverCommand(string $app): string
    {
        return 'serverless cutover ' . escapeshellarg($app);
    }

    public function failbackCommand(string $app): string
    {
        return 'serverless failback ' . escapeshellarg($app);
    }

    /** True for what the CLI says when AWS or Lambda is not set up, or Lambda is off for the app. */
    public static function isNotSetUp(string $message): bool
    {
        return str_contains($message, 'not set up') || str_contains($message, 'not an EC2 instance') || str_contains($message, 'Lambda is not on for');
    }

    private function json(string $command, string $label): array
    {
        $this->requireCore();
        $result = $this->cli->run($command);
        $output = (string) ($result['output'] ?? '');
        if ($result['exit_code'] !== 0) {
            throw new \RuntimeException($this->firstLine($output, "{$label} failed"));
        }
        $decoded = CipiAppJitService::decode($output);
        if ($decoded === null) {
            throw new \RuntimeException("{$label} returned no JSON (Cipi CLI ≥ " . self::MIN_CIPI . ' required)');
        }

        return $decoded;
    }

    /** The CLI's `[ERROR]` line, else its first line. */
    private function firstLine(string $output, string $fallback): string
    {
        $plain = trim((string) preg_replace('/\x1b\[[0-9;]*m/', '', $output));
        if (preg_match('/^\[ERROR\]\s*(.+)$/m', $plain, $m)) {
            return trim($m[1]);
        }

        return $plain !== '' ? mb_substr(strtok($plain, "\n"), 0, 300) : $fallback;
    }
}
