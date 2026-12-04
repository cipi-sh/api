<?php

namespace CipiApi\Http\Controllers;

use CipiApi\Services\CipiAppRunService;
use CipiApi\Services\CipiJobService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class AppRunController extends Controller
{
    public function __construct(
        protected CipiAppRunService $runner,
        protected CipiJobService $jobs,
    ) {}

    public function commands(): JsonResponse
    {
        return response()->json([
            'data' => [
                'commands' => $this->runner->allowedCommands(),
                'notes' => [
                    'Non-interactive only: editors, pagers, shells, and REPLs are not allowed.',
                    'Runs as the app user in the live release (Laravel, WordPress, Symfony, Node, Laravel Rust, Laravel Go), htdocs/ (custom), or home.',
                    'wp is WP-CLI (cipi package install wp-cli); Symfony\'s console is `php bin/console …`; php is the app\'s own PHP.',
                    'What is worth running in one app: GET /api/apps/{name}/run-commands.',
                ],
                // The commands worth a click for each kind of app (Cipi 5.24.0).
                'suggested' => CipiAppRunService::SUGGESTED,
            ],
        ], 200);
    }

    /** The whitelist, and what is worth running in this app (its kind decides). */
    public function commandsFor(string $name): JsonResponse
    {
        try {
            return response()->json(['data' => $this->runner->commandsFor($name)], 200);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 404);
        }
    }

    public function run(Request $request, string $name): JsonResponse
    {
        try {
            $this->runner->assertApp($name);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 404);
        }

        $validated = $request->validate([
            'command' => 'required|string|max:2000',
        ]);

        try {
            $this->runner->validateCommand($validated['command']);
            $cipi = $this->runner->buildCipiCommand($name, $validated['command']);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        $job = $this->jobs->dispatch('app-run', $cipi, [
            'app' => $name,
            'command' => trim($validated['command']),
        ]);

        return response()->json(['job_id' => $job->id, 'status' => 'pending'], 202);
    }
}
