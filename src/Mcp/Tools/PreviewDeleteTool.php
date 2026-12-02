<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Mcp\Support\McpArgValidator;
use CipiApi\Services\CipiJobService;
use CipiApi\Services\CipiPreviewService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Delete a preview (cipi preview delete <preview> --yes): its host, certificate, database and files. Only what is a preview (PreviewList gives the names): an app is deleted with AppDelete. Returns job_id for polling. Requires Cipi CLI ≥ 5.24.0.')]
#[IsDestructive]
class PreviewDeleteTool extends Tool
{
    public function __construct(
        protected CipiPreviewService $previews,
        protected CipiJobService $jobs,
    ) {}

    public function handle(Request $request): Response
    {
        [$name, $error] = McpArgValidator::requiredString($request, 'name');
        if ($error !== null) {
            return $error;
        }

        try {
            $command = $this->previews->deleteCommand($name);
        } catch (\OutOfBoundsException|\InvalidArgumentException|\RuntimeException $e) {
            return Response::text('Error: ' . $e->getMessage());
        }

        $job = $this->jobs->dispatch('preview-delete', $command, ['preview' => $name]);

        return Response::text("Job dispatched: {$job->id} (status: pending). Poll JobShow with id {$job->id} for result.");
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('The name of the preview (PreviewList)')->required(),
        ];
    }
}
