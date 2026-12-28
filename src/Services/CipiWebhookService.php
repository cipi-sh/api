<?php

namespace CipiApi\Services;

/**
 * The Git webhook of an app (`cipi app webhook show|auto|rotate`, Cipi CLI ≥
 * 5.24.0), for every type of app: where a push goes — the app's own domain,
 * or `webhooks.<the server's domain>/<app>` — who answers it (cipi/agent
 * where the agent is, Cipi's own receiver otherwise), whether it deploys by
 * itself, and its secret.
 *
 * The secret is what a person has to paste into a Git provider when the
 * webhook is made by hand: it is in the answer, as it is in the summary of
 * `cipi app create`. The routes are under `apps-edit`, like recreate.
 */
class CipiWebhookService
{
    public const MIN_CIPI = '5.24.0';

    public function __construct(
        protected CipiCliService $cli,
        protected CipiValidationService $validator,
        protected CipiVersionService $version,
    ) {}

    /**
     * @return array{app: string, available: bool, reason: ?string, mode: string, url: ?string, token: ?string, branch: ?string, auto: bool, agent: bool, ready: bool, needs: ?string, server_domain: ?string, provider: ?string, registered: bool, hook_id: ?string, registered_url: ?string, in_sync: bool, public: bool, can_enable: bool}
     */
    public function show(string $app): array
    {
        $this->assertApp($app);
        $this->version->require(self::MIN_CIPI, 'The webhook of an app');
        $result = $this->cli->run('app webhook show '.escapeshellarg($app).' --json');
        $plain = $this->plain($result['output'] ?? '');
        if (($result['exit_code'] ?? 1) !== 0) {
            throw new \RuntimeException($plain !== '' ? $plain : 'cipi app webhook show failed');
        }
        $d = json_decode($plain, true);
        if (! is_array($d) || ! array_key_exists('available', $d)) {
            throw new \RuntimeException('Cipi CLI returned invalid JSON (Cipi CLI ≥ '.self::MIN_CIPI.' required)');
        }
        $str = fn (string $k): ?string => is_scalar($d[$k] ?? null) && (string) $d[$k] !== '' ? (string) $d[$k] : null;
        $mode = in_array($d['mode'] ?? null, ['agent', 'server', 'app', 'none'], true) ? $d['mode'] : 'none';

        return [
            'app' => $app,
            'available' => (bool) $d['available'],
            'reason' => $str('reason'),
            'mode' => $mode,
            'url' => $str('url'),
            'token' => $str('token'),
            'branch' => $str('branch'),
            'auto' => (bool) ($d['auto'] ?? true),
            'agent' => (bool) ($d['agent'] ?? false),
            'ready' => (bool) ($d['ready'] ?? false),
            'needs' => $str('needs'),
            'server_domain' => $str('server_domain'),
            'provider' => $str('provider'),
            'registered' => (bool) ($d['registered'] ?? false),
            'hook_id' => $str('hook_id'),
            'registered_url' => $str('registered_url'),
            'in_sync' => (bool) ($d['in_sync'] ?? true),
            'public' => (bool) ($d['public'] ?? false),
            // No webhook, and `auto on` gives it one: a custom PHP app on a server with a domain.
            'can_enable' => (bool) ($d['can_enable'] ?? false),
        ];
    }

    /**
     * `cipi app webhook auto <app> on|off`: a push deploys by itself, or is ignored.
     *
     * @return array<string, mixed> the webhook after the change
     */
    public function setAuto(string $app, bool $on): array
    {
        $this->assertApp($app);
        $this->version->require(self::MIN_CIPI, 'Automatic deploys on or off');
        $result = $this->cli->run('app webhook auto '.escapeshellarg($app).' '.($on ? 'on' : 'off'));
        $plain = $this->plain($result['output'] ?? '');
        if (($result['exit_code'] ?? 1) !== 0) {
            throw new ServerDomainRefusedException(CipiServerDomainService::lastError($plain) ?? 'cipi app webhook auto failed');
        }

        return $this->show($app);
    }

    /**
     * `cipi app webhook rotate <app>`: a new secret, for every type of app,
     * registered on the provider when Cipi can.
     *
     * @return array{webhook: array<string, mixed>, registered: bool, message: string}
     */
    public function rotate(string $app): array
    {
        $this->assertApp($app);
        $this->version->require(self::MIN_CIPI, 'A new webhook secret');
        $result = $this->cli->run('app webhook rotate '.escapeshellarg($app));
        $plain = $this->plain($result['output'] ?? '');
        if (($result['exit_code'] ?? 1) !== 0) {
            throw new ServerDomainRefusedException(CipiServerDomainService::lastError($plain) ?? 'cipi app webhook rotate failed');
        }
        $registered = (bool) preg_match('/^WEBHOOK_REGISTERED:\s*true\s*$/m', $plain);

        return [
            'webhook' => $this->show($app),
            'registered' => $registered,
            'message' => $registered
                ? 'New secret saved and registered on the Git provider.'
                : 'New secret saved. The Git provider still has the old one: set the new secret in the repository\'s webhook.',
        ];
    }

    protected function assertApp(string $app): void
    {
        if (! $this->validator->appExists($app)) {
            throw new \OutOfBoundsException("App '{$app}' not found");
        }
    }

    protected function plain(string $output): string
    {
        return trim((string) preg_replace('/\x1b\[[0-9;]*m/', '', $output));
    }
}
