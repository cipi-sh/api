<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Mcp\Support\McpArgValidator;
use CipiApi\Services\CipiJobService;
use CipiApi\Services\CipiValidationService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Edit an app: PHP, branch, repository, primary domain, env label (Cipi 5.8.0+, e.g. staging), or Node fields (mode/build/start/output/health_path on Node apps; node_version also pins a Laravel app to a Node major, "default" follows the server again). Validates synchronously, dispatches async job. Returns job_id for polling.')]
class AppEditTool extends Tool
{
    public function __construct(
        protected CipiJobService $jobs,
        protected CipiValidationService $validator,
    ) {}

    public function handle(Request $request): Response
    {
        [$name, $error] = McpArgValidator::requiredString($request, 'name');
        if ($error !== null) {
            return $error;
        }

        if (! $this->validator->appExists($name)) {
            return Response::text("Error: App '{$name}' not found");
        }

        $params = $this->validator->filterUnchangedAppEditFields($name, array_filter([
            'php' => $request->get('php'),
            'branch' => $request->get('branch'),
            'repository' => $request->get('repository'),
            'domain' => $request->get('domain'),
            'env' => $request->get('env'),
        ], fn ($v) => $v !== null && $v !== ''));

        $nodeFields = array_filter([
            'node' => $request->get('node'),
            'node_version' => $request->get('node_version'),
            'build' => $request->get('build'),
            'start' => $request->get('start'),
            'output' => $request->get('output'),
            'health_path' => $request->get('health_path'),
        ], fn ($v) => is_string($v) && trim($v) !== '');
        $nodeFields = array_map(fn ($v) => trim($v), $nodeFields);

        // Cipi 5.26.0+: the directories shared beyond what the type shares ("" or "none" for
        // none) and bluegreen | recreate for an app with a server of its own.
        $extra = [];
        if ($request->get('shared_dirs') !== null) {
            $sharedNew = $this->validator->sharedDirsNormalize($request->get('shared_dirs'), $sharedErr);
            if ($sharedNew === null) {
                return Response::text("Error: {$sharedErr}");
            }
            if (! $this->validator->takesSharedDirs($name)) {
                return Response::text("Error: shared_dirs is for apps deployed in releases: Laravel, Symfony, WordPress, Laravel Rust, Laravel Go and Node (a custom app's folder is the app)");
            }
            if ($sharedNew !== implode(',', $this->validator->getSharedDirs($name))) {
                $extra['shared-dirs'] = $sharedNew === '' ? 'none' : $sharedNew;
            }
        }
        if (is_string($request->get('switch')) && trim($request->get('switch')) !== '') {
            $switchNew = $this->validator->switchNormalize($request->get('switch'));
            if ($switchNew === null) {
                return Response::text('Error: switch is bluegreen (the new release starts beside the one serving) or recreate (the one serving stops first)');
            }
            if (! $this->validator->hasOwnServer($name)) {
                return Response::text('Error: switch is for apps that run a server of their own: Node SSR, Laravel Rust, Laravel Go');
            }
            if ($switchNew !== $this->validator->getAppSwitch($name)) {
                $extra['switch'] = $switchNew;
            }
        }
        if ($extra !== [] && $this->validator->coreOlderThan('5.26.0')) {
            return Response::text('Error: shared_dirs and switch need Cipi 5.26.0+ on the server (cipi self-update)');
        }

        if (empty($params) && empty($nodeFields) && $extra === []) {
            return Response::text('Error: Nothing to change. Provide a different php, branch, repository, domain, env, shared_dirs, switch, or a Node field.');
        }
        if (isset($params['php'])) {
            if ($err = $this->validator->phpInstalledError($params['php'])) {
                return Response::text("Error: {$err}");
            }
        }
        if (isset($params['env'])) {
            if ($err = $this->validator->envError($params['env'])) {
                return Response::text("Error: {$err}");
            }
        }
        if (isset($params['domain'])) {
            if ($err = $this->validator->domainError($params['domain'])) {
                return Response::text("Error: {$err}");
            }
            $usedBy = $this->validator->domainUsedBy($params['domain'], $name);
            if ($usedBy) {
                return Response::text("Error: Domain '{$params['domain']}' is already used by app '{$usedBy}'");
            }
        }
        if (! empty($nodeFields)) {
            $isNodeApp = $this->validator->isNodeApp($name);
            foreach (['node', 'build', 'start', 'output', 'health_path'] as $nodeOnly) {
                if (isset($nodeFields[$nodeOnly]) && ! $isNodeApp) {
                    return Response::text("Error: '{$nodeOnly}' only applies to Node apps");
                }
            }
            foreach ([
                $this->validator->nodeModeError($nodeFields['node'] ?? null),
                $this->validator->nodeVersionError($nodeFields['node_version'] ?? null, ! $isNodeApp),
                $this->validator->nodeCommandError($nodeFields['build'] ?? null, 'build command'),
                $this->validator->nodeCommandError($nodeFields['start'] ?? null, 'start command'),
                $this->validator->nodeOutputError($nodeFields['output'] ?? null),
                isset($nodeFields['health_path']) ? $this->validator->routePathError($nodeFields['health_path']) : null,
            ] as $err) {
                if ($err !== null) {
                    return Response::text("Error: {$err}");
                }
            }
        }

        $params += $nodeFields;
        $flagNames = [
            'node_version' => 'node-version',
            'health_path' => 'health-path',
        ];
        $args = ['app edit', escapeshellarg($name)];
        foreach ($params as $k => $v) {
            $args[] = '--' . ($flagNames[$k] ?? $k) . '=' . escapeshellarg((string) $v);
        }

        foreach ($extra as $k => $v) {
            $args[] = '--' . $k . '=' . escapeshellarg($v);
        }

        $job = $this->jobs->dispatch('app-edit', implode(' ', $args), ['app' => $name] + $params + $extra);
        return Response::text("Job dispatched: {$job->id} (status: pending). Poll JobShow with id {$job->id} for result.");
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('App name')->required(),
            'php' => $schema->string()->description('PHP version'),
            'branch' => $schema->string()->description('Branch'),
            'repository' => $schema->string()->description('Repository URL'),
            'domain' => $schema->string()->description('New primary domain (previous primary becomes an alias; promoting an existing alias works too). Requires Cipi 4.6.2+'),
            'env' => $schema->string()->description('Environment label (Cipi 5.8.0+): lowercase letters, digits, - and _, max 32 chars, e.g. production or staging. Cipi then reads cipi-<env>.yml before cipi.yml for the app.'),
            'node' => $schema->string()->description('Node app mode: spa, static or ssr (Node apps only, Cipi 5.4.0+)'),
            'node_version' => $schema->string()->description('Node major (22, 24, …). On a Laravel app this pins the app to that major; "default" follows the server default again'),
            'build' => $schema->string()->description('Node build command (Node apps only)'),
            'start' => $schema->string()->description('Start command for ssr Node apps'),
            'output' => $schema->string()->description('Build output directory for spa/static Node apps'),
            'health_path' => $schema->string()->description('Health path for ssr Node apps'),
            'shared_dirs' => $schema->string()->description('Cipi 5.26.0+: directories shared between releases beyond what the type shares, separated by commas (public/uploads,var/data); "none" for only what the type shares. Not for custom apps. Takes effect on the next deploy.'),
            'switch' => $schema->string()->description('Cipi 5.26.0+, apps with a server of their own (Node SSR, Laravel Rust, Laravel Go): bluegreen (the new release starts beside the one serving) or recreate (the serving release stops first; 502 for the seconds in between).'),
        ];
    }
}
