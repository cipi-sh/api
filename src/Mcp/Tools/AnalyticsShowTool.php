<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('An app\'s analytics for a period: requests, bandwidth, statuses, visitors (new, returning), countries, addresses, paths, referrers, browsers, systems, devices, a timeline — and the period before, to compare. (cipi analytics show, Cipi CLI ≥ 6.0.0)')]
#[IsReadOnly]
class AnalyticsShowTool extends OpTool
{
    protected const OP = 'analytics.show';

    protected const INPUTS = [
        'app' => 'App name',
        'range' => 'The period (default 7d): today, yesterday, 24h, 7d, 30d, 90d, 12m, 24m',
        'from' => 'First day, YYYY-MM-DD (with to, instead of range)',
        'to' => 'Last day, YYYY-MM-DD',
        'top' => 'How many rows in each list',
    ];

    protected const RENAME = [
        'app' => 'name',
    ];
}
