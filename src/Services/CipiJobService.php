<?php

namespace CipiApi\Services;

use CipiApi\Exceptions\DisallowedCipiCommandException;
use CipiApi\Exceptions\UnmappedJobTypeException;
use CipiApi\Jobs\RunCipiCommand;
use CipiApi\Jobs\RunCipiCommandWithSecret;
use CipiApi\Models\CipiJob;

class CipiJobService
{
    public function __construct(
        protected CipiCliService $cli,
    ) {}

    /**
     * $secret goes to the command's standard input, and is not in $params: what
     * is there is shown with the job.
     *
     * @throws DisallowedCipiCommandException If {@see CipiCliService::commandIsPermitted} is false (misconfiguration).
     * @throws UnmappedJobTypeException If the type has no entry in {@see CipiJobAbilities::ABILITIES} (misconfiguration).
     */
    public function dispatch(string $type, string $command, array $params = [], #[\SensitiveParameter] ?string $secret = null): CipiJob
    {
        if (! $this->cli->commandIsPermitted($command)) {
            throw new DisallowedCipiCommandException($command);
        }
        if (CipiJobAbilities::forType($type) === null) {
            throw new UnmappedJobTypeException($type);
        }

        $job = CipiJob::create([
            'type' => $type,
            'params' => $params,
            'status' => 'pending',
        ]);

        if ($secret === null) {
            RunCipiCommand::dispatch($job->id, $command);
        } else {
            RunCipiCommandWithSecret::dispatch($job->id, $command, $secret);
        }

        return $job;
    }
}
