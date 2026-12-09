<?php

namespace CipiApi\Services;

/**
 * PHP functions disabled for one app (`cipi ini disable`, Cipi CLI ≥ 5.28.1).
 *
 * The list lives in the app's PHP-FPM pool (php_admin_value[disable_functions]):
 * PHP-FPM adds those functions to what php.ini disables, for that pool only.
 * The panel can read the list and add to it — never take a function off it:
 * `cipi ini disable remove` is the server's shell only (the API sudoers do not
 * have it, and the CLI refuses www-data). Adding restarts the PHP-FPM of the
 * app's PHP version, so it is a job.
 */
class CipiAppDisableFunctionsService
{
    public const MIN_CIPI = '5.28.1';

    public const MAX = 100;

    /** Validation rules shared by every caller of the route. */
    public const RULES = [
        'functions' => 'required|array|min:1|max:100',
        'functions.*' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z_][A-Za-z0-9_]*$/'],
    ];

    public function __construct(
        protected CipiCliService $cli,
        protected CipiValidationService $validator,
        protected CipiVersionService $version,
    ) {}

    /**
     * `cipi ini disable list --app=<app> --json`: app, php, functions, suggested.
     *
     * @return array<string, mixed>
     *
     * @throws \RuntimeException on an older core or a CLI failure
     */
    public function show(string $app): array
    {
        $this->version->require(self::MIN_CIPI, 'Functions disabled per app');

        $result = $this->cli->run('ini disable list --app=' . escapeshellarg($app) . ' --json');
        $output = (string) ($result['output'] ?? '');
        if ($result['exit_code'] !== 0) {
            throw new \RuntimeException($this->firstLine($output, 'cipi ini disable list failed'));
        }
        $decoded = CipiAppJitService::decode($output);
        if ($decoded === null || ! isset($decoded['functions']) || ! is_array($decoded['functions'])) {
            throw new \RuntimeException('cipi ini disable list returned no list (Cipi CLI ≥ ' . self::MIN_CIPI . ' required)');
        }

        return $decoded;
    }

    /** Error for validated input that cannot be applied to this app, or null. */
    public function inputError(string $app, array $input): ?string
    {
        if ($this->validator->isNodeApp($app)) {
            return 'A Node app is not served by PHP-FPM: there is no pool to disable functions in';
        }
        try {
            $this->version->require(self::MIN_CIPI, 'Functions disabled per app');
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }

        return null;
    }

    /** @return list<string> lower-case, unique, in the order given */
    public static function names(array $input): array
    {
        return array_values(array_unique(array_map(fn ($f) => strtolower((string) $f), $input['functions'] ?? [])));
    }

    /** The `cipi ini disable add` command for validated input. */
    public function command(string $app, array $input): string
    {
        return 'ini disable add ' . escapeshellarg(implode(',', self::names($input))) . ' --app=' . escapeshellarg($app);
    }

    /** The CLI's `[ERROR]` line, else its first line (as for `cipi app jit`). */
    private function firstLine(string $output, string $fallback): string
    {
        $plain = trim((string) preg_replace('/\x1b\[[0-9;]*m/', '', $output));
        if (preg_match('/^\[ERROR\]\s*(.+)$/m', $plain, $m)) {
            return trim($m[1]);
        }

        return $plain !== '' ? mb_substr(strtok($plain, "\n"), 0, 300) : $fallback;
    }
}
