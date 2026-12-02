<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Services\CipiPreviewService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Previews of a branch (cipi preview list --json): each one an app of its own under the server\'s domain — <app>-<branch>-<random>.<domain>, with its database and certificate — made like the app it comes from on another branch, and removed when the branch is deleted from the repository. With `name`, the previews of that app. A preview is an app: every other tool works on it by its `name`. Requires Cipi CLI ≥ 5.24.0.')]
#[IsReadOnly]
class PreviewListTool extends Tool
{
    public function __construct(
        protected CipiPreviewService $previews,
    ) {}

    public function handle(Request $request): Response
    {
        $app = is_string($request->get('name')) && trim($request->get('name')) !== '' ? trim($request->get('name')) : null;

        try {
            return Response::text(json_encode($this->previews->list($app), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } catch (\OutOfBoundsException|\RuntimeException $e) {
            return Response::text('Error: ' . $e->getMessage());
        }
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Only the previews of this app'),
        ];
    }
}
