<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;

#[Description('Check the rules, compile them and give them to nginx. With rules: they are written to the app\'s optimizer.json first. Without: the file as it is. A rule that is refused changes nothing. (cipi optimizer apply, Cipi CLI ≥ 6.0.0; async job)')]
class OptimizerApplyTool extends OpTool
{
    protected const OP = 'optimizer.apply';

    protected const INPUTS = [
        'app' => 'App name',
        'rules' => 'The whole optimizer.json as a string: {rules, redirects, translations, performance} — rules is the list of page rules ({id, match, set, select…}). Left out: the file in the app\'s home is applied as it is. OptimizerShow gives the rules applied now; OptimizerPreview tries rules on a page first.',
    ];

    protected const RENAME = [
        'app' => 'name',
    ];
}
