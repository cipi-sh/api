<?php

namespace CipiApi\Mcp\Tools;

use Laravel\Mcp\Server\Attributes\Description;

#[Description('A database as it was at a moment, into a new database beside it: the one in use is never touched. The job\'s output has the new database\'s name, user and password. (cipi db pitr recover, Cipi CLI ≥ 6.0.0; async job)')]
class DbPitrRecoverTool extends OpTool
{
    protected const OP = 'pitr.recover';

    protected const INPUTS = [
        'database' => 'The database\'s name',
        'to' => 'The moment, on the server\'s clock: YYYY-MM-DD HH:MM:SS',
        'ago' => 'How long ago: 15m, 2h, 1d (instead of to)',
        'as' => 'The new database\'s name (default <database>_at_<moment>)',
        'skip_refused' => 'Go past statements that name another database outright instead of stopping at the first',
    ];

    protected const RENAME = [
        'database' => 'name',
    ];
}
