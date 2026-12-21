<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;

#[Description('Scan an app now. quick: Cipi\'s own checks, read-only. standard adds Trivy, Gitleaks, Nuclei and, for WordPress, WPScan; deep adds Nikto and Semgrep. The pentest profile, which submits forms, is not given here: it is started by a person. (cipi secscan scan, Cipi CLI ≥ 6.0.0; async job)')]
class SecscanScanTool extends OpTool
{
    protected const OP = 'secscan.scan';

    protected const INPUTS = [
        'app' => 'App name',
        'profile' => 'quick (Cipi\'s own checks), standard or deep (with the engines)',
    ];

    protected const NARROW = [
        'profile' => ['quick', 'standard', 'deep'],
    ];

    protected const RENAME = [
        'app' => 'name',
    ];
}
