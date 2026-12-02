<?php

namespace CipiApi\Services;

/**
 * The previews of a branch (`cipi preview`, Cipi CLI ≥ 5.24.0): an app of
 * its own under the server's domain — `<app>-<branch>-<random>.<domain>`,
 * with its database and certificate — made like the app it comes from, on
 * another branch, and removed when the branch is deleted from the repository.
 *
 * Listing is read from `sudo cipi preview list --json`; creating and deleting
 * are jobs (a create ends with the first deploy).
 */
class CipiPreviewService
{
    public const MIN_CIPI = '5.24.0';

    public const DB_MODES = ['empty', 'copy', 'none'];

    public function __construct(
        protected CipiCliService $cli,
        protected CipiValidationService $validator,
        protected CipiVersionService $version,
    ) {}

    /**
     * @return array{server_domain: ?string, previews: list<array{name: string, app: string, branch: string, domain: string, url: string, php: ?string, created_at: ?string, keep: bool, auto: bool, webhook: bool, database: ?string}>}
     */
    public function list(?string $app = null): array
    {
        $this->version->require(self::MIN_CIPI, 'Previews of a branch');
        if ($app !== null && ! $this->validator->appExists($app)) {
            throw new \OutOfBoundsException("App '{$app}' not found");
        }
        $result = $this->cli->run($app === null ? 'preview list --json' : 'preview list '.escapeshellarg($app).' --json');
        $plain = trim((string) preg_replace('/\x1b\[[0-9;]*m/', '', (string) ($result['output'] ?? '')));
        if (($result['exit_code'] ?? 1) !== 0) {
            throw new \RuntimeException($plain !== '' ? $plain : 'cipi preview list failed');
        }
        $d = json_decode($plain, true);
        if (! is_array($d) || ! array_key_exists('previews', $d)) {
            throw new \RuntimeException('Cipi CLI returned invalid JSON (Cipi CLI ≥ '.self::MIN_CIPI.' required)');
        }
        $previews = [];
        foreach ((array) $d['previews'] as $row) {
            if (! is_array($row) || ! is_string($row['name'] ?? null)) {
                continue;
            }
            $previews[] = [
                'name' => $row['name'],
                'app' => (string) ($row['app'] ?? ''),
                'branch' => (string) ($row['branch'] ?? ''),
                'domain' => (string) ($row['domain'] ?? ''),
                'url' => (string) ($row['url'] ?? ''),
                'php' => is_string($row['php'] ?? null) ? $row['php'] : null,
                'created_at' => is_string($row['created_at'] ?? null) ? $row['created_at'] : null,
                'keep' => (bool) ($row['keep'] ?? false),
                'auto' => (bool) ($row['auto'] ?? true),
                'webhook' => (bool) ($row['webhook'] ?? false),
                'database' => is_string($row['database'] ?? null) ? $row['database'] : null,
            ];
        }

        return [
            'server_domain' => is_string($d['server_domain'] ?? null) && $d['server_domain'] !== '' ? $d['server_domain'] : null,
            'previews' => $previews,
        ];
    }

    /**
     * `preview create <app> <branch> …`, for a job — checked first with the
     * CLI's own rules, so that what cannot work is a 422 and not a failed job.
     *
     * @param  array{db?: ?string, deploy?: ?bool, ssl?: ?bool, keep?: ?bool}  $options
     */
    public function createCommand(string $app, string $branch, array $options = []): string
    {
        $this->version->require(self::MIN_CIPI, 'Previews of a branch');
        if (! $this->validator->appExists($app)) {
            throw new \OutOfBoundsException("App '{$app}' not found");
        }
        if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9._\/-]{0,190}$/', $branch) || str_contains($branch, '..')) {
            throw new \InvalidArgumentException('Invalid branch name');
        }
        if ($this->validator->getPreviewOf($app) !== null) {
            throw new \InvalidArgumentException("'{$app}' is itself a preview: make the preview from the app it is a preview of");
        }
        $kind = $this->validator->getAppKind($app);
        $apps = $this->validator->getApps();
        if ($kind === 'custom' || (string) ($apps[$app]['repository'] ?? '') === '') {
            throw new \InvalidArgumentException("'{$app}' is a custom app: a preview is another release of a repository, and a custom app has none");
        }
        if ($branch === (string) ($apps[$app]['branch'] ?? '')) {
            throw new \InvalidArgumentException("'{$branch}' is the branch '{$app}' itself deploys: a preview is of another branch");
        }
        $db = $options['db'] ?? null;
        if ($db !== null && ! in_array($db, self::DB_MODES, true)) {
            throw new \InvalidArgumentException('db is one of: '.implode(', ', self::DB_MODES));
        }
        if ($db === 'none' && $kind === 'laravel') {
            throw new \InvalidArgumentException('A Laravel app always has its own database: db is empty (default) or copy');
        }
        foreach ($apps as $name => $other) {
            if (($other['preview_of'] ?? null) === $app && ($other['branch'] ?? null) === $branch) {
                throw new \InvalidArgumentException("'{$app}' already has a preview of '{$branch}': {$name}");
            }
        }

        $command = 'preview create '.escapeshellarg($app).' '.escapeshellarg($branch);
        if ($db !== null) {
            $command .= ' --db='.$db;
        }
        if (($options['deploy'] ?? true) === false) {
            $command .= ' --no-deploy';
        }
        if (($options['ssl'] ?? true) === false) {
            $command .= ' --no-ssl';
        }
        if (($options['keep'] ?? false) === true) {
            $command .= ' --keep';
        }

        return $command;
    }

    /** `preview delete <preview> --yes`, for a job. Only what is a preview: an app is deleted with DELETE /api/apps/{name}. */
    public function deleteCommand(string $preview): string
    {
        $this->assertPreview($preview);

        return 'preview delete '.escapeshellarg($preview).' --yes';
    }

    /**
     * `preview keep <preview> on|off`: on, it stays when its branch is deleted.
     *
     * @return array<string, mixed> the preview after the change
     */
    public function keep(string $preview, bool $on): array
    {
        $this->assertPreview($preview);
        $result = $this->cli->run('preview keep '.escapeshellarg($preview).' '.($on ? 'on' : 'off'));
        $plain = trim((string) preg_replace('/\x1b\[[0-9;]*m/', '', (string) ($result['output'] ?? '')));
        if (($result['exit_code'] ?? 1) !== 0) {
            throw new ServerDomainRefusedException(CipiServerDomainService::lastError($plain) ?? 'cipi preview keep failed');
        }
        foreach ($this->list()['previews'] as $row) {
            if ($row['name'] === $preview) {
                return $row;
            }
        }

        return ['name' => $preview, 'keep' => $on];
    }

    protected function assertPreview(string $preview): void
    {
        $this->version->require(self::MIN_CIPI, 'Previews of a branch');
        if (! $this->validator->appExists($preview)) {
            throw new \OutOfBoundsException("Preview '{$preview}' not found");
        }
        if ($this->validator->getPreviewOf($preview) === null) {
            throw new \InvalidArgumentException("'{$preview}' is not a preview: an app is deleted with DELETE /api/apps/{$preview}");
        }
    }
}
