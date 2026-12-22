<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Services\CipiPanelAccessService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Laravel\Mcp\Server\Tool;

#[Description('Whether the panel may run the commands that give access to the server: SSH keys, apps sent to another server, a mesh network, backup destinations (same as GET /api/access-commands). Changed on the server only: sudo cipi api access-commands on|off. Requires Cipi CLI ≥ 6.1.0.')]
#[IsReadOnly]
class AccessCommandsShowTool extends Tool
{
    public function __construct(
        protected CipiPanelAccessService $access,
    ) {}

    public function handle(Request $request): Response
    {
        return Response::text(json_encode($this->access->state(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}');
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
