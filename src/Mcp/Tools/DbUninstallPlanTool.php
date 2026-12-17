<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Mcp\Support\McpArgValidator;
use CipiApi\Services\CipiDbUninstallService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Laravel\Mcp\Server\Tool;

#[Description('What uninstalling a database server would do (cipi db uninstall <server> --plan --json), without changing anything: its databases, the apps whose .env still reads this server (apps_local — they stop working if it is removed) and those that read theirs elsewhere, whether it can be replaced with the other server of port 3306 (switch: MariaDB ⇄ MySQL, only with no databases on it), and for a removal whether force is needed and which engine is the default afterwards (null: no database server left on the machine). Read it before DbUninstall. Requires Cipi CLI ≥ 5.34.0.')]
#[IsReadOnly]
class DbUninstallPlanTool extends Tool
{
    public function __construct(
        protected CipiDbUninstallService $uninstall,
    ) {}

    public function handle(Request $request): Response
    {
        [$engine, $error] = McpArgValidator::requiredString($request, 'engine');
        if ($error !== null) {
            return $error;
        }

        try {
            return Response::text(json_encode($this->uninstall->plan($engine), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            return Response::text('Error: ' . $e->getMessage());
        }
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'engine' => $schema->string()->description('mariadb, mysql or pgsql — mariadb also means whichever server runs on port 3306')->required(),
        ];
    }
}
