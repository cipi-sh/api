<?php

namespace CipiApi\Services;

/**
 * AWS for an app (`cipi aws`, Cipi CLI ≥ 5.30.0): its mail through Amazon SES
 * and its files on S3, on a Cipi server running on EC2.
 *
 * The server: what Cipi knows (`aws status --json`: EC2 or not, set up or not,
 * account, region, role, the metadata guard, the apps), the IAM policies
 * to create in the console (`aws policy --json`), and the set-up itself
 * (`aws install`: the role and the boundary checked, the AWS CLI installed, a
 * UFW rule letting only root reach the instance metadata).
 *
 * An app: what is attached (`aws status <app> --json`: the SES identity with
 * its DKIM records and the sandbox of the region, the bucket and its public
 * prefixes), what its code still needs (`aws doctor <app> --json`), mail and
 * storage turned on and off, existing files copied to the bucket, the access
 * key rotated. Those call AWS, so each is a job.
 *
 * With Cipi CLI ≥ 5.32.0, the app's database on RDS, its cache (and sessions)
 * on ElastiCache for Valkey, its jobs on SQS (`aws database|cache|queues`):
 * the server's shared instance or one of the app's own, created on first use
 * — so a job, given as long as a deploy (CipiJobTimeout). `aws instances
 * --json` lists the instances and the apps on each.
 *
 * Deleting stays the server's: no route builds `aws mail|storage|database|
 * cache|queues destroy`, `aws instances destroy` or `aws uninstall`, and the
 * CLI refuses them from www-data. No answer carries a secret — the CLI's JSON
 * has the access key id, never the secret, and never a database or Valkey
 * password.
 */
class CipiAwsService
{
    public const MIN_CIPI = '5.30.0';

    public const FEATURE = 'AWS (SES and S3)';

    public const DATA_MIN_CIPI = '5.32.0';

    public const DATA_FEATURE = 'RDS, ElastiCache and SQS for an app (cipi aws database|cache|queues)';

    private const DB_CLASS_RE = '/^db\.[a-z0-9]+\.[a-z0-9]+$/';

    private const CACHE_CLASS_RE = '/^cache\.[a-z0-9]+\.[a-z0-9]+$/';

    /** A queue, as `<queue>-cipi-<app>` takes it: SQS_QUEUE, onQueue('…'). */
    private const QUEUE_RE = '/^[a-z0-9][a-z0-9_-]{0,35}$/';

    private const DOMAIN_RE = '/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/';

    /** A prefix of the bucket: relative, ending with "/", no "..", no "//". */
    private const PREFIX_RE = '/^[a-z0-9][a-z0-9._\/-]{0,126}\/$/';

    /** A folder inside the app's ~/shared, as `cipi aws storage sync --from=` takes it. */
    private const FROM_RE = '/^[A-Za-z0-9._-][A-Za-z0-9._\/-]{0,254}$/';

    public const MAIL_RULES = [
        'domain' => ['required', 'string', 'max:253'],
        'force' => 'nullable|boolean',
    ];

    public const STORAGE_RULES = [
        'public' => 'nullable|array|max:10',
        'public.*' => ['required', 'string', 'max:128'],
        'force' => 'nullable|boolean',
    ];

    public const SYNC_RULES = [
        'from' => ['nullable', 'string', 'max:255'],
        'to' => ['nullable', 'string', 'max:128'],
    ];

    /** copy false: switch without copying (an empty database the first time, what RDS holds later). */
    public const DATABASE_RULES = [
        'dedicated' => 'nullable|boolean',
        'class' => ['nullable', 'string', 'max:40'],
        'storage' => 'nullable|integer|min:20|max:6000',
        'copy' => 'nullable|boolean',
        'replace' => 'nullable|boolean',
        'force' => 'nullable|boolean',
    ];

    /** Going back leaves what the app wrote on RDS since it moved there: yes says so. */
    public const DATABASE_OFF_RULES = [
        'yes' => 'accepted',
    ];

    public const CACHE_RULES = [
        'dedicated' => 'nullable|boolean',
        'class' => ['nullable', 'string', 'max:40'],
        'sessions' => 'nullable|boolean',
    ];

    public const QUEUES_RULES = [
        'names' => 'required|array|min:1|max:10',
        'names.*' => ['required', 'string', 'max:36'],
    ];

    public function __construct(
        protected CipiCliService $cli,
        protected CipiVersionService $version,
    ) {}

    /** @throws \RuntimeException on a core older than 5.30.0 */
    public function requireCore(): void
    {
        $this->version->require(self::MIN_CIPI, self::FEATURE);
    }

    /** `cipi aws status --json`: ec2, installed, account, region, role, guard, apps. */
    public function server(): array
    {
        return $this->json('aws status --json', 'cipi aws status');
    }

    /** `cipi aws policy --json`: account, region, the boundary and the role's policy. */
    public function policy(): array
    {
        return $this->json('aws policy --json', 'cipi aws policy');
    }

    /** `cipi aws status <app> --json`: target, user, key_id, mail (with DKIM records, sandbox), storage. */
    public function app(string $app): array
    {
        return $this->json('aws status ' . escapeshellarg($app) . ' --json', 'cipi aws status');
    }

    /** @throws \RuntimeException on a core older than 5.32.0 */
    public function requireData(): void
    {
        $this->version->require(self::DATA_MIN_CIPI, self::DATA_FEATURE);
    }

    /** `cipi aws instances --json`: {network, instances: [{id, kind, engine, version, class, shared, status, endpoint, apps}]}. */
    public function instances(): array
    {
        $this->requireData();

        return $this->json('aws instances --json', 'cipi aws instances');
    }

    /** Error for validated input of database, cache or queues, or null. */
    public function dataInputError(array $input): ?string
    {
        try {
            $this->requireData();
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }
        if (($input['class'] ?? null) !== null && ($input['_kind'] ?? '') === 'database' && ! preg_match(self::DB_CLASS_RE, (string) $input['class'])) {
            return "Invalid instance class '{$input['class']}': like db.t4g.micro, db.t4g.small, db.m7g.large";
        }
        if (($input['class'] ?? null) !== null && ($input['_kind'] ?? '') === 'cache' && ! preg_match(self::CACHE_CLASS_RE, (string) $input['class'])) {
            return "Invalid node type '{$input['class']}': like cache.t4g.micro, cache.t4g.small";
        }
        if (! empty($input['replace']) && array_key_exists('copy', $input) && $input['copy'] === false) {
            return 'replace copies over what RDS holds: not with copy false';
        }
        foreach ((array) ($input['names'] ?? []) as $q) {
            if (! preg_match(self::QUEUE_RE, (string) $q)) {
                return "Invalid queue '{$q}': lowercase letters, digits, - and _ (36 at most)";
            }
        }

        return null;
    }

    public function databaseOnCommand(string $app, array $input): string
    {
        $cmd = 'aws database ' . escapeshellarg($app) . ' on';
        if (! empty($input['dedicated'])) {
            $cmd .= ' --dedicated';
        }
        if (($input['class'] ?? null) !== null) {
            $cmd .= ' --class=' . escapeshellarg((string) $input['class']);
        }
        if (($input['storage'] ?? null) !== null) {
            $cmd .= ' --storage=' . (int) $input['storage'];
        }
        if (array_key_exists('copy', $input) && $input['copy'] === false) {
            $cmd .= ' --no-copy';
        } elseif (! empty($input['replace'])) {
            $cmd .= ' --replace';
        }

        return $cmd . (! empty($input['force']) ? ' --force' : '');
    }

    public function databaseOffCommand(string $app): string
    {
        return 'aws database ' . escapeshellarg($app) . ' off --yes';
    }

    /** sessions left out: as they are now (off the first time). */
    public function cacheOnCommand(string $app, array $input): string
    {
        $cmd = 'aws cache ' . escapeshellarg($app) . ' on';
        if (! empty($input['dedicated'])) {
            $cmd .= ' --dedicated';
        }
        if (($input['class'] ?? null) !== null) {
            $cmd .= ' --class=' . escapeshellarg((string) $input['class']);
        }
        if (array_key_exists('sessions', $input) && $input['sessions'] !== null) {
            $cmd .= $input['sessions'] ? ' --sessions' : ' --no-sessions';
        }

        return $cmd;
    }

    public function cacheOffCommand(string $app): string
    {
        return 'aws cache ' . escapeshellarg($app) . ' off';
    }

    /** The names given replace the app's list, once each, in their order (the first is SQS_QUEUE). */
    public function queuesOnCommand(string $app, array $input): string
    {
        $names = array_values(array_unique(array_map('strval', (array) ($input['names'] ?? []))));

        return 'aws queues ' . escapeshellarg($app) . ' on --names=' . escapeshellarg(implode(',', $names));
    }

    public function queuesOffCommand(string $app): string
    {
        return 'aws queues ' . escapeshellarg($app) . ' off';
    }

    /** `cipi aws doctor <app> --json`: {app, target, ok, checks: [{status, item, hint}]}. */
    public function doctor(string $app): array
    {
        return $this->json('aws doctor ' . escapeshellarg($app) . ' --json', 'cipi aws doctor');
    }

    /** Error for validated input, or null: the domain, the prefixes, the folder. */
    public function inputError(array $input): ?string
    {
        try {
            $this->requireCore();
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }
        if (array_key_exists('domain', $input) && ! preg_match(self::DOMAIN_RE, strtolower((string) $input['domain']))) {
            return 'Invalid domain';
        }
        foreach ((array) ($input['public'] ?? []) as $p) {
            if (! self::prefixOk((string) $p)) {
                return "Invalid public prefix '{$p}': relative, ending with / (avatars/, media/public/)";
            }
        }
        if (($input['from'] ?? null) !== null && (! preg_match(self::FROM_RE, (string) $input['from']) || str_contains((string) $input['from'], '..'))) {
            return "Invalid from: a folder inside the app's ~/shared, without ..";
        }
        if (($input['to'] ?? null) !== null && ! self::prefixOk((string) $input['to'])) {
            return 'Invalid to: a prefix of the bucket, relative, ending with /';
        }

        return null;
    }

    public static function prefixOk(string $p): bool
    {
        return preg_match(self::PREFIX_RE, $p) === 1 && ! str_contains($p, '..') && ! str_contains($p, '//');
    }

    public function installCommand(): string
    {
        return 'aws install';
    }

    public function mailOnCommand(string $app, array $input): string
    {
        return 'aws mail ' . escapeshellarg($app) . ' on --domain=' . escapeshellarg(strtolower((string) $input['domain']))
            . (! empty($input['force']) ? ' --force' : '');
    }

    public function mailOffCommand(string $app): string
    {
        return 'aws mail ' . escapeshellarg($app) . ' off';
    }

    /** The public prefixes given replace the bucket's; none given: none public. */
    public function storageOnCommand(string $app, array $input): string
    {
        $public = array_values(array_unique(array_map('strval', (array) ($input['public'] ?? []))));

        return 'aws storage ' . escapeshellarg($app) . ' on --public=' . escapeshellarg($public === [] ? 'none' : implode(',', $public))
            . (! empty($input['force']) ? ' --force' : '');
    }

    public function storageOffCommand(string $app): string
    {
        return 'aws storage ' . escapeshellarg($app) . ' off';
    }

    public function syncCommand(string $app, array $input): string
    {
        $cmd = 'aws storage ' . escapeshellarg($app) . ' sync';
        if (($input['from'] ?? null) !== null) {
            $cmd .= ' --from=' . escapeshellarg((string) $input['from']);
        }
        if (($input['to'] ?? null) !== null) {
            $cmd .= ' --to=' . escapeshellarg((string) $input['to']);
        }

        return $cmd;
    }

    public function rotateCommand(string $app): string
    {
        return 'aws keys ' . escapeshellarg($app) . ' rotate';
    }

    /** True for what the CLI says when AWS is not set up, or the server is not on EC2. */
    public static function isNotSetUp(string $message): bool
    {
        return str_contains($message, 'not set up') || str_contains($message, 'not an EC2 instance');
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
