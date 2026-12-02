<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Services\CipiAppRunService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('List whitelisted binaries for AppRun / POST /api/apps/{name}/run. Non-interactive only (no nano, vim, less, bash, tinker, …). With `name`, also what is worth running in that app, by its type: WP-CLI for a WordPress app (wp …), the console for a Symfony one (php bin/console …), npm for a Node app, Composer and npm for a Laravel app.')]
class AppRunCommandsTool extends Tool
{
    public function __construct(
        protected CipiAppRunService $runner,
    ) {}

    public function handle(Request $request): Response
    {
        $list = implode(', ', $this->runner->allowedCommands());
        $text = "Allowed app run commands (non-interactive):\n{$list}\n\n"
            . "Excluded: editors (nano/vim), pagers (less/more), shells (bash/sh), REPLs (tinker), ssh/sudo, and interactive flags (tail -f, git -i, …).";

        $name = is_string($request->get('name')) ? trim($request->get('name')) : '';
        if ($name !== '') {
            try {
                $for = $this->runner->commandsFor($name);
            } catch (\Throwable $e) {
                return Response::text('Error: ' . $e->getMessage());
            }
            $text .= "\n\nSuggested for '{$name}' ({$for['type']}):\n" . implode("\n", $for['suggested']);
        }

        return Response::text($text);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('An app: adds the commands suggested for its type'),
        ];
    }
}
