<?php

namespace CipiApi\Services;

/**
 * How long the queue worker lets a job run before it stops it.
 *
 * Ten minutes for every command but a deploy. A deploy is long by nature:
 * after the clone and Composer comes the frontend build, and Cipi's recipes
 * give that step alone 30 minutes — up to an hour where the app asks for it
 * (Cipi 5.18.0, `cipi app deploy-config --build-timeout`; before, Deployer
 * stopped it after 300 seconds). With ten minutes for the whole job, a deploy
 * started from the panel was stopped half way through a build that the same
 * deploy, started from the server's shell or by a Git push, would have
 * finished. Two hours hold the longest build an app can be given and the
 * steps around it.
 */
class CipiJobTimeout
{
    /** Seconds for a job. */
    public const SECONDS = 600;

    /** Seconds for a deploy. */
    public const DEPLOY_SECONDS = 7200;

    /** Exit code of a job the worker stopped: the one timeout(1) uses. */
    public const EXIT_CODE = 124;

    /**
     * @param  string  $command  what follows `cipi`, as CipiJobService::dispatch() gets it
     */
    public static function forCommand(string $command): int
    {
        return self::isDeploy($command) || self::isTransfer($command) || self::isPreviewCreate($command) || self::isMarketplaceInstall($command) || self::isBucketCopy($command) || self::isLambda($command) || self::isAwsData($command) || self::isDbUninstall($command) ? self::DEPLOY_SECONDS : self::SECONDS;
    }

    /**
     * `aws database|cache <app> on …`: an RDS or ElastiCache instance created
     * (5 to 15 minutes, more for RDS on some regions) and a database copied —
     * as long as a deploy may take.
     */
    public static function isAwsData(string $command): bool
    {
        return preg_match('/^aws (database|cache) \S+ on(\s|$)/', trim($command)) === 1;
    }

    /**
     * `serverless setup|enable|disable|deploy|env sync …`: a release packaged and
     * published, a network or a NAT gateway created, CloudFront disabled and
     * deleted (AWS takes a quarter of an hour) — as long as a deploy may take.
     */
    public static function isLambda(string $command): bool
    {
        return preg_match('/^serverless (setup|enable|disable|deploy|env sync)(\s|$)/', trim($command)) === 1;
    }

    /** `preview create …`: an app is made, and then deployed for the first time — as long as a deploy may take. */
    public static function isPreviewCreate(string $command): bool
    {
        return str_starts_with(trim($command), 'preview create ');
    }

    /**
     * `marketplace install …`: an app is made and deployed for the first time, after what
     * it needs is installed on the server — a scanner with its database can be a download
     * of hundreds of MB — as long as a deploy may take.
     */
    public static function isMarketplaceInstall(string $command): bool
    {
        return str_starts_with(trim($command), 'marketplace install ');
    }

    /** `sync push …`: databases and storage travel with the apps — as long as a deploy may take. */
    public static function isTransfer(string $command): bool
    {
        return str_starts_with(trim($command), 'sync push ');
    }

    /** `aws storage <app> sync …`: an app's files copied to its bucket — as long as a transfer may take. */
    public static function isBucketCopy(string $command): bool
    {
        return preg_match('/^aws storage \S+ sync(\s|$)/', trim($command)) === 1;
    }

    /**
     * `deploy <app>` and nothing after it but Deployer's verbosity (-v, -vv,
     * -vvv: Cipi 5.34.0): a rollback, an unlock or a status is quick.
     */
    public static function isDeploy(string $command): bool
    {
        return preg_match('/^deploy \S+( -v{1,3})?$/', trim($command)) === 1;
    }

    /**
     * `db uninstall <server> --remove …`: every database is dumped before the
     * server goes — as long as the databases are large.
     */
    public static function isDbUninstall(string $command): bool
    {
        return preg_match('/^db uninstall \S+ --remove(\s|$)/', trim($command)) === 1;
    }

    /**
     * What a job stopped by the worker says, under whatever it had printed.
     * The command may be past saving or still at work: the server knows.
     */
    public static function stoppedOutput(?string $soFar, string $command, int $seconds): string
    {
        $soFar = rtrim((string) $soFar);
        $note = sprintf(
            '[cipi-api] Stopped after %d minutes: the time the API gives a job of this kind. The command had not ended.',
            intdiv($seconds, 60)
        );
        if (self::isDeploy($command)) {
            $app = trim((string) preg_replace('/ -v{1,3}$/', '', substr(trim($command), strlen('deploy '))), "'\"");
            $note .= sprintf(' On the server, `cipi deploy %s --status` says whether a deploy is still running, and the deploy log how far it went.', $app);
        }

        return $soFar === '' ? $note : $soFar . "\n\n" . $note;
    }
}
