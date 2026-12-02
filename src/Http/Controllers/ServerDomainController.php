<?php

namespace CipiApi\Http\Controllers;

use CipiApi\Services\CipiJobService;
use CipiApi\Services\CipiServerDomainService;
use CipiApi\Services\ServerDomainRefusedException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * The server's own domain (`cipi server domain`, Cipi CLI ≥ 5.24.0): a
 * wildcard record that points at the server, under which Cipi answers the
 * Git webhook of every app (cipi/agent becomes optional), suggests a name
 * for this API and makes the previews of a branch.
 *
 * `apps-view` reads it — whoever lists apps may know where their webhooks
 * and previews live; `nginx-manage` changes it: it writes a vhost and asks a
 * certificate. Setting and removing are jobs (`server-domain-set`,
 * `server-domain-remove`): the DNS check, the certificate and each app's
 * webhook on its Git provider take longer than a request should wait. What
 * cannot work — not a domain, previews under the domain being left — is a
 * `422` before anything is queued; a record that does not reach the server
 * is the job's failure, in the CLI's words. `sync` is local, and answers at once.
 */
class ServerDomainController extends Controller
{
    public function __construct(
        protected CipiServerDomainService $domain,
        protected CipiJobService $jobs,
    ) {}

    public function show(): JsonResponse
    {
        try {
            return response()->json(['data' => $this->domain->status()], 200);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'domain' => 'required|string|max:255',
            'ssl' => 'sometimes|boolean',
            'skip_dns_check' => 'sometimes|boolean',
        ]);

        try {
            $command = $this->domain->setCommand(
                $validated['domain'],
                (bool) ($validated['ssl'] ?? true),
                (bool) ($validated['skip_dns_check'] ?? false),
            );
        } catch (\InvalidArgumentException|ServerDomainRefusedException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }

        $job = $this->jobs->dispatch('server-domain-set', $command, [
            'domain' => CipiServerDomainService::base($validated['domain']),
        ]);

        return response()->json(['job_id' => $job->id, 'status' => 'pending'], 202);
    }

    public function destroy(): JsonResponse
    {
        try {
            $command = $this->domain->removeCommand();
        } catch (ServerDomainRefusedException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }
        if ($command === null) {
            return response()->json(['error' => 'No server domain is set'], 422);
        }

        $job = $this->jobs->dispatch('server-domain-remove', $command, []);

        return response()->json(['job_id' => $job->id, 'status' => 'pending'], 202);
    }

    public function sync(): JsonResponse
    {
        try {
            $data = $this->domain->sync();
        } catch (ServerDomainRefusedException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }

        return response()->json(['data' => $data, 'message' => 'Webhook endpoints written again'], 200);
    }
}
