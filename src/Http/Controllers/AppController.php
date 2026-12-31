<?php

namespace CipiApi\Http\Controllers;

use CipiApi\Models\CipiJob;
use CipiApi\Services\CipiAppCloneService;
use CipiApi\Services\CipiJobService;
use CipiApi\Services\CipiValidationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;

class AppController extends Controller
{
    public function __construct(
        protected CipiJobService $jobs,
        protected CipiValidationService $validator,
    ) {}

    public function list(): JsonResponse
    {
        $apps = $this->validator->getApps();
        $data = [];
        foreach ($apps as $name => $app) {
            $data[] = [
                'app' => $name,
                'domain' => $app['domain'] ?? '',
                'php' => $app['php'] ?? '',
                'branch' => $app['branch'] ?? '',
                'repository' => $app['repository'] ?? '',
                'env' => $this->validator->getAppEnv($name),
                'aliases' => $app['aliases'] ?? [],
                'type' => $this->validator->getAppType($name),
                'custom' => $this->validator->isCustomApp($name),
                'docroot' => $app['docroot'] ?? null,
                'engine' => $this->validator->getAppEngine($name),
                'octane' => $this->validator->getAppOctane($name),
                'octane_port' => $this->validator->getAppOctanePort($name),
                'node' => $this->validator->isNodeApp($name),
                // wordpress | symfony | laravel-rust (Cipi CLI ≥ 5.23.0), null for Laravel, custom and Node apps
                'framework' => $this->validator->getAppFramework($name),
                'node_mode' => $this->validator->getNodeMode($name),
                'node_version' => $this->validator->getNodeVersion($name),
                'www_redirect' => $this->validator->getWwwRedirect($name),
                'redirect' => $this->validator->getAppRedirect($name),
                'redirects' => $this->validator->getAppRedirects($name),
                'proxies' => $this->validator->getAppProxies($name),
                'force_https' => $this->validator->isForceHttps($name),
                'suspended' => $this->validator->isSuspended($name),
                'basic_auth' => $this->validator->isBasicAuthEnabled($name),
                // Databases linked with `cipi db link` / `db create --app=` (Cipi CLI ≥ 5.9.0).
                'databases' => is_array($app['databases'] ?? null) ? array_values($app['databases']) : [],
                // Cipi CLI ≥ 5.24.0. kind: laravel | wordpress | symfony | laravel-rust | node | custom;
                // preview_of: the app this one is the preview of; public_repository: somebody else's
                // public repository (no webhook, deploys by hand); webhook_auto: a push deploys by itself.
                'kind' => $this->validator->getAppKind($name),
                'preview_of' => $this->validator->getPreviewOf($name),
                'public_repository' => $this->validator->isPublicRepository($name),
                'webhook_auto' => $this->validator->isWebhookAuto($name),
                // Cipi CLI ≥ 5.26.0. shared_dirs: directories shared between releases beyond what
                // the type shares; switch: bluegreen | recreate for an app with a server of its own.
                'shared_dirs' => $this->validator->getSharedDirs($name),
                'switch' => $this->validator->getAppSwitch($name),
                // Cipi CLI ≥ 6.3.0: sqlite | external for an app whose database is not this server's.
                'db_at' => $this->validator->getDbAt($name),
                'marketplace' => $this->validator->getMarketplace($name),
                'created_at' => $app['created_at'] ?? '',
            ];
        }
        return response()->json(['data' => $data], 200);
    }

    public function show(string $name): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }
        $apps = $this->validator->getApps();
        $app = $apps[$name];
        $app['app'] = $name;
        $app['type'] = $this->validator->getAppType($name);
        $app['custom'] = $this->validator->isCustomApp($name);
        $app['env'] = $this->validator->getAppEnv($name);
        $app['suspended'] = $this->validator->isSuspended($name);
        $app['basic_auth'] = $this->validator->isBasicAuthEnabled($name);
        $app['engine'] = $this->validator->getAppEngine($name);
        $app['octane'] = $this->validator->getAppOctane($name);
        $app['octane_port'] = $this->validator->getAppOctanePort($name);
        $app['node'] = $this->validator->isNodeApp($name);
        $app['framework'] = $this->validator->getAppFramework($name);
        $app['node_mode'] = $this->validator->getNodeMode($name);
        $app['node_version'] = $this->validator->getNodeVersion($name);
        $app['www_redirect'] = $this->validator->getWwwRedirect($name);
        $app['redirect'] = $this->validator->getAppRedirect($name);
        $app['redirects'] = $this->validator->getAppRedirects($name);
        $app['proxies'] = $this->validator->getAppProxies($name);
        $app['force_https'] = $this->validator->isForceHttps($name);
        $app['kind'] = $this->validator->getAppKind($name);
        $app['preview_of'] = $this->validator->getPreviewOf($name);
        $app['public_repository'] = $this->validator->isPublicRepository($name);
        $app['webhook_auto'] = $this->validator->isWebhookAuto($name);
        $app['shared_dirs'] = $this->validator->getSharedDirs($name);
        $app['switch'] = $this->validator->getAppSwitch($name);
        $app['db_at'] = $this->validator->getDbAt($name);
        $app['marketplace'] = $this->validator->getMarketplace($name);
        return response()->json(['data' => $app], 200);
    }

    public function create(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user' => 'required|string',
            'domain' => 'required|string',
            'repository' => [
                Rule::requiredIf(fn () => ! $request->boolean('custom')),
                'nullable',
                'string',
            ],
            'branch' => 'nullable|string|max:64',
            'php' => 'nullable|string',
            'custom' => 'nullable|boolean',
            'docroot' => 'nullable|string|max:128',
            'engine' => 'nullable|string',
            // A database made with a custom or a Node app, and linked to it (Cipi CLI ≥ 5.18.0)
            'db' => 'nullable|string|max:64',
            'octane' => 'nullable',
            // Node frontend apps (Cipi CLI ≥ 5.4.0)
            'node' => 'nullable|string|max:16',
            'framework' => 'nullable|string|max:32',
            'node_version' => 'nullable|string|max:8',
            'build' => 'nullable|string|max:256',
            'start' => 'nullable|string|max:256',
            'output' => 'nullable|string|max:128',
            'health_path' => 'nullable|string|max:128',
            // Laravel asset build run inside every deploy (Cipi CLI ≥ 5.6.0)
            'node_build' => 'nullable|string|max:200',
            // Environment label, production when omitted (Cipi CLI ≥ 5.8.0)
            'env' => 'nullable|string|max:32',
            // WordPress, Symfony and Laravel Rust apps (Cipi CLI ≥ 5.23.0): `framework` names the type.
            // no_db: no database with the app; queue / scheduler: a Laravel Rust app's, on unless false;
            // ssr: its Inertia server-side rendering. Symfony: worker (true, or Messenger transports:
            // "async" or "high,async") and scheduler (true: the Scheduler's transport) — off unless sent.
            'no_db' => 'nullable|boolean',
            // The app's database when it is not one of this server's (Cipi CLI ≥ 6.3.0): sqlite,
            // or the address and the login of one elsewhere. The password goes to Cipi on
            // standard input: it is in no command line, in no log and not in the job.
            'sqlite' => 'nullable|boolean',
            'db_host' => 'nullable|string|max:260',
            'db_port' => 'nullable|integer|between:1,65535',
            'db_name' => 'nullable|string|max:64',
            'db_user' => 'nullable|string|max:128',
            'db_password' => 'nullable|string|max:256',
            'db_ssl' => 'nullable|boolean',
            'db_check' => 'nullable|boolean',
            'queue' => 'nullable|boolean',
            'scheduler' => 'nullable|boolean',
            'ssr' => 'nullable|boolean',
            'worker' => 'nullable',
            // A Laravel Go app's main package when it is not the repository's root: ./cmd/server (Cipi CLI ≥ 5.25.0)
            'go_main' => 'nullable|string|max:130',
            // A public repository that is not yours (Cipi CLI ≥ 5.24.0): read over https, no deploy
            // key and no webhook on it — nobody but its owner can add one — so it deploys by hand.
            'public' => 'nullable|boolean',
            // Cipi CLI ≥ 5.26.0. shared_dirs: directories the app writes to while it runs, kept in
            // shared/ and linked into every release, beyond what the type shares (storage/ for
            // Laravel, var/log and var/sessions for Symfony, the uploads for WordPress): a list or
            // "public/uploads,var/data". switch: how a deploy of an app with a server of its own
            // (Node SSR, Laravel Rust, Laravel Go) moves to the new release — bluegreen, the default,
            // or recreate: the serving release stops first, for an app that cannot run twice.
            'shared_dirs' => 'nullable',
            'switch' => 'nullable|string|max:16',
        ]);
        $sharedDirs = null;
        if ($request->input('shared_dirs') !== null) {
            $sharedDirs = $this->validator->sharedDirsNormalize($request->input('shared_dirs'), $sharedErr);
            if ($sharedDirs === null) {
                return response()->json(['error' => $sharedErr], 422);
            }
        }
        $switch = null;
        if (trim((string) ($validated['switch'] ?? '')) !== '') {
            $switch = $this->validator->switchNormalize($validated['switch']);
            if ($switch === null) {
                return response()->json(['error' => "'switch' is bluegreen (the new release starts beside the one serving) or recreate (the one serving stops first)"], 422);
            }
        }
        unset($validated['shared_dirs'], $validated['switch']);
        if (($sharedDirs !== null && $sharedDirs !== '') || $switch === 'recreate') {
            if ($this->validator->coreOlderThan('5.26.0')) {
                return response()->json(['error' => "'shared_dirs' and 'switch' need Cipi 5.26.0+ on the server (cipi self-update)"], 503);
            }
        }
        $publicRepo = $request->boolean('public');
        unset($validated['public']);
        if ($publicRepo && trim((string) ($validated['repository'] ?? '')) === '') {
            return response()->json(['error' => "'public' is for an app with a repository"], 422);
        }
        if ($publicRepo && $this->validator->coreOlderThan('5.24.0')) {
            return response()->json(['error' => 'A public repository that is not yours needs Cipi 5.24.0+ on the server (cipi self-update)'], 503);
        }
        $framework = isset($validated['framework']) ? trim((string) $validated['framework']) : '';
        $phpFw = $this->validator->phpFramework($framework);
        $isCompiled = $this->validator->isCompiledFramework($framework);
        $noDb = $request->boolean('no_db');
        $rustQueue = array_key_exists('queue', $validated) && $validated['queue'] !== null ? $request->boolean('queue') : null;
        $rustScheduler = array_key_exists('scheduler', $validated) && $validated['scheduler'] !== null ? $request->boolean('scheduler') : null;
        $ssr = $request->boolean('ssr');
        // true → the async transport of Symfony's recipe; a string → the transports it names.
        $worker = $validated['worker'] ?? null;
        if (is_bool($worker) || in_array($worker, [1, 0, '1', '0', 'true', 'false'], true)) {
            $worker = filter_var($worker, FILTER_VALIDATE_BOOLEAN) ? 'async' : null;
        } elseif (is_string($worker)) {
            $worker = trim($worker) !== '' ? trim($worker) : null;
        } elseif ($worker !== null) {
            return response()->json(['error' => "'worker' is true or a list of Messenger transports, e.g. \"async\" or \"high,async\""], 422);
        }
        unset($validated['no_db'], $validated['queue'], $validated['scheduler'], $validated['ssr'], $validated['worker']);

        if (isset($validated['repository'])) {
            $validated['repository'] = trim((string) $validated['repository']);
            if ($validated['repository'] === '') {
                $validated['repository'] = null;
            }
        }
        if (array_key_exists('env', $validated)) {
            $validated['env'] = trim((string) $validated['env']);
            if ($validated['env'] === '') {
                unset($validated['env']);
            }
        }
        if ($request->boolean('custom') && empty($validated['repository'])) {
            unset($validated['branch']);
        }

        if ($err = $this->validator->usernameError($validated['user'])) {
            return response()->json(['error' => $err], 422);
        }
        if ($err = $this->validator->domainError($validated['domain'])) {
            return response()->json(['error' => $err], 422);
        }
        if ($err = $this->validator->phpInstalledError($validated['php'] ?? null)) {
            return response()->json(['error' => $err], 422);
        }
        if ($err = $this->validator->engineError($validated['engine'] ?? null)) {
            return response()->json(['error' => $err], 422);
        }
        if ($err = $this->validator->octaneError($validated['octane'] ?? null)) {
            return response()->json(['error' => $err], 422);
        }
        if ($err = $this->validator->envError($validated['env'] ?? null)) {
            return response()->json(['error' => $err], 422);
        }
        if (! empty($validated['engine'])) {
            $validated['engine'] = $this->validator->normalizeEngine($validated['engine']);
        }
        $elsewhere = $this->validator->databaseElsewhere(
            ['no_db' => $noDb] + $validated,
            $phpFw ?? ($isCompiled ? $framework : ($request->boolean('custom') ? 'custom' : ($request->filled('node') || $framework !== '' ? 'node' : 'laravel'))),
        );
        $validated = array_diff_key($validated, array_flip(CipiValidationService::DB_ELSEWHERE_FIELDS));
        if ($elsewhere['error'] !== null) {
            return response()->json(['error' => $elsewhere['error']], str_contains($elsewhere['error'], 'needs Cipi') ? 503 : 422);
        }
        $octane = $this->validator->normalizeOctane($validated['octane'] ?? null);
        unset($validated['octane']);
        // `db`: a new database for a custom or a Node app, on `engine` or the server's default.
        // A `framework` that is WordPress or Symfony is a PHP app, not a Node one.
        $isNodeRequest = $request->filled('node') || ($request->filled('framework') && $phpFw === null);
        $validated['db'] = isset($validated['db']) ? trim((string) $validated['db']) : '';
        $withDb = $validated['db'] !== '';
        if (! $withDb) {
            unset($validated['db']);
        } elseif ($err = $this->validator->appDbError($validated['db'], $phpFw ?? ($isNodeRequest ? 'node' : ($request->boolean('custom') ? 'custom' : 'laravel')))) {
            return response()->json(['error' => $err], str_contains($err, 'needs Cipi') ? 503 : 422);
        }
        // WordPress, Symfony, Laravel Rust: what the type takes, as `cipi app create` checks it.
        if ($phpFw !== null || $isCompiled) {
            $err = $this->validator->frameworkAppError([
                'custom' => $request->boolean('custom'), 'octane' => $octane, 'framework' => $framework,
                'no_db' => $noDb, 'queue' => $rustQueue, 'scheduler' => $rustScheduler, 'ssr' => $ssr, 'worker' => $worker,
            ] + $validated);
            if ($err !== null) {
                return response()->json(['error' => $err], str_contains($err, 'needs Cipi') ? 503 : 422);
            }
        } else {
            if ($rustQueue !== null || $rustScheduler !== null || $ssr) {
                return response()->json(['error' => "'queue', 'scheduler' and 'ssr' are for Laravel Rust and Laravel Go apps (framework: laravel-rust, laravel-go); a Symfony app takes 'worker' and 'scheduler'"], 422);
            }
            if (! empty($validated['go_main'])) {
                return response()->json(['error' => "'go_main' is for Laravel Go apps (framework: laravel-go)"], 422);
            }
            if ($worker !== null) {
                return response()->json(['error' => "'worker' is for Symfony apps (framework: symfony)"], 422);
            }
            if ($noDb && ! $isNodeRequest && ! $request->boolean('custom')) {
                return response()->json(['error' => "'no_db' is for apps that take 'db': a Laravel app is created with its own database"], 422);
            }
            if ($noDb && $withDb) {
                return response()->json(['error' => "'db' and 'no_db' exclude each other"], 422);
            }
        }
        if ($request->boolean('custom')) {
            // The engine of a custom app is the one of its database, when it is created with one.
            if (! $withDb) {
                unset($validated['engine']);
            }
            if ($octane !== null) {
                return response()->json(['error' => 'Octane is only available for Laravel apps (not custom)'], 422);
            }
        }
        if (! empty($validated['docroot']) && ! preg_match('/^[a-zA-Z0-9_\-\/]+$/', $validated['docroot'])) {
            return response()->json(['error' => 'Invalid docroot format. Use alphanumeric characters, dashes, underscores, and slashes only.'], 422);
        }

        // Node frontend apps (Cipi CLI ≥ 5.4.0): --node=spa|static|ssr and/or --framework=…
        // A Laravel Rust app is one of them (ssr, framework laravel-rust); WordPress and Symfony are not.
        $isNode = $request->filled('node') || ($request->filled('framework') && $phpFw === null);
        if (! empty($validated['node_build'])) {
            if ($isNode || $request->boolean('custom')) {
                return response()->json(['error' => "'node_build' is for Laravel apps (Node apps take 'build'; custom apps have no build step)"], 422);
            }
            if ($err = $this->validator->nodeBuildError($validated['node_build'])) {
                return response()->json(['error' => $err], 422);
            }
        }
        if ($isNode) {
            if ($request->boolean('custom') || $octane !== null) {
                return response()->json(['error' => 'A Node app cannot be combined with custom or octane'], 422);
            }
            // A Laravel Rust app has a database unless no_db says otherwise: engine alone is fine.
            if (! empty($validated['engine']) && ! $withDb && ! $isCompiled) {
                return response()->json(['error' => "'engine' names the engine of a database: send 'db' with it to create one with the Node app (Cipi 5.18.0+), or create one with the database API after creation."], 422);
            }
            if (! empty($validated['php'])) {
                return response()->json(['error' => 'PHP version does not apply to Node apps'], 422);
            }
            if ($err = $this->validator->nodeModeError($validated['node'] ?? null)) {
                return response()->json(['error' => $err], 422);
            }
            if (! $isCompiled && ($err = $this->validator->nodeFrameworkError($validated['framework'] ?? null))) {
                return response()->json(['error' => $err], 422);
            }
            if ($err = $this->validator->nodeVersionError($validated['node_version'] ?? null)) {
                return response()->json(['error' => $err], 422);
            }
            if ($err = $this->validator->nodeCommandError($validated['build'] ?? null, 'build command')) {
                return response()->json(['error' => $err], 422);
            }
            if ($err = $this->validator->nodeCommandError($validated['start'] ?? null, 'start command')) {
                return response()->json(['error' => $err], 422);
            }
            if ($err = $this->validator->nodeOutputError($validated['output'] ?? null)) {
                return response()->json(['error' => $err], 422);
            }
            if (! empty($validated['health_path']) && ($err = $this->validator->routePathError($validated['health_path']))) {
                return response()->json(['error' => $err], 422);
            }
        } else {
            foreach (['node_version', 'build', 'start', 'output', 'health_path'] as $nodeOnly) {
                if (! empty($validated[$nodeOnly])) {
                    return response()->json(['error' => "'{$nodeOnly}' requires a Node app (set 'node' or 'framework')"], 422);
                }
            }
        }
        // shared_dirs: every app deployed in releases — not a custom one, whose folder is the app.
        if ($sharedDirs !== null && $sharedDirs !== '' && $request->boolean('custom') && $phpFw === null) {
            return response()->json(['error' => "'shared_dirs' is for apps deployed in releases: Laravel, Symfony, WordPress, Laravel Rust, Laravel Go and Node (a custom app's folder is the app)"], 422);
        }
        // switch: only an app with a server of its own has a release to stop.
        if ($switch !== null && ! ($isCompiled || ($isNode && trim((string) ($validated['node'] ?? '')) === 'ssr'))) {
            return response()->json(['error' => "'switch' is for apps that run a server of their own: node ssr, Laravel Rust, Laravel Go"], 422);
        }
        if ($this->validator->appExists($validated['user'])) {
            return response()->json(['error' => "App '{$validated['user']}' already exists"], 409);
        }
        $usedBy = $this->validator->domainUsedBy($validated['domain']);
        if ($usedBy) {
            return response()->json(['error' => "Domain '{$validated['domain']}' is already used by app '{$usedBy}'"], 409);
        }
        if ($this->hasPendingAppCreate($validated['user'])) {
            return response()->json(['error' => "App '{$validated['user']}' is already being created"], 409);
        }

        $isCustom = ! empty($validated['custom']);

        $args = ['app create'];
        if ($isCustom) {
            $args[] = '--custom';
        }
        if ($octane !== null) {
            $args[] = '--octane=' . escapeshellarg($octane);
            $validated['octane'] = $octane;
        }
        if ($noDb) {
            $args[] = '--no-db';
            $validated['no_db'] = true;
        }
        if ($publicRepo) {
            $args[] = '--public';
            $validated['public'] = true;
        }
        if ($isCompiled && $rustQueue === false) {
            $args[] = '--no-queue';
        }
        if ($isCompiled && $rustScheduler === false) {
            $args[] = '--no-scheduler';
        }
        if ($isCompiled) {
            $validated['queue'] = $rustQueue ?? true;
            $validated['scheduler'] = $rustScheduler ?? true;
            if ($ssr) {
                $args[] = '--ssr';
                $validated['ssr'] = true;
            }
        }
        if ($phpFw === 'symfony') {
            if ($worker !== null) {
                $args[] = '--worker=' . escapeshellarg($worker);
                $validated['worker'] = $worker;
            }
            if ($rustScheduler === true) {
                $args[] = '--scheduler';
                $validated['scheduler'] = true;
            }
        }
        if ($sharedDirs !== null && $sharedDirs !== '') {
            $args[] = '--shared-dirs=' . escapeshellarg($sharedDirs);
            $validated['shared_dirs'] = explode(',', $sharedDirs);
        }
        // bluegreen is what every app with a server of its own does: no flag for it.
        if ($switch === 'recreate') {
            $args[] = '--switch=recreate';
            $validated['switch'] = 'recreate';
        }
        // API field → CLI flag (kebab-case where they differ).
        $flagNames = [
            'node_version' => 'node-version',
            'health_path' => 'health-path',
            'node_build' => 'node-build',
            'go_main' => 'go-main',
        ];
        foreach ($validated as $k => $v) {
            if (in_array($k, ['custom', 'octane', 'no_db', 'queue', 'scheduler', 'ssr', 'worker', 'public', 'shared_dirs', 'switch'], true)) {
                continue;
            }
            if ($v !== null && $v !== '') {
                $args[] = '--' . ($flagNames[$k] ?? $k) . '=' . escapeshellarg((string) $v);
            }
        }

        $job = $this->jobs->dispatch('app-create', implode(' ', array_merge($args, $elsewhere['flags'])), $validated + $elsewhere['params'], $elsewhere['secret']);
        return response()->json(['job_id' => $job->id, 'status' => 'pending'], 202);
    }

    public function edit(Request $request, string $name): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }

        $validated = $request->validate([
            'php' => 'nullable|string',
            'branch' => 'nullable|string|max:64',
            'repository' => 'nullable|string',
            'domain' => 'nullable|string',
            // Environment label (Cipi CLI ≥ 5.8.0)
            'env' => 'nullable|string|max:32',
            // Node fields (Cipi CLI ≥ 5.4.0): Node apps, plus node_version to pin a Laravel app
            'node' => 'nullable|string|max:16',
            'node_version' => 'nullable|string|max:8',
            'build' => 'nullable|string|max:256',
            'start' => 'nullable|string|max:256',
            'output' => 'nullable|string|max:128',
            'health_path' => 'nullable|string|max:128',
            // A Laravel Rust app's queue worker, scheduler and Inertia SSR (Cipi CLI ≥ 5.23.0)
            'queue' => 'nullable|boolean',
            'scheduler' => 'nullable|boolean',
            'ssr' => 'nullable|boolean',
            // A Laravel Go app's main package: ./cmd/server, or . for the repository's root (Cipi CLI ≥ 5.25.0)
            'go_main' => 'nullable|string|max:130',
            // true: the repository (the one sent, or the app's) is somebody else's public one — read
            // over https, no key and no webhook; false: it is yours again (Cipi CLI ≥ 5.24.0).
            'public' => 'nullable|boolean',
            // Cipi CLI ≥ 5.26.0: the directories shared beyond what the type shares ([] or "" for
            // none), and bluegreen | recreate for an app with a server of its own. On the next deploy.
            'shared_dirs' => 'nullable',
            'switch' => 'nullable|string|max:16',
        ]);
        $sharedFlag = null;
        // Sent as null: not sent. [] or "": only what the type shares.
        if ($request->input('shared_dirs') !== null) {
            $sharedNew = $this->validator->sharedDirsNormalize($request->input('shared_dirs'), $sharedErr);
            if ($sharedNew === null) {
                return response()->json(['error' => $sharedErr], 422);
            }
            if (! $this->validator->takesSharedDirs($name)) {
                return response()->json(['error' => "'shared_dirs' is for apps deployed in releases: Laravel, Symfony, WordPress, Laravel Rust, Laravel Go and Node (a custom app's folder is the app)"], 422);
            }
            if ($sharedNew !== implode(',', $this->validator->getSharedDirs($name))) {
                $sharedFlag = $sharedNew === '' ? 'none' : $sharedNew;
            }
        }
        $switchFlag = null;
        if (trim((string) ($validated['switch'] ?? '')) !== '') {
            $switchNew = $this->validator->switchNormalize($validated['switch']);
            if ($switchNew === null) {
                return response()->json(['error' => "'switch' is bluegreen (the new release starts beside the one serving) or recreate (the one serving stops first)"], 422);
            }
            if (! $this->validator->hasOwnServer($name)) {
                return response()->json(['error' => "'switch' is for apps that run a server of their own: Node SSR, Laravel Rust, Laravel Go"], 422);
            }
            if ($switchNew !== $this->validator->getAppSwitch($name)) {
                $switchFlag = $switchNew;
            }
        }
        unset($validated['shared_dirs'], $validated['switch']);
        if (($sharedFlag !== null || $switchFlag !== null) && $this->validator->coreOlderThan('5.26.0')) {
            return response()->json(['error' => "'shared_dirs' and 'switch' need Cipi 5.26.0+ on the server (cipi self-update)"], 503);
        }
        $publicFlag = null;
        if (array_key_exists('public', $validated) && $validated['public'] !== null) {
            $wanted = $request->boolean('public');
            if ($wanted !== $this->validator->isPublicRepository($name) || ($wanted && isset($validated['repository']))) {
                $publicFlag = $wanted ? '--public' : '--no-public';
            }
            if ($publicFlag !== null && $this->validator->coreOlderThan('5.24.0')) {
                return response()->json(['error' => 'A public repository that is not yours needs Cipi 5.24.0+ on the server (cipi self-update)'], 503);
            }
        }
        unset($validated['public']);
        $rustFields = [];
        foreach (['queue', 'scheduler', 'ssr'] as $key) {
            if (array_key_exists($key, $validated) && $validated[$key] !== null) {
                $rustFields[$key] = $request->boolean($key) ? 'on' : 'off';
            }
            unset($validated[$key]);
        }
        if (! empty($rustFields) && ! $this->validator->isCompiledApp($name)) {
            return response()->json(['error' => "'queue', 'scheduler' and 'ssr' only apply to Laravel Rust and Laravel Go apps"], 422);
        }
        // The main package of a Laravel Go app: sent as --go-main, with the other fields of its kind.
        if (array_key_exists('go_main', $validated) && $validated['go_main'] !== null && $validated['go_main'] !== '') {
            if (! $this->validator->isGoApp($name)) {
                return response()->json(['error' => "'go_main' only applies to Laravel Go apps"], 422);
            }
            if ($err = $this->validator->goMainError($validated['go_main'])) {
                return response()->json(['error' => $err], 422);
            }
            $rustFields['go-main'] = $validated['go_main'];
        }
        unset($validated['go_main']);

        $nodeFields = [];
        foreach (['node', 'node_version', 'build', 'start', 'output', 'health_path'] as $key) {
            $value = $validated[$key] ?? null;
            unset($validated[$key]);
            if (is_string($value) && trim($value) !== '') {
                $nodeFields[$key] = trim($value);
            }
        }

        $filtered = $this->validator->filterUnchangedAppEditFields($name, $validated);
        if (empty($filtered) && empty($nodeFields) && empty($rustFields) && $publicFlag === null && $sharedFlag === null && $switchFlag === null) {
            return response()->json(['error' => 'Nothing to change. Provide a different php, branch, repository, domain, env, public, shared_dirs, switch, or a Node field.'], 422);
        }

        if (isset($filtered['php'])) {
            if ($err = $this->validator->phpInstalledError($filtered['php'])) {
                return response()->json(['error' => $err], 422);
            }
        }
        if (isset($filtered['env'])) {
            if ($err = $this->validator->envError($filtered['env'])) {
                return response()->json(['error' => $err], 422);
            }
        }
        if (isset($filtered['domain'])) {
            if ($err = $this->validator->domainError($filtered['domain'])) {
                return response()->json(['error' => $err], 422);
            }
            $usedBy = $this->validator->domainUsedBy($filtered['domain'], $name);
            if ($usedBy) {
                return response()->json(['error' => "Domain '{$filtered['domain']}' is already used by app '{$usedBy}'"], 409);
            }
        }

        if (! empty($nodeFields)) {
            $isNodeApp = $this->validator->isNodeApp($name);
            foreach (['node', 'build', 'start', 'output', 'health_path'] as $nodeOnly) {
                if (isset($nodeFields[$nodeOnly]) && ! $isNodeApp) {
                    return response()->json(['error' => "'{$nodeOnly}' only applies to Node apps"], 422);
                }
            }
            // A Laravel Rust app starts its own binary: what would change the kind of app is refused.
            if ($this->validator->isCompiledApp($name)) {
                foreach (['node', 'start', 'output'] as $notRust) {
                    if (isset($nodeFields[$notRust])) {
                        return response()->json(['error' => "'{$notRust}' does not apply to a Laravel Rust or Laravel Go app (it takes build, health_path, node_version, queue and scheduler)"], 422);
                    }
                }
            }
            if ($err = $this->validator->nodeModeError($nodeFields['node'] ?? null)) {
                return response()->json(['error' => $err], 422);
            }
            // node_version accepts 'default' on Laravel apps (follow the server default again).
            if ($err = $this->validator->nodeVersionError($nodeFields['node_version'] ?? null, ! $isNodeApp)) {
                return response()->json(['error' => $err], 422);
            }
            if ($err = $this->validator->nodeCommandError($nodeFields['build'] ?? null, 'build command')) {
                return response()->json(['error' => $err], 422);
            }
            if ($err = $this->validator->nodeCommandError($nodeFields['start'] ?? null, 'start command')) {
                return response()->json(['error' => $err], 422);
            }
            if ($err = $this->validator->nodeOutputError($nodeFields['output'] ?? null)) {
                return response()->json(['error' => $err], 422);
            }
            if (isset($nodeFields['health_path']) && ($err = $this->validator->routePathError($nodeFields['health_path']))) {
                return response()->json(['error' => $err], 422);
            }
        }

        $flagNames = [
            'node_version' => 'node-version',
            'health_path' => 'health-path',
        ];
        $args = ['app edit', escapeshellarg($name)];
        foreach ($filtered + $nodeFields + $rustFields as $k => $v) {
            $args[] = '--' . ($flagNames[$k] ?? $k) . '=' . escapeshellarg((string) $v);
        }
        if ($publicFlag !== null) {
            $args[] = $publicFlag;
        }
        $extra = [];
        if ($sharedFlag !== null) {
            $args[] = '--shared-dirs=' . escapeshellarg($sharedFlag);
            $extra['shared_dirs'] = $sharedFlag === 'none' ? [] : explode(',', $sharedFlag);
        }
        if ($switchFlag !== null) {
            $args[] = '--switch=' . escapeshellarg($switchFlag);
            $extra['switch'] = $switchFlag;
        }

        $job = $this->jobs->dispatch('app-edit', implode(' ', $args), ['app' => $name] + $filtered + $nodeFields + $rustFields + ($publicFlag !== null ? ['public' => $publicFlag === '--public'] : []) + $extra);
        return response()->json(['job_id' => $job->id, 'status' => 'pending'], 202);
    }

    /**
     * Recreate the GitHub/GitLab webhook (optionally rotate CIPI_WEBHOOK_TOKEN).
     * Requires Cipi CLI ≥ 5.0.6.
     */
    public function webhookRecreate(Request $request, string $name): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }

        $validated = $request->validate([
            'rotate_secret' => 'sometimes|boolean',
        ]);

        $rotate = (bool) ($validated['rotate_secret'] ?? false);
        $command = 'app webhook recreate ' . escapeshellarg($name);
        if ($rotate) {
            $command .= ' --rotate-secret';
        }

        $job = $this->jobs->dispatch('app-webhook-recreate', $command, [
            'app' => $name,
            'rotate_secret' => $rotate,
        ]);

        return response()->json(['job_id' => $job->id, 'status' => 'pending'], 202);
    }

    public function delete(string $name): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }

        $command = 'app delete ' . escapeshellarg($name) . ' --force';
        $job = $this->jobs->dispatch('app-delete', $command, ['app' => $name]);
        return response()->json(['job_id' => $job->id, 'status' => 'pending'], 202);
    }

    public function suspend(string $name): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }
        if ($this->validator->isSuspended($name)) {
            return response()->json(['error' => "App '{$name}' is already suspended"], 409);
        }

        $command = 'app suspend ' . escapeshellarg($name);
        $job = $this->jobs->dispatch('app-suspend', $command, ['app' => $name]);
        return response()->json(['job_id' => $job->id, 'status' => 'pending'], 202);
    }

    public function unsuspend(string $name): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }
        if (! $this->validator->isSuspended($name)) {
            return response()->json(['error' => "App '{$name}' is not suspended"], 409);
        }

        $command = 'app unsuspend ' . escapeshellarg($name);
        $job = $this->jobs->dispatch('app-unsuspend', $command, ['app' => $name]);
        return response()->json(['job_id' => $job->id, 'status' => 'pending'], 202);
    }

    /**
     * Restore the app home to the permission model Cipi created it with
     * (`cipi app fix-permissions`, Cipi CLI ≥ 5.2.1). Async job.
     */
    public function fixPermissions(string $name): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }

        $command = 'app fix-permissions ' . escapeshellarg($name);
        $job = $this->jobs->dispatch('app-fix-permissions', $command, ['app' => $name]);

        return response()->json(['job_id' => $job->id, 'status' => 'pending'], 202);
    }

    /**
     * A copy of an app as an app of its own (`cipi app clone`): Laravel, and custom apps
     * with their files and databases (Cipi CLI ≥ 5.26.0). Async job `app-clone`.
     * {@see CipiAppCloneService}
     */
    public function clone(Request $request, string $name, CipiAppCloneService $clones): JsonResponse
    {
        $validated = $request->validate([
            'domain' => 'required|string',
            'name' => 'nullable|string|max:32',
            'branch' => 'nullable|string|max:64',
            'env' => 'nullable|string|max:32',
            'with_db' => 'nullable|boolean',
        ]);
        if (array_key_exists('with_db', $validated) && $validated['with_db'] !== null) {
            $validated['with_db'] = $request->boolean('with_db');
        }
        try {
            $plan = $clones->command($name, $validated);
        } catch (\OutOfBoundsException $e) {
            return response()->json(['error' => $e->getMessage()], 404);
        } catch (\OverflowException $e) {
            return response()->json(['error' => $e->getMessage()], 409);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }

        $job = $this->jobs->dispatch('app-clone', $plan['command'], $plan['params']);

        return response()->json(['job_id' => $job->id, 'status' => 'pending'], 202);
    }

    protected function hasPendingAppCreate(string $user): bool
    {
        return CipiJob::whereIn('type', ['app-create', 'app-clone'])
            ->whereIn('status', ['pending', 'running'])
            ->where('params->user', $user)
            ->exists();
    }
}
