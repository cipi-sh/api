<?php

namespace CipiApi\Services;

/**
 * Certificate authorities of a private network (Cipi CLI ≥ 5.33.0):
 *
 * - `cipi ssl trust`: CAs of the company's own that the server trusts besides
 *   the public ones — in the system's store, so curl and the post-deploy
 *   health check, PHP, Git, Composer and certbot trust what they sign. The
 *   certificate goes to the CLI on standard input (`--pem-stdin`): the panel
 *   never names a path of the server.
 * - `cipi ssl acme`: the ACME server every new certificate is asked of —
 *   Let's Encrypt, or the CA's own (step-ca, Vault PKI, EJBCA…). The EAB key
 *   is written by the CLI into its vault and never returned.
 *
 * Synchronous: each is a few seconds, and nothing of it waits in a queue.
 */
class CipiSslCaService
{
    public const MIN_CIPI = '5.33.0';

    /** What `cipi ssl trust add --pem-stdin` reads at most. */
    public const MAX_BYTES = 65536;

    public const NAME_PATTERN = '/^[a-z0-9][a-z0-9-]{0,47}$/';

    public const SERVER_PATTERN = '#^https://[A-Za-z0-9.-]+(:[0-9]{1,5})?(/[A-Za-z0-9._~%/-]*)?$#';

    public const EAB_KID_PATTERN = '/^[\x21-\x7E]{1,256}$/';

    public const EAB_HMAC_PATTERN = '/^[A-Za-z0-9_=+\/-]{16,512}$/';

    public function __construct(
        protected CipiCliService $cli,
        protected CipiVersionService $version,
    ) {}

    /**
     * @return list<array{name: string, subject: ?string, issuer: ?string, expires: ?string, sha256: ?string, ca: bool, self_signed: bool}>
     */
    public function trustList(): array
    {
        $this->version->require(self::MIN_CIPI, 'Trusted certificate authorities');
        $decoded = $this->json('ssl trust list --json', 'cipi ssl trust list failed');
        $out = [];
        foreach ((array) ($decoded['authorities'] ?? []) as $row) {
            if (is_array($row) && is_string($row['name'] ?? null)) {
                $out[] = self::authority($row);
            }
        }

        return $out;
    }

    /**
     * What is wrong with the text sent, or null: one PEM certificate, no key.
     */
    public static function pemError(string $certificate): ?string
    {
        $labels = CipiCustomCertService::blocks($certificate);
        foreach ($labels as $label) {
            if (str_ends_with($label, 'PRIVATE KEY')) {
                return "'certificate' holds a private key: a CA is trusted by its certificate alone";
            }
        }
        $certs = array_values(array_filter($labels, fn (string $l): bool => $l === 'CERTIFICATE'));
        if ($certs === []) {
            return "'certificate' is not a PEM certificate (\"-----BEGIN CERTIFICATE-----\"). A .der or .cer is converted with openssl first";
        }
        if (count($certs) > 1) {
            return "'certificate' holds ".count($certs).' certificates: one CA per name — the root, and an intermediate under a name of its own only if a client needs it';
        }
        if (strlen($certificate) > self::MAX_BYTES) {
            return 'More than '.intdiv(self::MAX_BYTES, 1024).' KB: a CA certificate is one or two';
        }

        return null;
    }

    /**
     * Trust a CA. The same certificate under any name is not added twice (`added: false`).
     *
     * @return array{name: string, added: bool, subject: ?string, issuer: ?string, expires: ?string, sha256: ?string, ca: bool, self_signed: bool}
     *
     * @throws CustomCertRefusedException what the text or the CLI refused
     */
    public function trustAdd(string $certificate, ?string $name = null): array
    {
        $this->version->require(self::MIN_CIPI, 'Trusted certificate authorities');
        if ($error = self::pemError($certificate)) {
            throw new CustomCertRefusedException($error);
        }
        if ($name !== null && $name !== '' && ! preg_match(self::NAME_PATTERN, $name)) {
            throw new CustomCertRefusedException("Invalid name '{$name}': lowercase letters, digits and - (48 at most)");
        }
        $command = 'ssl trust add --pem-stdin --json'.($name !== null && $name !== '' ? ' --name='.escapeshellarg($name) : '');
        $result = $this->cli->runWithText($command, rtrim(str_replace(["\r\n", "\r"], "\n", $certificate))."\n");
        $plain = self::plain($result['output'] ?? '');
        if (($result['exit_code'] ?? 1) !== 0) {
            throw new CustomCertRefusedException(CipiCustomCertService::lastError($plain) ?? 'cipi ssl trust add failed');
        }
        $decoded = self::lastJson($plain);
        if (! is_array($decoded) || ! is_string($decoded['name'] ?? null)) {
            throw new \RuntimeException('cipi ssl trust add returned invalid JSON (Cipi CLI ≥ '.self::MIN_CIPI.' required)');
        }

        return ['name' => $decoded['name'], 'added' => (bool) ($decoded['added'] ?? false)] + self::authority($decoded);
    }

    /**
     * @throws \OutOfBoundsException no CA of that name
     */
    public function trustRemove(string $name): void
    {
        $this->version->require(self::MIN_CIPI, 'Trusted certificate authorities');
        if (! preg_match(self::NAME_PATTERN, $name)) {
            throw new \InvalidArgumentException("Invalid name '{$name}'");
        }
        $known = array_column($this->trustList(), 'name');
        if (! in_array($name, $known, true)) {
            throw new \OutOfBoundsException("No trusted CA named '{$name}'");
        }
        $result = $this->cli->run('ssl trust remove '.escapeshellarg($name).' --json');
        if (($result['exit_code'] ?? 1) !== 0) {
            throw new \RuntimeException(CipiCustomCertService::lastError(self::plain($result['output'] ?? '')) ?? 'cipi ssl trust remove failed');
        }
    }

    /**
     * Where new certificates are asked for. Never the EAB key.
     *
     * @return array{ca: string, server: ?string, eab: bool, eab_kid: ?string, set_at: ?string, reachable: ?bool, error: ?string, certificates: list<string>}
     */
    public function acmeShow(): array
    {
        $this->version->require(self::MIN_CIPI, 'An ACME CA of your own');

        return self::acme($this->json('ssl acme show --json', 'cipi ssl acme show failed'));
    }

    /**
     * What is wrong with the values sent, or null.
     */
    public static function acmeError(string $server, ?string $kid, ?string $hmac): ?string
    {
        if (! preg_match(self::SERVER_PATTERN, $server)) {
            return "'server' is the https:// URL of the ACME directory, e.g. https://ca.internal:9000/acme/acme/directory";
        }
        $kid = $kid ?? '';
        $hmac = $hmac ?? '';
        if (($kid === '') !== ($hmac === '')) {
            return 'External account binding takes both: eab_kid and eab_hmac';
        }
        if ($kid !== '' && ! preg_match(self::EAB_KID_PATTERN, $kid)) {
            return "'eab_kid': no spaces, 256 characters at most";
        }
        if ($hmac !== '' && ! preg_match(self::EAB_HMAC_PATTERN, $hmac)) {
            return "'eab_hmac': the base64url key the CA gave you";
        }

        return null;
    }

    /**
     * Ask new certificates of an ACME server of your own. The CLI asks the server
     * for its directory first: one that does not answer as an ACME server, or whose
     * certificate is not trusted here, is refused in its words.
     *
     * @throws CustomCertRefusedException what the values or the CLI refused
     */
    public function acmeSet(string $server, ?string $kid = null, ?string $hmac = null): array
    {
        $this->version->require(self::MIN_CIPI, 'An ACME CA of your own');
        if ($error = self::acmeError($server, $kid, $hmac)) {
            throw new CustomCertRefusedException($error);
        }
        $command = 'ssl acme set --json --server='.escapeshellarg($server);
        if (($kid ?? '') !== '') {
            $command .= ' --eab-kid='.escapeshellarg((string) $kid).' --eab-hmac='.escapeshellarg((string) $hmac);
        }
        $result = $this->cli->run($command);
        $plain = self::plain($result['output'] ?? '');
        if (($result['exit_code'] ?? 1) !== 0) {
            throw new CustomCertRefusedException(CipiCustomCertService::lastError($plain) ?? 'cipi ssl acme set failed');
        }
        $decoded = self::lastJson($plain);

        return is_array($decoded) ? self::acme($decoded) : $this->acmeShow();
    }

    /** Back to Let's Encrypt for new certificates. */
    public function acmeRemove(): array
    {
        $this->version->require(self::MIN_CIPI, 'An ACME CA of your own');
        $result = $this->cli->run('ssl acme remove --json');
        $plain = self::plain($result['output'] ?? '');
        if (($result['exit_code'] ?? 1) !== 0) {
            throw new \RuntimeException(CipiCustomCertService::lastError($plain) ?? 'cipi ssl acme remove failed');
        }
        $decoded = self::lastJson($plain);

        return is_array($decoded) ? self::acme($decoded) : $this->acmeShow();
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array{name: string, subject: ?string, issuer: ?string, expires: ?string, sha256: ?string, ca: bool, self_signed: bool}
     */
    protected static function authority(array $d): array
    {
        $str = fn (string $k): ?string => is_string($d[$k] ?? null) && $d[$k] !== '' ? $d[$k] : null;

        return [
            'name' => (string) ($d['name'] ?? ''),
            'subject' => $str('subject'),
            'issuer' => $str('issuer'),
            'expires' => $str('expires'),
            'sha256' => $str('sha256'),
            'ca' => (bool) ($d['ca'] ?? false),
            'self_signed' => (bool) ($d['self_signed'] ?? false),
        ];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array{ca: string, server: ?string, eab: bool, eab_kid: ?string, set_at: ?string, reachable: ?bool, error: ?string, certificates: list<string>}
     */
    public static function acme(array $d): array
    {
        $str = fn (string $k): ?string => is_string($d[$k] ?? null) && $d[$k] !== '' ? $d[$k] : null;
        $server = $str('server');

        return [
            'ca' => $server === null ? 'letsencrypt' : 'custom',
            'server' => $server,
            'eab' => (bool) ($d['eab'] ?? false),
            'eab_kid' => $str('eab_kid'),
            'set_at' => $str('set_at'),
            'reachable' => is_bool($d['reachable'] ?? null) ? $d['reachable'] : null,
            'error' => $str('error'),
            'certificates' => array_values(array_filter((array) ($d['certificates'] ?? []), 'is_string')),
        ];
    }

    /** @return array<string, mixed> */
    protected function json(string $command, string $fallback): array
    {
        $result = $this->cli->run($command);
        $plain = self::plain($result['output'] ?? '');
        if (($result['exit_code'] ?? 1) !== 0) {
            throw new \RuntimeException(CipiCustomCertService::lastError($plain) ?? $fallback);
        }
        $decoded = self::lastJson($plain);
        if (! is_array($decoded)) {
            throw new \RuntimeException($fallback.': invalid JSON (Cipi CLI ≥ '.self::MIN_CIPI.' required)');
        }

        return $decoded;
    }

    /** The JSON object the CLI printed last (lines before it — a notice — are skipped). */
    public static function lastJson(string $plain): mixed
    {
        $decoded = json_decode($plain, true);
        if (is_array($decoded)) {
            return $decoded;
        }
        $at = strpos($plain, "\n{");
        while ($at !== false) {
            $decoded = json_decode(substr($plain, $at + 1), true);
            if (is_array($decoded)) {
                return $decoded;
            }
            $at = strpos($plain, "\n{", $at + 1);
        }

        return null;
    }

    protected static function plain(string $output): string
    {
        return trim((string) preg_replace('/\x1b\[[0-9;]*m/', '', $output));
    }
}
