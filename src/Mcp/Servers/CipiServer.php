<?php

namespace CipiApi\Mcp\Servers;

use CipiApi\Mcp\Tools\AliasAddTool;
use CipiApi\Mcp\Tools\AliasListTool;
use CipiApi\Mcp\Tools\AliasRemoveTool;
use CipiApi\Mcp\Tools\AppCloneTool;
use CipiApi\Mcp\Tools\AppCreateTool;
use CipiApi\Mcp\Tools\AppDeleteTool;
use CipiApi\Mcp\Tools\AppFixPermissionsTool;
use CipiApi\Mcp\Tools\AppJitShowTool;
use CipiApi\Mcp\Tools\AppJitUpdateTool;
use CipiApi\Mcp\Tools\AppLimitsShowTool;
use CipiApi\Mcp\Tools\AppLimitsUpdateTool;
use CipiApi\Mcp\Tools\AppYmlApplyTool;
use CipiApi\Mcp\Tools\AppYmlAutoTool;
use CipiApi\Mcp\Tools\AppYmlShowTool;
use CipiApi\Mcp\Tools\DeployAuditTool;
use CipiApi\Mcp\Tools\DeployStatusTool;
use CipiApi\Mcp\Tools\DiskDatabasesTool;
use CipiApi\Mcp\Tools\DiskUsageTool;
use CipiApi\Mcp\Tools\MetricsEventsTool;
use CipiApi\Mcp\Tools\MetricsOverviewTool;
use CipiApi\Mcp\Tools\MetricsSeriesTool;
use CipiApi\Mcp\Tools\MetricsSettingsShowTool;
use CipiApi\Mcp\Tools\MetricsSettingsUpdateTool;
use CipiApi\Mcp\Tools\MetricsUptimeTool;
use CipiApi\Mcp\Tools\NotificationChannelRemoveTool;
use CipiApi\Mcp\Tools\NotificationChannelSaveTool;
use CipiApi\Mcp\Tools\NotificationChannelTestTool;
use CipiApi\Mcp\Tools\NotificationsShowTool;
use CipiApi\Mcp\Tools\NotificationTriggersUpdateTool;
use CipiApi\Mcp\Tools\MonitorListTool;
use CipiApi\Mcp\Tools\NodeRestartTool;
use CipiApi\Mcp\Tools\NodeRuntimesTool;
use CipiApi\Mcp\Tools\NginxWildcardsTool;
use CipiApi\Mcp\Tools\AppWebhookAutoTool;
use CipiApi\Mcp\Tools\AppWebhookShowTool;
use CipiApi\Mcp\Tools\PreviewCreateTool;
use CipiApi\Mcp\Tools\PreviewDeleteTool;
use CipiApi\Mcp\Tools\PreviewListTool;
use CipiApi\Mcp\Tools\ServerDomainShowTool;
use CipiApi\Mcp\Tools\GoStatusTool;
use CipiApi\Mcp\Tools\RustStatusTool;
use CipiApi\Mcp\Tools\NodeStatusTool;
use CipiApi\Mcp\Tools\PackageListTool;
use CipiApi\Mcp\Tools\ProxyAddTool;
use CipiApi\Mcp\Tools\ProxyListTool;
use CipiApi\Mcp\Tools\ProxyRemoveTool;
use CipiApi\Mcp\Tools\RedirectAddTool;
use CipiApi\Mcp\Tools\RedirectListTool;
use CipiApi\Mcp\Tools\RedirectRemoveTool;
use CipiApi\Mcp\Tools\RedirectSetTool;
use CipiApi\Mcp\Tools\RedirectToggleTool;
use CipiApi\Mcp\Tools\RedirectUnsetTool;
use CipiApi\Mcp\Tools\SearchDisableTool;
use CipiApi\Mcp\Tools\SearchEnableTool;
use CipiApi\Mcp\Tools\SearchStatusTool;
use CipiApi\Mcp\Tools\FirewallStatusTool;
use CipiApi\Mcp\Tools\ZtStatusTool;
use CipiApi\Mcp\Tools\AppDeployConfigShowTool;
use CipiApi\Mcp\Tools\AppDeployConfigUpdateTool;
use CipiApi\Mcp\Tools\AppDeployKeyRegenerateTool;
use CipiApi\Mcp\Tools\AppDeployKeyShowTool;
use CipiApi\Mcp\Tools\AppDeployRollbackTool;
use CipiApi\Mcp\Tools\AppDeployTool;
use CipiApi\Mcp\Tools\AppDeployUnlockTool;
use CipiApi\Mcp\Tools\AppEditTool;
use CipiApi\Mcp\Tools\AppListTool;
use CipiApi\Mcp\Tools\AppShowTool;
use CipiApi\Mcp\Tools\AppStatusTool;
use CipiApi\Mcp\Tools\AppSbomTool;
use CipiApi\Mcp\Tools\AuditLogTool;
use CipiApi\Mcp\Tools\AwsMailTool;
use CipiApi\Mcp\Tools\AwsStatusTool;
use CipiApi\Mcp\Tools\AwsDataTool;
use CipiApi\Mcp\Tools\AwsStorageTool;
use CipiApi\Mcp\Tools\ServerlessTool;
use CipiApi\Mcp\Tools\ApiLogShowTool;
use CipiApi\Mcp\Tools\AppArtisanTool;
use CipiApi\Mcp\Tools\AppAuthJsonCreateTool;
use CipiApi\Mcp\Tools\AppAuthJsonDeleteTool;
use CipiApi\Mcp\Tools\AppAuthJsonShowTool;
use CipiApi\Mcp\Tools\AppAuthJsonUpdateTool;
use CipiApi\Mcp\Tools\AppBasicAuthDisableTool;
use CipiApi\Mcp\Tools\AppBasicAuthEnableTool;
use CipiApi\Mcp\Tools\AppBasicAuthStatusTool;
use CipiApi\Mcp\Tools\AppEnvShowTool;
use CipiApi\Mcp\Tools\AppEnvUpdateTool;
use CipiApi\Mcp\Tools\AppLogsTool;
use CipiApi\Mcp\Tools\AppRunCommandsTool;
use CipiApi\Mcp\Tools\AppRunTool;
use CipiApi\Mcp\Tools\AppSuspendTool;
use CipiApi\Mcp\Tools\AppUnsuspendTool;
use CipiApi\Mcp\Tools\AppWebhookRecreateTool;
use CipiApi\Mcp\Tools\DbBackupTool;
use CipiApi\Mcp\Tools\DbCreateTool;
use CipiApi\Mcp\Tools\DbEnginesTool;
use CipiApi\Mcp\Tools\DbListTool;
use CipiApi\Mcp\Tools\DbPasswordTool;
use CipiApi\Mcp\Tools\DbRestoreTool;
use CipiApi\Mcp\Tools\DbUninstallPlanTool;
use CipiApi\Mcp\Tools\DbUninstallTool;
use CipiApi\Mcp\Tools\AccessCommandsShowTool;
use CipiApi\Mcp\Tools\IpWhitelistShowTool;
use CipiApi\Mcp\Tools\JobShowTool;
use CipiApi\Mcp\Tools\FrankenPhpStatusTool;
use CipiApi\Mcp\Tools\FrankenPhpUpgradeTool;
use CipiApi\Mcp\Tools\OctanePhpShowTool;
use CipiApi\Mcp\Tools\OctanePhpSwitchTool;
use CipiApi\Mcp\Tools\ObjectCacheShowTool;
use CipiApi\Mcp\Tools\PageCacheClearTool;
use CipiApi\Mcp\Tools\PageCacheCookiesTool;
use CipiApi\Mcp\Tools\PageCachePurgeTool;
use CipiApi\Mcp\Tools\PageCacheShowTool;
use CipiApi\Mcp\Tools\PageCacheUpdateTool;
use CipiApi\Mcp\Tools\ValkeyListTool;
use CipiApi\Mcp\Tools\PhpIniSetTool;
use CipiApi\Mcp\Tools\PhpIniShowTool;
use CipiApi\Mcp\Tools\PhpIniUnsetTool;
use CipiApi\Mcp\Tools\PhpListTool;
use CipiApi\Mcp\Tools\ServerStatusTool;
use CipiApi\Mcp\Tools\ServiceListTool;
use CipiApi\Mcp\Tools\SslCaShowTool;
use CipiApi\Mcp\Tools\SslCustomShowTool;
use CipiApi\Mcp\Tools\SslDnsListTool;
use CipiApi\Mcp\Tools\SslForceTool;
use CipiApi\Mcp\Tools\SslInstallTool;
use CipiApi\Mcp\Tools\WwwAddTool;
use CipiApi\Mcp\Tools\WwwClearTool;
use CipiApi\Mcp\Tools\WwwForceFromRootTool;
use CipiApi\Mcp\Tools\WwwForceToRootTool;
use CipiApi\Mcp\Tools\WwwStatusTool;
use CipiApi\Mcp\Tools\ShieldListTool;
use CipiApi\Mcp\Tools\ShieldShowTool;
use CipiApi\Mcp\Tools\ShieldApplyTool;
use CipiApi\Mcp\Tools\ShieldHardenTool;
use CipiApi\Mcp\Tools\WafEventsTool;
use CipiApi\Mcp\Tools\SecscanListTool;
use CipiApi\Mcp\Tools\SecscanStatusTool;
use CipiApi\Mcp\Tools\SecscanScanTool;
use CipiApi\Mcp\Tools\SecscanIssuesTool;
use CipiApi\Mcp\Tools\SecscanIssueMarkTool;
use CipiApi\Mcp\Tools\SecscanReportTool;
use CipiApi\Mcp\Tools\SecscanErrorsTool;
use CipiApi\Mcp\Tools\BalancerListTool;
use CipiApi\Mcp\Tools\BalancerShowTool;
use CipiApi\Mcp\Tools\BalancerApplyTool;
use CipiApi\Mcp\Tools\BalancerDrainTool;
use CipiApi\Mcp\Tools\BalancerUndrainTool;
use CipiApi\Mcp\Tools\BalancerStatsTool;
use CipiApi\Mcp\Tools\OptimizerStatusTool;
use CipiApi\Mcp\Tools\OptimizerShowTool;
use CipiApi\Mcp\Tools\OptimizerApplyTool;
use CipiApi\Mcp\Tools\OptimizerPreviewTool;
use CipiApi\Mcp\Tools\TrafficListTool;
use CipiApi\Mcp\Tools\TrafficShowTool;
use CipiApi\Mcp\Tools\AnalyticsListTool;
use CipiApi\Mcp\Tools\AnalyticsShowTool;
use CipiApi\Mcp\Tools\DbPitrStatusTool;
use CipiApi\Mcp\Tools\DbPitrRecoverTool;
use CipiApi\Mcp\Tools\DbSlowlogDigestTool;
use CipiApi\Mcp\Tools\MarketplaceInstallTool;
use CipiApi\Mcp\Tools\MarketplaceListTool;
use CipiApi\Mcp\Tools\WordpressListTool;
use CipiApi\Mcp\Tools\WordpressStatusTool;
use CipiApi\Mcp\Tools\WordpressUpdateTool;
use CipiApi\Mcp\Tools\WordpressRollbackTool;
use CipiApi\Mcp\Tools\DockerListTool;
use CipiApi\Mcp\Tools\DockerAddTool;
use CipiApi\Mcp\Tools\MailerStatusTool;
use CipiApi\Mcp\Tools\MailerCheckTool;
use CipiApi\Mcp\Tools\MailerDomainsTool;
use CipiApi\Mcp\Tools\MailerDomainShowTool;
use CipiApi\Mcp\Tools\MailerQueueTool;
use CipiApi\Mcp\Tools\MailerLogTool;
use CipiApi\Mcp\Tools\StorageStatusTool;
use CipiApi\Mcp\Tools\StorageBucketsTool;
use CipiApi\Mcp\Tools\StorageBucketCreateTool;
use CipiApi\Mcp\Tools\StorageBucketShowTool;
use CipiApi\Mcp\Tools\StorageLinkTool;
use CipiApi\Mcp\Tools\EncryptionStatusTool;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server;

#[Name('Cipi Server')]
#[Version('1.9.0')]
#[Instructions('Cipi server management: apps (Laravel, WordPress, Symfony, Laravel Rust, Node, custom) with an environment label each (production, staging, …), the server\'s own wildcard domain (read-only here), the Git webhook of an app (who answers a push, automatic deploys on or off), the deploy key of an app (shown, made again), previews of a branch (an app of its own under the server\'s domain, removed with the branch), aliases, www redirects, app/path redirects, prefix proxies, databases (MariaDB/PostgreSQL; a database server replaced or removed, for apps that read theirs elsewhere), resource and soft disk limits, disk usage (server, apps, databases), cipi.yml (plan, apply, auto-apply after deploy; cipi-<env>.yml per environment), SSL (HTTP-01 or Cloudflare DNS-01 / wildcard; the ACME CA and the trusted CAs of a private network, read-only here), Meilisearch, deploy audit, monitor, the firewall (UFW, fail2ban, CrowdSec — read-only here), the nginx page cache of an app (on disk or in memory), the WordPress object cache of an app (read-only here), the PHP of an Octane app, Valkey per app (read-only here), jobs, logs, and server status. With Cipi 6: Shield per app (rate limits, IP rules, blocked paths, bots) and its WAF, the Security Scanner (scans without the pentest profile, reports, the register of issues, errors from the logs), balancers (shown, changed, a backend drained for a deploy), the Optimizer (rules shown, previewed on a page, applied), traffic and analytics per app, point-in-time recovery of a database (always into a new one), the slow query digest, WordPress updates with a snapshot and rollback, Docker services from presets, the mail service (its state, the checks of the server and of each domain\'s DNS, the queue, the delivery log — read-only here), the S3 storage (buckets shown and created, an app linked to one), the state of encryption at rest (read-only here). Requires mcp-access token ability only.')]
class CipiServer extends Server
{
    /**
     * Laravel MCP paginates tools/list (default 15). Cursor does not fetch further pages,
     * so expose all Cipi tools in a single list response. Keep it above the number of
     * tools below: at 80, with 92 of them, the last twelve were never listed (1.44.0).
     * 150 since 1.60.0 (AwsData was the 120th); 220 since 1.63.0 (Cipi 6: 176 tools).
     */
    public int $defaultPaginationLength = 220;

    public int $maxPaginationLength = 120;

    protected array $tools = [
        AppListTool::class,
        AppShowTool::class,
        AppStatusTool::class,
        AppSbomTool::class,
        AppArtisanTool::class,
        AppRunTool::class,
        AppRunCommandsTool::class,
        AppDeployConfigShowTool::class,
        AppDeployConfigUpdateTool::class,
        AppEnvShowTool::class,
        AppEnvUpdateTool::class,
        AppAuthJsonShowTool::class,
        AppAuthJsonCreateTool::class,
        AppAuthJsonUpdateTool::class,
        AppAuthJsonDeleteTool::class,
        AppCreateTool::class,
        AppCloneTool::class,
        AppEditTool::class,
        AppWebhookRecreateTool::class,
        AppDeleteTool::class,
        AppDeployTool::class,
        AppDeployRollbackTool::class,
        AppDeployUnlockTool::class,
        AppDeployKeyShowTool::class,
        AppDeployKeyRegenerateTool::class,
        AppSuspendTool::class,
        AppUnsuspendTool::class,
        AppFixPermissionsTool::class,
        AppLimitsShowTool::class,
        AppLimitsUpdateTool::class,
        AppJitShowTool::class,
        AppJitUpdateTool::class,
        AppBasicAuthStatusTool::class,
        AppBasicAuthEnableTool::class,
        AppBasicAuthDisableTool::class,
        AppYmlShowTool::class,
        AppYmlApplyTool::class,
        AppYmlAutoTool::class,
        AliasListTool::class,
        AliasAddTool::class,
        AliasRemoveTool::class,
        WwwStatusTool::class,
        WwwAddTool::class,
        WwwForceToRootTool::class,
        WwwForceFromRootTool::class,
        WwwClearTool::class,
        RedirectListTool::class,
        RedirectSetTool::class,
        RedirectToggleTool::class,
        RedirectUnsetTool::class,
        RedirectAddTool::class,
        RedirectRemoveTool::class,
        ProxyListTool::class,
        ProxyAddTool::class,
        ProxyRemoveTool::class,
        NodeRuntimesTool::class,
        NodeStatusTool::class,
        NodeRestartTool::class,
        RustStatusTool::class,
        GoStatusTool::class,
        NginxWildcardsTool::class,
        ServerDomainShowTool::class,
        AppWebhookShowTool::class,
        AppWebhookAutoTool::class,
        PreviewListTool::class,
        PreviewCreateTool::class,
        PreviewDeleteTool::class,
        DeployAuditTool::class,
        AuditLogTool::class,
        AwsStatusTool::class,
        AwsMailTool::class,
        AwsStorageTool::class,
        AwsDataTool::class,
        ServerlessTool::class,
        DeployStatusTool::class,
        SearchStatusTool::class,
        SearchEnableTool::class,
        SearchDisableTool::class,
        PackageListTool::class,
        MonitorListTool::class,
        MetricsOverviewTool::class,
        MetricsSeriesTool::class,
        MetricsUptimeTool::class,
        MetricsEventsTool::class,
        MetricsSettingsShowTool::class,
        MetricsSettingsUpdateTool::class,
        NotificationsShowTool::class,
        NotificationChannelSaveTool::class,
        NotificationChannelTestTool::class,
        NotificationChannelRemoveTool::class,
        NotificationTriggersUpdateTool::class,
        ZtStatusTool::class,
        FirewallStatusTool::class,
        DiskUsageTool::class,
        DiskDatabasesTool::class,
        DbEnginesTool::class,
        DbListTool::class,
        DbCreateTool::class,
        DbBackupTool::class,
        DbRestoreTool::class,
        DbPasswordTool::class,
        DbUninstallPlanTool::class,
        DbUninstallTool::class,
        SslInstallTool::class,
        SslForceTool::class,
        SslDnsListTool::class,
        SslCustomShowTool::class,
        SslCaShowTool::class,
        JobShowTool::class,
        AppLogsTool::class,
        ApiLogShowTool::class,
        ServerStatusTool::class,
        ServiceListTool::class,
        PhpListTool::class,
        PhpIniShowTool::class,
        PhpIniSetTool::class,
        PhpIniUnsetTool::class,
        FrankenPhpStatusTool::class,
        FrankenPhpUpgradeTool::class,
        OctanePhpShowTool::class,
        OctanePhpSwitchTool::class,
        PageCacheShowTool::class,
        PageCacheUpdateTool::class,
        PageCacheCookiesTool::class,
        PageCacheClearTool::class,
        PageCachePurgeTool::class,
        ObjectCacheShowTool::class,
        ValkeyListTool::class,
        IpWhitelistShowTool::class,
        AccessCommandsShowTool::class,
        // Cipi 6 (Cipi CLI ≥ 6.0.0): one operation of CipiOps each.
        ShieldListTool::class,
        ShieldShowTool::class,
        ShieldApplyTool::class,
        ShieldHardenTool::class,
        WafEventsTool::class,
        SecscanListTool::class,
        SecscanStatusTool::class,
        SecscanScanTool::class,
        SecscanIssuesTool::class,
        SecscanIssueMarkTool::class,
        SecscanReportTool::class,
        SecscanErrorsTool::class,
        BalancerListTool::class,
        BalancerShowTool::class,
        BalancerApplyTool::class,
        BalancerDrainTool::class,
        BalancerUndrainTool::class,
        BalancerStatsTool::class,
        OptimizerStatusTool::class,
        OptimizerShowTool::class,
        OptimizerApplyTool::class,
        OptimizerPreviewTool::class,
        TrafficListTool::class,
        TrafficShowTool::class,
        AnalyticsListTool::class,
        AnalyticsShowTool::class,
        DbPitrStatusTool::class,
        DbPitrRecoverTool::class,
        DbSlowlogDigestTool::class,
        MarketplaceListTool::class,
        MarketplaceInstallTool::class,
        WordpressListTool::class,
        WordpressStatusTool::class,
        WordpressUpdateTool::class,
        WordpressRollbackTool::class,
        DockerListTool::class,
        DockerAddTool::class,
        MailerStatusTool::class,
        MailerCheckTool::class,
        MailerDomainsTool::class,
        MailerDomainShowTool::class,
        MailerQueueTool::class,
        MailerLogTool::class,
        StorageStatusTool::class,
        StorageBucketsTool::class,
        StorageBucketCreateTool::class,
        StorageBucketShowTool::class,
        StorageLinkTool::class,
        EncryptionStatusTool::class,
    ];
}
