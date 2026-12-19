<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;

#[Description('Update core, plugins, themes or all — a snapshot of the database and the files first, a check that the site still answers after, and back by itself when it does not. (cipi wp update, Cipi CLI ≥ 6.0.0; async job)')]
class WordpressUpdateTool extends OpTool
{
    protected const OP = 'wp.update';

    protected const INPUTS = [
        'app' => 'App name',
        'what' => 'core, plugins, themes or all (default all)',
        'only' => 'Only these plugins or themes, by name',
        'no_snapshot' => 'Skip the snapshot (no way back): leave it false',
    ];

    protected const RENAME = [
        'app' => 'name',
    ];
}
