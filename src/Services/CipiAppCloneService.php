<?php

namespace CipiApi\Services;

use CipiApi\Models\CipiJob;

/**
 * A copy of an app as an app of its own (`cipi app clone`): a staging copy, a demo.
 *
 * A Laravel app — Octane, Reverb, search and the shared directories carried over —
 * gets its .env without the secrets and a copy of its database. A custom app (Cipi
 * CLI ≥ 5.26.0) gets a copy of htdocs and, for each linked database, one of its own
 * whose user signs in with the source's password; the lines of the copied files that
 * name the database and its user are pointed at the clone's. `with_db` false: the
 * databases are made empty. Node, Laravel Rust, Laravel Go, WordPress and Symfony
 * apps are releases of a repository: their copy is the preview of a branch.
 *
 * Shared by POST /apps/{name}/clone and the AppClone MCP tool. Throws
 * \OutOfBoundsException (404), \OverflowException (409: a name or domain taken),
 * \InvalidArgumentException (422) or \RuntimeException (503: an older core).
 */
class CipiAppCloneService
{
    public const MIN_CIPI_CUSTOM = '5.26.0';

    public function __construct(
        protected CipiValidationService $validator,
    ) {}

    /**
     * @param  array{domain?: ?string, name?: ?string, branch?: ?string, env?: ?string, with_db?: ?bool}  $opts
     * @return array{command: string, params: array<string, mixed>}
     */
    public function command(string $app, array $opts): array
    {
        if (! $this->validator->appExists($app)) {
            throw new \OutOfBoundsException("App '{$app}' not found");
        }
        if ($this->validator->getPreviewOf($app) !== null) {
            throw new \InvalidArgumentException("'{$app}' is a preview: clone the app it is the preview of");
        }
        if ($this->validator->isNodeApp($app)) {
            throw new \InvalidArgumentException("A Node, Laravel Rust or Laravel Go app is copied as the preview of a branch (POST /apps/{$app}/previews)");
        }
        if ($this->validator->getAppFramework($app) !== null) {
            throw new \InvalidArgumentException("A WordPress or Symfony app is copied as the preview of a branch, with a copy of its database (POST /apps/{$app}/previews, db: copy)");
        }
        $custom = $this->validator->isCustomApp($app);
        if ($custom && $this->validator->coreOlderThan(self::MIN_CIPI_CUSTOM)) {
            throw new \RuntimeException('Cloning a custom app needs Cipi '.self::MIN_CIPI_CUSTOM.'+ on the server (cipi self-update)');
        }

        $domain = trim((string) ($opts['domain'] ?? ''));
        if ($err = $this->validator->domainError($domain)) {
            throw new \InvalidArgumentException($err);
        }
        if ($usedBy = $this->validator->domainUsedBy($domain)) {
            throw new \OverflowException("Domain '{$domain}' is already used by app '{$usedBy}'");
        }
        $clone = trim((string) ($opts['name'] ?? ''));
        if ($clone !== '') {
            if ($err = $this->validator->usernameError($clone)) {
                throw new \InvalidArgumentException($err);
            }
            if ($this->validator->appExists($clone) || $this->pending($clone)) {
                throw new \OverflowException("App '{$clone}' already exists");
            }
        }
        $env = trim((string) ($opts['env'] ?? ''));
        if ($env !== '' && ($err = $this->validator->envError($env))) {
            throw new \InvalidArgumentException($err);
        }
        $branch = trim((string) ($opts['branch'] ?? ''));
        if ($branch !== '' && $custom) {
            throw new \InvalidArgumentException("'branch' is for a Laravel app: a custom app is cloned with its files as they are");
        }
        if ($branch !== '' && (! preg_match('#^[A-Za-z0-9._/-]{1,64}$#', $branch) || str_contains($branch, '..'))) {
            throw new \InvalidArgumentException("Invalid branch '{$branch}'");
        }
        $withDb = ($opts['with_db'] ?? null) !== false;

        $args = ['app clone', escapeshellarg($app), '--domain='.escapeshellarg($domain)];
        if ($clone !== '') {
            $args[] = '--name='.escapeshellarg($clone);
        }
        if ($branch !== '') {
            $args[] = '--branch='.escapeshellarg($branch);
        }
        if ($env !== '') {
            $args[] = '--env='.escapeshellarg($env);
        }
        $args[] = $withDb ? '--with-db' : '--no-db';

        return [
            'command' => implode(' ', $args),
            'params' => array_filter([
                'app' => $app,
                'user' => $clone !== '' ? $clone : null,
                'domain' => $domain,
                'branch' => $branch !== '' ? $branch : null,
                'env' => $env !== '' ? $env : null,
                'with_db' => $withDb,
                'custom' => $custom,
            ], fn ($v) => $v !== null),
        ];
    }

    /** An app of that name being created or cloned right now. */
    protected function pending(string $user): bool
    {
        return CipiJob::whereIn('type', ['app-create', 'app-clone'])
            ->whereIn('status', ['pending', 'running'])
            ->where('params->user', $user)
            ->exists();
    }
}
