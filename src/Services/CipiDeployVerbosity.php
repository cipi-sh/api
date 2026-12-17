<?php

namespace CipiApi\Services;

/**
 * Deployer's verbosity on a deploy or a rollback (Cipi CLI ≥ 5.34.0):
 * `cipi deploy <app> -v|-vv|-vvv`. What Deployer says more goes where every
 * other line of the deploy goes — the deploy log and the job's output — so a
 * deploy that waits says on which command it waits.
 *
 * A level, 0 to 3, is all a client sends: the flag is written here, and it is
 * one of three. An older core dropped a single-dash option without a word, so
 * a level above 0 is refused there instead of being ignored.
 */
final class CipiDeployVerbosity
{
    public const MIN_CIPI = '5.34.0';

    public const MAX = 3;

    /**
     * The level asked for: 0 when left out, null when it is not 0, 1, 2 or 3.
     * A boolean, a float or a string that is not one of those digits is not a level.
     */
    public static function level(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return 0;
        }
        if (is_string($value) && preg_match('/^[0-3]$/', $value)) {
            $value = (int) $value;
        }
        if (! is_int($value) || $value < 0 || $value > self::MAX) {
            return null;
        }

        return $value;
    }

    /** What follows the command: nothing, ` -v`, ` -vv` or ` -vvv`. */
    public static function flag(int $level): string
    {
        return match ($level) {
            1 => ' -v',
            2 => ' -vv',
            3 => ' -vvv',
            default => '',
        };
    }

    public const ERROR = 'verbose is 0, 1, 2 or 3 (Deployer\'s -v, -vv, -vvv)';

    public const FEATURE = 'Deployer\'s verbosity on a deploy';
}
