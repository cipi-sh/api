<?php

use CipiApi\Mcp\Servers\CipiServer;
use Laravel\Mcp\Facades\Mcp;

Mcp::web('/mcp', CipiServer::class)
    ->middleware(['cipi.audit', 'cipi.ip', 'auth:sanctum', 'ability:mcp-access']);
