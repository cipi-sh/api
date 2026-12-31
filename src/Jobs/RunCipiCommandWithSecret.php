<?php

namespace CipiApi\Jobs;

use Illuminate\Contracts\Queue\ShouldBeEncrypted;

/**
 * A command that reads a secret on standard input: the password of an app's
 * database elsewhere (`cipi app create --db-password-stdin`).
 *
 * The secret has to reach the worker, so it is in the queue until the command
 * runs. Encrypted there, with the whole job, by the panel's APP_KEY
 * (ShouldBeEncrypted), and so in failed_jobs. It is never in the row of the
 * job that `GET /api/jobs/{id}` shows, on a command line, or in a log.
 */
class RunCipiCommandWithSecret extends RunCipiCommand implements ShouldBeEncrypted
{
    protected string $secret;

    public function __construct(string $jobId, string $command, #[\SensitiveParameter] string $secret)
    {
        parent::__construct($jobId, $command);
        $this->secret = $secret;
    }

    protected function input(): ?string
    {
        return $this->secret;
    }
}
