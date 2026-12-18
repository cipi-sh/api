<?php

namespace CipiApi\Services;

/**
 * The nginx page cache of an app (`cipi cache`, Cipi CLI ≥ 5.17.0).
 *
 * nginx keeps the page PHP made and answers the next visitors with it,
 * without running PHP: `fastcgi_cache` for an app on PHP-FPM (Laravel,
 * WordPress, any PHP app), `proxy_cache` for one on Octane. It is not OPcache,
 * which is always on and keeps the compiled PHP files in memory — with OPcache
 * PHP still runs for every request; with the page cache it does not run at all
 * for a page that is kept.
 *
 * The cache respects what the app says (Cache-Control, Expires, Set-Cookie:
 * a response that sets a cookie or says private/no-store is never kept) and
 * skips signed-in visitors, carts, admin and API paths, POSTs. An app adds the
 * paths of its own that must never be kept (`exclude`: `/cart*`, `/feed`).
 * Cipi empties the cache after every deploy and rollback; from a script or a
 * custom deploy recipe: `sudo /usr/local/bin/cipi-cache-clear <app>`
 * (`clear_command` in the status).
 *
 * Cipi 5.20.0: `storage` — `disk` (the default) or `memory`, a tmpfs of the
 * app's own on the same folder, for a slow or shared disk. Every cache the
 * server keeps in memory (page caches and WordPress object caches together)
 * may take at most a quarter of its RAM: `memory` in the status says how much
 * is taken and how much is left, and a request over it is a 422.
 */
class CipiPageCacheService
{
    public const MIN_CIPI = '5.17.0';

    /** What `cipi cache` takes: a number and s, m, h or d — one second to thirty days. */
    public const TTL_PATTERN = '/^[1-9][0-9]{0,6}(s|m|h|d)$/';

    /** Megabytes or gigabytes, 16m to 100g. */
    public const SIZE_PATTERN = '/^[1-9][0-9]{0,5}(m|g)$/';

    /**
     * A path an app keeps out of its cache, as `cipi cache <app> exclude` takes
     * it: letters, digits, `. _ ~ % - /` and `*` for anything — nothing a shell,
     * nginx or a regular expression reads as its own. The leading / is optional.
     */
    public const EXCLUDE_PATTERN = '#^/?[A-Za-z0-9._~%/*-]{1,127}$#';

    public const EXCLUDE_MAX = 50;

    /** An app's own cookies that keep a request out of its cache (Cipi 5.35.0+). */
    public const MIN_CIPI_COOKIES = '5.35.0';

    /**
     * A cookie's name, as `cipi cache <app> cookies` takes it: letters, digits,
     * `_` and `-`, with a `*` at its end for every name that starts so (`pll_*`).
     */
    public const COOKIE_PATTERN = '/^[A-Za-z0-9_-]{1,64}\*?$/';

    public const COOKIES_MAX = 20;

    /** Where the pages are kept (Cipi 5.20.0+). */
    public const MIN_CIPI_STORAGE = '5.20.0';

    public const STORAGES = ['disk', 'memory'];

    public const RULES = [
        'enabled' => 'required|boolean',
        'ttl' => ['sometimes', 'nullable', 'string', 'max:8'],
        'size' => ['sometimes', 'nullable', 'string', 'max:7'],
        'storage' => ['sometimes', 'nullable', 'string', 'in:disk,memory'],
        'clear_on_deploy' => 'sometimes|nullable|boolean',
        'exclude' => ['sometimes', 'nullable', 'array', 'max:' . self::EXCLUDE_MAX],
        'exclude.*' => ['string', 'max:128'],
    ];

    /** For the list alone: an empty one keeps none of the app's own. */
    public const EXCLUDE_RULES = [
        'exclude' => ['present', 'array', 'max:' . self::EXCLUDE_MAX],
        'exclude.*' => ['string', 'max:128'],
    ];

    /** The whole list of the app's own cookies: an empty one names none. */
    public const COOKIES_RULES = [
        'cookies' => ['present', 'array', 'max:' . self::COOKIES_MAX],
        'cookies.*' => ['string', 'max:65'],
    ];

    public function __construct(
        protected CipiCliService $cli,
        protected CipiVersionService $version,
        protected CipiOutputParser $parser,
    ) {}

    /**
     * Every app with its page cache.
     *
     * @return array{apps: list<array<string, mixed>>}
     */
    public function list(): array
    {
        $decoded = $this->json('cache --json');
        if (! isset($decoded['apps']) || ! is_array($decoded['apps'])) {
            throw new \RuntimeException('cipi cache returned no list (Cipi CLI ≥ ' . self::MIN_CIPI . ' required)');
        }

        return ['apps' => array_values($decoded['apps'])];
    }

    /**
     * @return array{app: string, supported: bool, kind: ?string, enabled: bool, active: bool, ttl: string,
     *               ttl_seconds: int, size: string, storage?: string, in_memory?: bool, memory?: array<string, int>,
     *               clear_on_deploy: bool, exclude: list<string>,
     *               exclude_max: int, files: int, bytes: int, path: string, suspended: bool,
     *               clear_command: string}
     */
    public function show(string $app): array
    {
        $decoded = $this->json('cache ' . escapeshellarg($app) . ' status --json');
        if (! array_key_exists('enabled', $decoded)) {
            throw new \RuntimeException('cipi cache returned no status (Cipi CLI ≥ ' . self::MIN_CIPI . ' required)');
        }

        return $decoded;
    }

    /** Error for validated input, or null. */
    public function inputError(array $input): ?string
    {
        $enabled = (bool) ($input['enabled'] ?? false);
        $given = array_filter(
            ['ttl' => $input['ttl'] ?? null, 'size' => $input['size'] ?? null, 'clear_on_deploy' => $input['clear_on_deploy'] ?? null, 'storage' => $input['storage'] ?? null],
            fn ($v) => $v !== null && $v !== '',
        );
        $exclude = $input['exclude'] ?? null;
        if (! $enabled && ($given !== [] || is_array($exclude))) {
            return 'ttl, size, storage, clear_on_deploy and exclude apply when enabled is true (the list alone: PUT /apps/{name}/cache/exclude)';
        }
        if (isset($given['storage']) && ! in_array($given['storage'], self::STORAGES, true)) {
            return 'storage: disk or memory';
        }
        if (is_array($exclude) && ($error = self::excludeError($exclude)) !== null) {
            return $error;
        }
        if (isset($given['ttl']) && self::ttlSeconds((string) $given['ttl']) === null) {
            return 'ttl: a number and s, m, h or d (30s, 10m, 1h, 7d), thirty days at most';
        }
        if (isset($given['size']) && ! self::sizeValid((string) $given['size'])) {
            return 'size: megabytes or gigabytes, 16m to 100g (256m, 2g)';
        }

        return null;
    }

    /**
     * Turn the cache on (with what is given: the rest stays as it is) or off.
     * nginx is tested before it reloads; a refusal changes nothing.
     *
     * @throws PageCacheRefusedException what the caller can act on (a Node app, nginx's verdict)
     * @throws \RuntimeException an older core, or a failure of the CLI
     */
    public function update(string $app, array $input): array
    {
        $this->version->require(self::MIN_CIPI, 'The page cache');

        $command = 'cache ' . escapeshellarg($app);
        if ($input['enabled'] ?? false) {
            $command .= ' on';
            if (! empty($input['ttl'])) {
                $command .= ' --ttl=' . escapeshellarg((string) $input['ttl']);
            }
            if (! empty($input['size'])) {
                $command .= ' --size=' . escapeshellarg((string) $input['size']);
            }
            if (! empty($input['storage'])) {
                // An older core would not know the flag: refused before it runs.
                $this->version->require(self::MIN_CIPI_STORAGE, 'The page cache in memory');
                $command .= ' --storage=' . escapeshellarg((string) $input['storage']);
            }
            if (isset($input['clear_on_deploy'])) {
                $command .= $input['clear_on_deploy'] ? ' --deploy-clear' : ' --no-deploy-clear';
            }
            if (is_array($input['exclude'] ?? null)) {
                // The whole list; an empty one is none (`--exclude=''`).
                $command .= ' --exclude=' . escapeshellarg(implode(',', self::excludeList($input['exclude'])));
            }
        } else {
            $command .= ' off';
        }
        $this->change($command, 'cipi cache failed');

        return $this->show($app);
    }

    /**
     * The paths of its own the app keeps out of its cache — the whole list, on
     * or off (off, it waits for the cache to be turned on). `/cart*` is
     * everything that starts so; `/feed` the path itself.
     *
     * @param  list<string>  $paths
     * @return array<string, mixed> the status after it
     *
     * @throws PageCacheRefusedException a path that is not one, a Node app, nginx's verdict
     */
    public function exclude(string $app, array $paths): array
    {
        $this->version->require(self::MIN_CIPI, 'The page cache');
        if (($error = self::excludeError($paths)) !== null) {
            throw new PageCacheRefusedException($error);
        }

        $paths = self::excludeList($paths);
        $command = 'cache ' . escapeshellarg($app) . ' exclude '
            . ($paths === [] ? 'remove --all' : 'set ' . escapeshellarg(implode(',', $paths)));
        $this->change($command, 'cipi cache exclude failed');

        return $this->show($app);
    }

    /**
     * The cookies of its own that keep a request out of the app's cache — the
     * whole list, on or off (off, it waits for the cache to be turned on). A
     * currency or a language chosen through a cookie makes another page, and
     * Cipi cannot know every plugin's: a visitor who sends one of these
     * reaches PHP, and what PHP answers is not kept. Cipi's own rules stay.
     *
     * @param  list<string>  $names
     * @return array<string, mixed> the status after it
     *
     * @throws PageCacheRefusedException a name that is not one, a Node app, nginx's verdict
     * @throws \RuntimeException on an older core
     */
    public function cookies(string $app, array $names): array
    {
        $this->version->require(self::MIN_CIPI_COOKIES, "An app's own cookies in the page cache");
        if (($error = self::cookiesError($names)) !== null) {
            throw new PageCacheRefusedException($error);
        }

        $names = self::cookiesList($names);
        $command = 'cache ' . escapeshellarg($app) . ' cookies '
            . ($names === [] ? 'remove --all' : 'set ' . escapeshellarg(implode(',', $names)));
        $this->change($command, 'cipi cache cookies failed');

        return $this->show($app);
    }

    /** What is wrong with a list of cookies, or null. */
    public static function cookiesError(array $names): ?string
    {
        if (count($names) > self::COOKIES_MAX) {
            return 'cookies: ' . self::COOKIES_MAX . ' at most — one with a * covers a family (pll_*)';
        }
        foreach ($names as $name) {
            if ($name === '*') {
                return 'cookies: * is every cookie — name the one that changes the page (wmc_current_currency, pll_*)';
            }
            if (! is_string($name) || ! preg_match(self::COOKIE_PATTERN, $name)) {
                return 'cookies: a name is letters, digits, _ and -, with a * at its end for every name that starts so (wmc_current_currency, pll_*), 64 characters at most';
            }
        }

        return null;
    }

    /**
     * The names, once each, in the order given.
     *
     * @param  list<string>  $names
     * @return list<string>
     */
    public static function cookiesList(array $names): array
    {
        return array_values(array_unique(array_map('strval', $names)));
    }

    /** What is wrong with a list of paths, or null. */
    public static function excludeError(array $paths): ?string
    {
        if (count($paths) > self::EXCLUDE_MAX) {
            return 'exclude: ' . self::EXCLUDE_MAX . ' paths at most — one with a * covers many (/shop/*)';
        }
        foreach ($paths as $path) {
            if (! is_string($path) || ! preg_match(self::EXCLUDE_PATTERN, $path)) {
                return 'exclude: a path is letters, digits, . _ ~ % - / and * for anything (/cart*, /feed, /shop/*/reviews), 128 characters at most';
            }
            if (preg_match('#^/?\*+$#', $path)) {
                return 'exclude: ' . $path . ' is every page — turn the cache off instead';
            }
        }

        return null;
    }

    /**
     * The paths as the CLI keeps them: each with its leading /, once.
     *
     * @param  list<string>  $paths
     * @return list<string>
     */
    public static function excludeList(array $paths): array
    {
        $out = [];
        foreach ($paths as $path) {
            $path = '/' . ltrim((string) $path, '/');
            $path = (string) preg_replace('#\*{2,}#', '*', $path);
            if (! in_array($path, $out, true)) {
                $out[] = $path;
            }
        }

        return $out;
    }

    /**
     * Delete every cached page of the app. The next visit to each page runs
     * PHP and keeps it again.
     *
     * @return array<string, mixed> the status after it, with `cleared` (pages deleted; 0 when the cache is off)
     */
    public function clear(string $app): array
    {
        $this->version->require(self::MIN_CIPI, 'The page cache');

        $plain = $this->change('cache ' . escapeshellarg($app) . ' clear', 'cipi cache clear failed');
        $cleared = preg_match('/emptied\s+—\s+(\d+)\s+page/u', $plain, $m) ? (int) $m[1] : 0;

        return $this->show($app) + ['cleared' => $cleared];
    }

    /** Purge by page (cipi cache <app> purge): Cipi 5.18.0+. */
    public const MIN_CIPI_PURGE = '5.18.0';

    /**
     * A page to purge, as `cipi cache <app> purge` takes it: a path
     * (/blog/post/), a prefix (/blog/*), or a URL on one of the app's
     * domains (https://www.example.com/blog/post/). The characters a browser
     * sends in a path, a * at its end only, no query string.
     */
    public const PURGE_PATTERN = '#^(https?://[A-Za-z0-9.-]{1,253}(:[0-9]{1,5})?)?/[A-Za-z0-9._~%:@!,;=+/-]{0,2047}\*?$#';

    public const PURGE_MAX = 500;

    public const PURGE_RULES = [
        'paths' => ['required', 'array', 'min:1', 'max:' . self::PURGE_MAX],
        'paths.*' => ['string', 'max:2300'],
    ];

    /** What is wrong with a list of pages to purge, or null. */
    public static function purgeError(array $paths): ?string
    {
        if ($paths === []) {
            return 'paths: at least one page — POST /cache/clear empties them all';
        }
        if (count($paths) > self::PURGE_MAX) {
            return 'paths: ' . self::PURGE_MAX . ' pages at most — a prefix (/blog/*) covers many';
        }
        foreach ($paths as $path) {
            if (! is_string($path) || ! preg_match(self::PURGE_PATTERN, $path)) {
                return 'paths: a page is a path (/blog/post/), a prefix (/blog/*) or a URL on a domain of the app — no query string, a * at the end only';
            }
        }

        return null;
    }

    /**
     * Delete some cached pages of the app: every domain and alias, http and
     * https, GET and HEAD, with their query variants. The rest of the cache
     * stays warm.
     *
     * @param  list<string>  $paths
     * @return array{app: string, enabled: bool, purged: int, targets: list<string>}
     */
    public function purge(string $app, array $paths): array
    {
        $this->version->require(self::MIN_CIPI_PURGE, 'Purging some pages of the cache');
        if (($error = self::purgeError($paths)) !== null) {
            throw new PageCacheRefusedException($error);
        }
        $paths = array_values(array_unique($paths));
        $command = 'cache ' . escapeshellarg($app) . ' purge --json ' . implode(' ', array_map('escapeshellarg', $paths));
        $plain = $this->change($command, 'cipi cache purge failed');
        $decoded = CipiAppJitService::decode($plain) ?? [];

        return [
            'app' => $app,
            'enabled' => (bool) ($decoded['enabled'] ?? false),
            'purged' => (int) ($decoded['purged'] ?? 0),
            'targets' => $paths,
        ];
    }

    public static function ttlSeconds(string $ttl): ?int
    {
        if (! preg_match(self::TTL_PATTERN, $ttl, $m)) {
            return null;
        }
        $seconds = (int) $ttl * ['s' => 1, 'm' => 60, 'h' => 3600, 'd' => 86400][$m[1]];

        return $seconds >= 1 && $seconds <= 2592000 ? $seconds : null;
    }

    public static function sizeValid(string $size): bool
    {
        if (! preg_match(self::SIZE_PATTERN, $size, $m)) {
            return false;
        }
        $mb = (int) $size * ($m[1] === 'g' ? 1024 : 1);

        return $mb >= 16 && $mb <= 102400;
    }

    /** Runs a change; the CLI's plain output when it went through. */
    protected function change(string $command, string $fallback): string
    {
        $result = $this->cli->run($command);
        $plain = $this->plain($result);
        if ($result['exit_code'] === 0) {
            return $plain;
        }
        if ($unsupported = $this->unsupported($plain)) {
            throw new \RuntimeException($unsupported);
        }
        $message = $this->firstError($plain) ?? $fallback;
        // What the user can act on: the kind of app, a value, nginx's own verdict.
        if (preg_match('/Node app|Invalid|nginx refused|nginx -t|not found|suspended|not a path|Not a page|At most|Too many paths|every page|wants paths|In memory, the caches|no systemctl|could not be mounted|Could not mount/i', $plain)) {
            throw new PageCacheRefusedException($message);
        }

        throw new \RuntimeException($message);
    }

    /** @return array<string, mixed> */
    protected function json(string $command): array
    {
        $this->version->require(self::MIN_CIPI, 'The page cache');

        $result = $this->cli->run($command);
        $plain = $this->plain($result);
        if ($result['exit_code'] !== 0) {
            throw new \RuntimeException($this->unsupported($plain) ?? $this->firstError($plain) ?? 'cipi cache failed');
        }
        $decoded = CipiAppJitService::decode((string) ($result['output'] ?? ''));
        if ($decoded === null) {
            throw new \RuntimeException('Cipi CLI returned invalid JSON (Cipi CLI ≥ ' . self::MIN_CIPI . ' required)');
        }

        return $decoded;
    }

    /** The API's sudoers are older than the core: `cipi cache` is not in them yet. */
    protected function unsupported(string $detail): ?string
    {
        return preg_match('/sudo: .*(not allowed|a password is required|a terminal is required)|Unknown command/i', $detail)
            ? 'This server cannot manage the page cache yet: Cipi ' . self::MIN_CIPI . '+ is required (cipi self-update, then cipi api update).'
            : null;
    }

    protected function firstError(string $plain): ?string
    {
        if (preg_match('/^\s*(?:\[ERROR\]|✗|✖|Error:)\s*(.+)$/mu', $plain, $m)) {
            return mb_substr(trim($m[1]), 0, 400);
        }
        $line = trim((string) strtok($plain, "\n"));

        return $line !== '' ? mb_substr($line, 0, 400) : null;
    }

    /** @param  array{output?: string}  $result */
    protected function plain(array $result): string
    {
        return trim($this->parser->stripAnsi((string) ($result['output'] ?? '')));
    }
}
