<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;

#[Description('Replace parts of an app\'s Shield at once: {rate, ip, block, bots, waf} — a part left out stays as it is. nginx -t before the reload; refused, nothing changes. (cipi shield apply, Cipi CLI ≥ 6.0.0; async job)')]
class ShieldApplyTool extends OpTool
{
    protected const OP = 'shield.apply';

    protected const INPUTS = [
        'app' => 'App name',
        'rules' => 'A JSON object as a string with any of: rate [{path, rate: "10r/m", method, burst}], ip [{path, allow: […], except: […]} or {deny: […]}], block ["/path"], bots {lists: ["ai","seo","scanners","empty"], custom: […]}, waf {mode: "off|detect|block", paranoia, …}. ShieldShow gives the current ones in the same shape.',
    ];

    protected const RENAME = [
        'app' => 'name',
    ];
}
