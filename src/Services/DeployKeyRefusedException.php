<?php

namespace CipiApi\Services;

/**
 * `cipi app deploy-key` said no: a deploy of the app is running, ssh-keygen
 * failed — or the Git provider did not take the new key ($forgeRefused), the
 * one refusal a person can go past, with `manual`.
 */
class DeployKeyRefusedException extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $forgeRefused = false)
    {
        parent::__construct($message);
    }
}
