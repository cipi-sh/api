<?php

namespace CipiApi\Services;

use CipiApi\Models\CipiJob;

/**
 * The token ability each job type is created under — the one the route (or
 * MCP tool) that queues it enforces. Reading a job back (GET /api/jobs/{id})
 * needs the same ability: a job's output is the CLI's, and for app-create,
 * db-create and db-password it holds a password. A token without the ability
 * gets the same 404 as a job that does not exist, so an id alone tells nothing.
 *
 * Every type {@see CipiJobService::dispatch()} accepts must be listed here:
 * dispatch refuses an unknown type, so a job type added without an ability can
 * neither be queued nor read by everybody by mistake.
 */
final class CipiJobAbilities
{
    /** @var array<string, string> job type => ability */
    public const ABILITIES = [
        'app-create' => 'apps-create',
        'app-clone' => 'apps-create',
        'app-edit' => 'apps-edit',
        'app-webhook-recreate' => 'apps-edit',
        'app-fix-permissions' => 'apps-edit',
        'app-limits' => 'apps-edit',
        'app-jit' => 'apps-edit',
        'app-disable-functions' => 'apps-edit',
        'app-ini-set' => 'apps-edit',
        'app-ini-unset' => 'apps-edit',
        'php-ini-set' => 'php-manage',
        'php-ini-unset' => 'php-manage',
        'aws-install' => 'aws-manage',
        'aws-mail-on' => 'aws-manage',
        'aws-mail-off' => 'aws-manage',
        'aws-storage-on' => 'aws-manage',
        'aws-storage-off' => 'aws-manage',
        'aws-storage-sync' => 'aws-manage',
        'aws-keys-rotate' => 'aws-manage',
        'aws-database-on' => 'aws-manage',
        'aws-database-off' => 'aws-manage',
        'aws-cache-on' => 'aws-manage',
        'aws-cache-off' => 'aws-manage',
        'aws-queues-on' => 'aws-manage',
        'aws-queues-off' => 'aws-manage',
        'serverless-setup' => 'serverless-manage',
        'serverless-enable' => 'serverless-manage',
        'serverless-disable' => 'serverless-manage',
        'serverless-deploy' => 'serverless-manage',
        'serverless-env-sync' => 'serverless-manage',
        'serverless-cutover' => 'serverless-manage',
        'serverless-failback' => 'serverless-manage',
        'app-delete' => 'apps-delete',
        'preview-create' => 'apps-create',
        'preview-delete' => 'apps-delete',
        'server-domain-set' => 'nginx-manage',
        'server-domain-remove' => 'nginx-manage',
        'app-suspend' => 'apps-suspend',
        'app-unsuspend' => 'apps-suspend',
        'app-artisan' => 'apps-artisan',
        'app-run' => 'apps-run',
        'app-deploy' => 'deploy-manage',
        'app-deploy-rollback' => 'deploy-manage',
        'app-deploy-unlock' => 'deploy-manage',
        'app-yml-apply' => 'yml-manage',
        'sync-push' => 'sync-manage',
        'alias-create' => 'aliases-create',
        'alias-delete' => 'aliases-delete',
        'www-add' => 'www-manage',
        'www-force-to-root' => 'www-manage',
        'www-force-from-root' => 'www-manage',
        'www-clear' => 'www-manage',
        'ssl-install' => 'ssl-manage',
        'ssl-force' => 'ssl-manage',
        'db-create' => 'dbs-create',
        'db-backup' => 'dbs-manage',
        'db-restore' => 'dbs-manage',
        'db-password' => 'dbs-manage',
        'db-install' => 'dbs-manage',
        'db-uninstall' => 'dbs-manage',
        'php-install' => 'php-manage',
        'frankenphp-upgrade' => 'php-manage',
        'octane-php' => 'php-manage',
        'octane-restart' => 'php-manage',
        'service-restart' => 'services-manage',
        'valkey-isolate' => 'services-manage',
        'valkey-share' => 'services-manage',
        'node-restart' => 'node-manage',
        'node-install' => 'node-runtimes-manage',
        'node-upgrade' => 'node-runtimes-manage',
        'node-default' => 'node-runtimes-manage',
        'node-remove' => 'node-runtimes-manage',
        'rust-install' => 'node-runtimes-manage',
        'rust-update' => 'node-runtimes-manage',
        'rust-prune' => 'node-runtimes-manage',
        'rust-clean' => 'node-manage',
        'go-install' => 'node-runtimes-manage',
        'go-update' => 'node-runtimes-manage',
        'go-clean' => 'node-manage',
        'backup-verify' => 'backups-manage',
        'crowdsec-enable' => 'firewall-manage',
        'crowdsec-disable' => 'firewall-manage',
        'package-install' => 'packages-manage',
        'package-remove' => 'packages-manage',
    ];

    public static function forType(string $type): ?string
    {
        // Cipi 6: the jobs of CipiOps carry their ability in the table itself.
        return self::ABILITIES[$type] ?? CipiOps::jobAbilities()[$type] ?? null;
    }

    /**
     * Whether the authenticated user's current token may read the job.
     *
     * @param  mixed  $user  The Sanctum user of the request ({@see \Laravel\Sanctum\HasApiTokens::tokenCan()}).
     */
    public static function canRead(mixed $user, CipiJob $job): bool
    {
        $ability = self::forType((string) $job->type);
        if ($ability === null || $user === null || ! method_exists($user, 'tokenCan')) {
            return false;
        }

        return (bool) $user->tokenCan($ability);
    }
}
