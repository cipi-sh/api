<?php

namespace CipiApi\Http\Controllers;

use CipiApi\Services\CipiJobService;
use CipiApi\Services\CipiPreviewService;
use CipiApi\Services\ServerDomainRefusedException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * The previews of a branch (`cipi preview`, Cipi CLI ≥ 5.24.0): an app of
 * its own under the server's domain, made like the app it comes from on
 * another branch, removed when the branch is deleted. A preview is an app —
 * every other route of an app works on it by its name.
 *
 * Listing under `apps-view`; creating (`apps-create`) and deleting
 * (`apps-delete`) are jobs: `preview-create` ends with the first deploy.
 */
class PreviewController extends Controller
{
    public function __construct(
        protected CipiPreviewService $previews,
        protected CipiJobService $jobs,
    ) {}

    public function list(): JsonResponse
    {
        return $this->read(fn () => $this->previews->list());
    }

    public function listForApp(string $name): JsonResponse
    {
        return $this->read(fn () => $this->previews->list($name));
    }

    public function create(Request $request, string $name): JsonResponse
    {
        $validated = $request->validate([
            'branch' => 'required|string|max:191',
            'db' => 'nullable|string|in:'.implode(',', CipiPreviewService::DB_MODES),
            'deploy' => 'sometimes|boolean',
            'ssl' => 'sometimes|boolean',
            'keep' => 'sometimes|boolean',
        ]);

        try {
            $command = $this->previews->createCommand($name, $validated['branch'], [
                'db' => $validated['db'] ?? null,
                'deploy' => $validated['deploy'] ?? null,
                'ssl' => $validated['ssl'] ?? null,
                'keep' => $validated['keep'] ?? null,
            ]);
        } catch (\OutOfBoundsException $e) {
            return response()->json(['error' => $e->getMessage()], 404);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }

        $job = $this->jobs->dispatch('preview-create', $command, ['app' => $name, 'branch' => $validated['branch']]);

        return response()->json(['job_id' => $job->id, 'status' => 'pending'], 202);
    }

    public function keep(Request $request, string $name): JsonResponse
    {
        $validated = $request->validate(['keep' => 'required|boolean']);

        try {
            return response()->json(['data' => $this->previews->keep($name, (bool) $validated['keep'])], 200);
        } catch (\OutOfBoundsException $e) {
            return response()->json(['error' => $e->getMessage()], 404);
        } catch (\InvalidArgumentException|ServerDomainRefusedException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }
    }

    public function delete(string $name): JsonResponse
    {
        try {
            $command = $this->previews->deleteCommand($name);
        } catch (\OutOfBoundsException $e) {
            return response()->json(['error' => $e->getMessage()], 404);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }

        $job = $this->jobs->dispatch('preview-delete', $command, ['preview' => $name]);

        return response()->json(['job_id' => $job->id, 'status' => 'pending'], 202);
    }

    protected function read(callable $do): JsonResponse
    {
        try {
            return response()->json(['data' => $do()], 200);
        } catch (\OutOfBoundsException $e) {
            return response()->json(['error' => $e->getMessage()], 404);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }
    }
}
