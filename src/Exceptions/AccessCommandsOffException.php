<?php

namespace CipiApi\Exceptions;

use Exception;

/**
 * The command gives access to the server, and those are off for the panel
 * (`cipi api access-commands`, Cipi ≥ 6.1.0): a 403 with the command to run on
 * the server. Not a RuntimeException: the controllers answer those with a 422
 * or a 503, and this is neither a wrong value nor something to try again.
 */
class AccessCommandsOffException extends Exception
{
    public const CODE = 'access_commands_off';

    public function __construct(
        public readonly string $command,
    ) {
        parent::__construct(
            'This gives access to the server, and the panel may not do it here. On the server, run: ' . $command
            . ' — or let the panel do it: sudo cipi api access-commands on'
        );
    }

    /**
     * The core's own refusal, for what only it can tell from the rest — the
     * update policy made less strict, an address let into the IP whitelist.
     */
    public static function throwIfSaid(string $output): void
    {
        $output = (string) preg_replace('/\e\[[0-9;]*m/', '', $output);
        if (! str_contains($output, 'Not from the panel: this gives access to the server')) {
            return;
        }

        throw new self(preg_match('/^\s*On the server: (sudo cipi .+)$/m', $output, $m) ? trim($m[1]) : 'sudo cipi …');
    }

    /** @return array{message: string, error: string, code: string, command: string} */
    public function body(): array
    {
        return ['message' => $this->getMessage(), 'error' => $this->getMessage(), 'code' => self::CODE, 'command' => $this->command];
    }

    /** What Laravel answers with when nothing catches it. */
    public function render(): \Illuminate\Http\JsonResponse
    {
        return response()->json($this->body(), 403);
    }

    /** Expected: the trail of the API has the request, the log of errors does not need it. */
    public function report(): bool
    {
        return true;
    }
}
