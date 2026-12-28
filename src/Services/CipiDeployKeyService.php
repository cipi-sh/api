<?php

namespace CipiApi\Services;

/**
 * The deploy key of an app (`cipi app deploy-key`, Cipi CLI ≥ 5.34.0): the
 * SSH key the app reads its repository with — shown with where it goes on
 * the Git provider and whether Cipi put it there, and made again.
 *
 * Only the public key leaves the server. A new key is put on the repository
 * before anything changes when the server has the provider's token; when the
 * provider refuses (a token that may not manage that repository's deploy
 * keys), nothing changed and the refusal says so. `manual` does not ask the
 * provider: the key is made, and it is the person's to add to the repository.
 *
 * Synchronous: a few seconds, and the answer is what a person has to read.
 */
class CipiDeployKeyService
{
    public const MIN_CIPI = '5.34.0';

    public const FEATURE = 'The deploy key of an app';

    public function __construct(
        protected CipiCliService $cli,
        protected CipiValidationService $validator,
        protected CipiVersionService $version,
    ) {}

    /**
     * @return array{app: string, public_key: ?string, type: ?string, fingerprint: ?string, repository: ?string, branch: ?string, public_repository: bool, needed: bool, provider: ?string, provider_label: ?string, token: bool, registered: bool, key_id: ?string, title: string, where: list<string>, reads_with: ?string}
     *
     * @throws \OutOfBoundsException no such app
     * @throws \RuntimeException an older core, or the CLI failed
     */
    public function show(string $app): array
    {
        $this->assertApp($app);
        $this->version->require(self::MIN_CIPI, self::FEATURE);
        $result = $this->cli->run('app deploy-key '.escapeshellarg($app).' --json');
        $plain = self::plain($result['output'] ?? '');
        if (($result['exit_code'] ?? 1) !== 0) {
            throw new \RuntimeException(self::lastError($plain) ?? 'cipi app deploy-key failed');
        }
        $decoded = CipiSslCaService::lastJson($plain);
        if (! is_array($decoded) || ! array_key_exists('public_key', $decoded)) {
            throw new \RuntimeException('cipi app deploy-key returned invalid JSON (Cipi CLI ≥ '.self::MIN_CIPI.' required)');
        }

        return self::key($app, $decoded);
    }

    /**
     * A new key in place of the app's. The caller has asked the person first:
     * `--yes` is always sent, the CLI never asks from here.
     *
     * @return array<string, mixed> the key, and what happened: regenerated, manual, forge_error, previous_fingerprint, previous_removed, repository_access, repository_error
     *
     * @throws \OutOfBoundsException no such app
     * @throws DeployKeyRefusedException the CLI said no; nothing changed
     * @throws \RuntimeException an older core, or an answer that cannot be read
     */
    public function regenerate(string $app, bool $manual = false): array
    {
        $this->assertApp($app);
        $this->version->require(self::MIN_CIPI, self::FEATURE);
        $result = $this->cli->run(self::regenerateCommand($app, $manual));
        $plain = self::plain($result['output'] ?? '');
        if (($result['exit_code'] ?? 1) !== 0) {
            $error = self::lastError($plain) ?? 'cipi app deploy-key --regenerate failed';

            throw new DeployKeyRefusedException($error, self::isForgeRefusal($error));
        }
        $decoded = CipiSslCaService::lastJson($plain);
        if (! is_array($decoded) || ! array_key_exists('public_key', $decoded)) {
            // The key was made: say what it is now, without what happened on the way.
            return $this->show($app) + ['regenerated' => true, 'manual' => $manual];
        }
        $str = fn (string $k): ?string => is_scalar($decoded[$k] ?? null) && (string) $decoded[$k] !== '' ? (string) $decoded[$k] : null;
        $access = $str('repository_access');

        return self::key($app, $decoded) + [
            'regenerated' => (bool) ($decoded['regenerated'] ?? true),
            'manual' => (bool) ($decoded['manual'] ?? $manual),
            'forge_error' => $str('forge_error'),
            'previous_fingerprint' => $str('previous_fingerprint'),
            'previous_removed' => (bool) ($decoded['previous_removed'] ?? false),
            'repository_access' => in_array($access, ['ok', 'nobranch', 'denied'], true) ? $access : null,
            'repository_error' => $str('repository_error'),
        ];
    }

    /** `--manual` and nothing else comes from the client. */
    public static function regenerateCommand(string $app, bool $manual): string
    {
        return 'app deploy-key '.escapeshellarg($app).' --regenerate --yes --json'.($manual ? ' --manual' : '');
    }

    /** "GitHub did not take the new key: …" — the refusal `manual` goes past. */
    public static function isForgeRefusal(string $error): bool
    {
        return str_contains($error, 'did not take the new key');
    }

    /** What a person reads after a new key was made. */
    public static function message(array $key): string
    {
        if (! ($key['needed'] ?? false)) {
            return 'New deploy key in place. The repository needs none.';
        }
        if ($key['registered'] ?? false) {
            $label = (string) ($key['provider_label'] ?? 'the Git provider');

            return "New deploy key in place and added to the repository on {$label}."
                .(($key['previous_removed'] ?? false) ? ' The old one was removed from it.' : ' Remove the old one from it.');
        }

        return 'New deploy key in place. Add it to the repository, read access only: deploys fail until it is there.';
    }

    /**
     * The last `[ERROR]` line of what the CLI printed, without the prefix
     * (the output is already without colours); the whole text when there is none.
     */
    public static function lastError(string $plain): ?string
    {
        $found = null;
        foreach (preg_split("/\r\n|\r|\n/", $plain) ?: [] as $line) {
            if (preg_match('/^\[ERROR\]\s*(.+)$/', trim($line), $m)) {
                $found = trim($m[1]);
            }
        }
        if ($found !== null) {
            return $found;
        }
        $plain = trim($plain);

        return $plain !== '' ? $plain : null;
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array{app: string, public_key: ?string, type: ?string, fingerprint: ?string, repository: ?string, branch: ?string, public_repository: bool, needed: bool, provider: ?string, provider_label: ?string, token: bool, registered: bool, key_id: ?string, title: string, where: list<string>, reads_with: ?string}
     */
    public static function key(string $app, array $d): array
    {
        $str = fn (string $k): ?string => is_scalar($d[$k] ?? null) && (string) $d[$k] !== '' ? (string) $d[$k] : null;

        return [
            'app' => $app,
            'public_key' => $str('public_key'),
            'type' => $str('type'),
            'fingerprint' => $str('fingerprint'),
            'repository' => $str('repository'),
            'branch' => $str('branch'),
            'public_repository' => (bool) ($d['public_repository'] ?? false),
            'needed' => (bool) ($d['needed'] ?? false),
            'provider' => $str('provider'),
            'provider_label' => $str('provider_label'),
            'token' => (bool) ($d['token'] ?? false),
            'registered' => (bool) ($d['registered'] ?? false),
            'key_id' => $str('key_id'),
            'title' => $str('title') ?? "cipi:{$app}",
            'where' => array_values(array_filter((array) ($d['where'] ?? []), fn ($l) => is_string($l) && $l !== '')),
            // Hub (https://hub.web.ap.it) has no SSH: the app has a deploy token there, and `needed` is false.
            'reads_with' => in_array($d['reads_with'] ?? null, ['key', 'token'], true) ? $d['reads_with'] : null,
        ];
    }

    protected function assertApp(string $app): void
    {
        if (! $this->validator->appExists($app)) {
            throw new \OutOfBoundsException("App '{$app}' not found");
        }
    }

    protected static function plain(string $output): string
    {
        return trim((string) preg_replace('/\x1b\[[0-9;]*m/', '', $output));
    }
}
