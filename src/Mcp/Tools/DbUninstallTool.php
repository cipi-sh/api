<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Mcp\Support\McpArgValidator;
use CipiApi\Models\CipiJob;
use CipiApi\Services\CipiDbUninstallService;
use CipiApi\Services\CipiJobService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Replace or remove a database server (cipi db uninstall <server> --switch|--remove --yes). action switch: MariaDB ⇄ MySQL on port 3306, only on a server with no databases there (data is not converted). action remove: the server goes — a last dump of every database is kept (unless no_dump), the data directory is moved aside, the command-line client stays; for a machine whose apps read their database elsewhere (RDS). Apps whose .env still reads this server stop working: the removal is refused unless force is true. Read DbUninstallPlan and ask the person before calling. Dispatches an async job (db-uninstall); returns job_id for polling. Requires Cipi CLI ≥ 5.34.0.')]
class DbUninstallTool extends Tool
{
    public function __construct(
        protected CipiJobService $jobs,
        protected CipiDbUninstallService $uninstall,
    ) {}

    public function handle(Request $request): Response
    {
        [$engine, $error] = McpArgValidator::requiredString($request, 'engine');
        if ($error !== null) {
            return $error;
        }
        [$action, $error] = McpArgValidator::requiredString($request, 'action');
        if ($error !== null) {
            return $error;
        }
        foreach (['force', 'no_dump'] as $flag) {
            if ($request->get($flag) !== null && ! is_bool($request->get($flag))) {
                return Response::text("Error: {$flag} is true or false");
            }
        }
        $force = (bool) $request->get('force');
        $noDump = (bool) $request->get('no_dump');

        try {
            $ready = $this->uninstall->prepare($engine, $action, $force, $noDump);
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            return Response::text('Error: ' . $e->getMessage());
        }
        if (CipiJob::whereIn('type', ['db-uninstall', 'db-install'])->whereIn('status', ['pending', 'running'])->exists()) {
            return Response::text('Error: A database server is already being installed or uninstalled');
        }

        $params = ['engine' => $ready['plan']['engine'], 'server' => $ready['name'], 'action' => $action];
        if ($action === 'remove') {
            $params += ['force' => $force, 'no_dump' => $noDump];
        }
        $job = $this->jobs->dispatch('db-uninstall', $ready['command'], $params);

        return Response::text("Job dispatched: {$job->id} (status: pending). Poll JobShow with id {$job->id} for result.");
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'engine' => $schema->string()->description('mariadb, mysql or pgsql — mariadb also means whichever server runs on port 3306')->required(),
            'action' => $schema->string()->description('remove: no database server on that port afterwards. switch: the other server of port 3306 in its place (MariaDB ⇄ MySQL)')->required(),
            'force' => $schema->boolean()->description('With remove: go on although apps still read their database on this server (they stop working). Default false.'),
            'no_dump' => $schema->boolean()->description('With remove: no last dump of the databases (the data directory is kept all the same). Needed when the server does not answer. Default false.'),
        ];
    }
}
