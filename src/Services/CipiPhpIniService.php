<?php

namespace CipiApi\Services;

/**
 * The PHP settings (php.ini) of the server and of each app (`cipi ini`,
 * Cipi CLI ≥ 5.35.0).
 *
 * PHP reads its settings from several places; Cipi writes two of them: a file
 * of its own for every PHP of the server (FPM and CLI), and each app's
 * PHP-FPM pool. The panel reads what applies and where it comes from, and
 * writes or takes back a value at either scope.
 *
 * What can be written is the catalog of the CLI (`cipi ini keys`) and nothing
 * else: memory and upload limits, timeouts, error display, sessions, OPcache.
 * `open_basedir`, `disable_functions`, `auto_prepend_file`, `extension` and the
 * like are refused by the CLI itself, for root too — the rules here only keep
 * what reaches the command line to names and values that are words.
 * `cipi ini reset` stays the server's shell: the API sudoers do not have it.
 *
 * Reading is synchronous. Writing restarts PHP-FPM — of every PHP version for
 * the server, of the app's for an app — so it is a job.
 */
class CipiPhpIniService
{
    public const MIN_CIPI = '5.35.0';

    /** A setting's name, as php.ini writes it: `memory_limit`, `opcache.enable`. */
    public const KEY_PATTERN = '/^[a-z][a-z0-9_]*(\.[a-z0-9_]+)*$/';

    /**
     * A value: a size (`512M`), a number (`-1`, `300`), a flag (`On`), a
     * timezone (`Europe/Rome`), a JIT mode. Words only — no space, no quote,
     * nothing a shell or an ini file reads as its own.
     */
    public const VALUE_PATTERN = '/^[A-Za-z0-9_+.\/:-]{1,64}$/';

    /** As many as the catalog has, with room to grow. */
    public const MAX = 40;

    /** `settings`: a map of name → value. */
    public const SET_RULES = [
        'settings' => 'required|array|min:1|max:40',
        'settings.*' => ['required', 'max:64'],
    ];

    /** `keys`: the names to take back. */
    public const UNSET_RULES = [
        'keys' => 'required|array|min:1|max:40',
        'keys.*' => ['required', 'string', 'max:64'],
    ];

    public function __construct(
        protected CipiCliService $cli,
        protected CipiValidationService $validator,
        protected CipiVersionService $version,
    ) {}

    /**
     * `cipi ini list [--app=<app>] --json`: scope, app, php, versions, fpm and
     * the settings — each with key, type, description, value, source, set and,
     * for an app, server_value.
     *
     * @return array<string, mixed>
     *
     * @throws \RuntimeException on an older core or a CLI failure
     */
    public function show(?string $app = null): array
    {
        $this->version->require(self::MIN_CIPI, 'The PHP settings');

        $command = 'ini list' . ($app !== null ? ' --app=' . escapeshellarg($app) : '') . ' --json';
        $decoded = $this->json($command, 'cipi ini list failed');
        if (! isset($decoded['settings']) || ! is_array($decoded['settings'])) {
            throw new \RuntimeException('cipi ini list returned no settings (Cipi CLI ≥ ' . self::MIN_CIPI . ' required)');
        }

        return $decoded;
    }

    /**
     * `cipi ini keys --json`: what can be set (key, type, description) and
     * what cannot (key, reason).
     *
     * @return array{settable: list<array<string, string>>, denied: list<array<string, string>>}
     *
     * @throws \RuntimeException on an older core or a CLI failure
     */
    public function keys(): array
    {
        $this->version->require(self::MIN_CIPI, 'The PHP settings');

        $decoded = $this->json('ini keys --json', 'cipi ini keys failed');
        if (! isset($decoded['settable']) || ! is_array($decoded['settable'])) {
            throw new \RuntimeException('cipi ini keys returned no list (Cipi CLI ≥ ' . self::MIN_CIPI . ' required)');
        }

        return ['settable' => array_values($decoded['settable']), 'denied' => array_values((array) ($decoded['denied'] ?? []))];
    }

    /**
     * The settings of a request as the CLI takes them: name → value, each a
     * word. A boolean is On or Off, a number its digits.
     *
     * @param  array<mixed>  $input  validated with SET_RULES
     * @return array<string, string>
     */
    public static function settings(array $input): array
    {
        $out = [];
        foreach ((array) ($input['settings'] ?? []) as $key => $value) {
            if (is_bool($value)) {
                $value = $value ? 'On' : 'Off';
            }
            $out[(string) $key] = is_scalar($value) ? trim((string) $value) : '';
        }

        return $out;
    }

    /**
     * The names of a request, once each, in the order given.
     *
     * @param  array<mixed>  $input  validated with UNSET_RULES
     * @return list<string>
     */
    public static function names(array $input): array
    {
        return array_values(array_unique(array_map(fn ($k) => trim((string) $k), (array) ($input['keys'] ?? []))));
    }

    /**
     * What is wrong with the settings of a request, or null. The CLI checks
     * each against its catalog and its type; this keeps names and values to
     * words before they are on a command line.
     *
     * @param  array<string, string>  $settings
     */
    public static function settingsError(array $settings): ?string
    {
        if ($settings === [] || count($settings) > self::MAX) {
            return 'settings: one to ' . self::MAX . ' of them, as name → value';
        }
        foreach ($settings as $key => $value) {
            if (! preg_match(self::KEY_PATTERN, (string) $key) || strlen((string) $key) > 64) {
                return "settings: '{$key}' is not the name of a PHP setting (memory_limit, upload_max_filesize, opcache.enable…)";
            }
            if (! preg_match(self::VALUE_PATTERN, $value)) {
                return "settings: the value of {$key} is a size (512M), a number, On or Off, a timezone (Europe/Rome) — one word, 64 characters at most";
            }
        }

        return null;
    }

    /** @param  list<string>  $keys */
    public static function namesError(array $keys): ?string
    {
        if ($keys === [] || count($keys) > self::MAX) {
            return 'keys: one to ' . self::MAX . ' names';
        }
        foreach ($keys as $key) {
            if (! preg_match(self::KEY_PATTERN, $key) || strlen($key) > 64) {
                return "keys: '{$key}' is not the name of a PHP setting";
            }
        }

        return null;
    }

    /** Why this server or this app cannot take the change, or null. */
    public function scopeError(?string $app): ?string
    {
        try {
            $this->version->require(self::MIN_CIPI, 'The PHP settings');
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }
        if ($app !== null && $this->validator->isNodeApp($app)) {
            return 'A Node app is not served by PHP-FPM: there is no pool to write PHP settings in';
        }

        return null;
    }

    /**
     * `cipi ini set <key>=<value>… [--app=<app>]`: every pair is checked by the
     * CLI before any is written, and PHP-FPM restarts once.
     *
     * @param  array<string, string>  $settings
     */
    public function setCommand(?string $app, array $settings): string
    {
        $pairs = [];
        foreach ($settings as $key => $value) {
            $pairs[] = escapeshellarg($key . '=' . $value);
        }

        return 'ini set ' . implode(' ', $pairs) . ($app !== null ? ' --app=' . escapeshellarg($app) : '');
    }

    /**
     * `cipi ini unset <key>… [--app=<app>]`.
     *
     * @param  list<string>  $keys
     */
    public function unsetCommand(?string $app, array $keys): string
    {
        return 'ini unset ' . implode(' ', array_map('escapeshellarg', $keys)) . ($app !== null ? ' --app=' . escapeshellarg($app) : '');
    }

    /** @return array<string, mixed> */
    private function json(string $command, string $fallback): array
    {
        $result = $this->cli->run($command);
        $output = (string) ($result['output'] ?? '');
        if ($result['exit_code'] !== 0) {
            throw new \RuntimeException($this->firstLine($output, $fallback));
        }
        $decoded = CipiAppJitService::decode($output);
        if ($decoded === null) {
            throw new \RuntimeException($fallback . ' (Cipi CLI ≥ ' . self::MIN_CIPI . ' required)');
        }

        return $decoded;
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
