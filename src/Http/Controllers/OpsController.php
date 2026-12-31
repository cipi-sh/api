<?php

namespace CipiApi\Http\Controllers;

use CipiApi\Services\CipiOps;
use CipiApi\Services\CipiOpsInputException;
use CipiApi\Services\CipiOpsNotFoundException;
use CipiApi\Services\CipiOpsRefusedException;
use CipiApi\Services\CipiOpsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * The one controller of what Cipi 6 added (Cipi CLI ≥ 6.0.0): Shield and the
 * WAF, the Security Scanner, the balancer, the Optimizer, traffic and
 * analytics, point-in-time recovery, the slow query log, WordPress, Docker
 * services, swap, the SSH port, the visitor's address behind a proxy.
 *
 * Each route names its operation (the route's `op` default); what it may run
 * and what each value may be is {@see CipiOps}. An operation that changes
 * something a service has to pick up is a job (202, `job_id`); the others
 * answer at once (`data`).
 *
 *   404  the app named does not exist
 *   422  a value is missing or is not what its type says — or the CLI said no
 *   503  the core is older than the operation needs (6.0.0 for most), or did not answer
 */
class OpsController extends Controller
{
    public function __construct(protected CipiOpsService $ops) {}

    public function __invoke(Request $request): JsonResponse
    {
        $id = (string) $request->route('op');
        $op = CipiOps::get($id);
        if ($op === null) {
            return response()->json(['error' => 'Not found'], 404);
        }

        $input = $request->isMethod('GET') ? (array) $request->query() : (array) $request->all();
        // A JSON object as it was sent: {} stays an object, [] a list.
        $raw = json_decode((string) $request->getContent());
        if ($raw instanceof \stdClass) {
            foreach ((array) ($op['in'] ?? []) as $name => $type) {
                if (in_array($type, ['json', 'env'], true) || str_starts_with($type, 'settings:')) {
                    if (property_exists($raw, $name)) {
                        $input[$name] = $type === 'json' ? $raw->{$name} : (array) $raw->{$name};
                    }
                }
            }
        }
        // The path wins: /apps/{name}/… is the app, whatever the body says.
        foreach ($request->route()->parameters() as $name => $value) {
            if ($name !== 'op') {
                $input[$name] = $value;
            }
        }

        try {
            if ($this->ops->isJob($id)) {
                $job = $this->ops->dispatch($id, $input);

                return response()->json(['job_id' => $job->id, 'status' => 'pending'], 202);
            }

            return response()->json(['data' => $this->ops->run($id, $input)], 200);
        } catch (CipiOpsNotFoundException $e) {
            return response()->json(['error' => $e->getMessage()], 404);
        } catch (CipiOpsInputException|CipiOpsRefusedException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }
    }
}
