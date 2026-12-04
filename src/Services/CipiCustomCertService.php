<?php

namespace CipiApi\Services;

/**
 * A certificate of the operator's own for an app (`cipi ssl custom`, Cipi CLI
 * ≥ 5.25.0): one bought from a CA, issued by a company's CA, a Cloudflare
 * Origin CA certificate made by hand — next to the Let's Encrypt one Cipi
 * issues and renews, and served instead of it while it is installed.
 *
 * The certificate and its private key go to the CLI on standard input
 * (`--pem-stdin`), in the request that carries them: never on a command line,
 * never in a job, never in the jobs table, never in an answer. The CLI checks
 * what cannot be checked here — the key is the certificate's, the dates, the
 * names — and its refusal is the answer, in its words. What can be told from
 * the text is refused before the CLI runs.
 *
 * Nothing renews such a certificate: `not_after` and `days_left` are what a
 * panel shows, and the next one is installed the same way.
 */
class CipiCustomCertService
{
    public const MIN_CIPI = '5.25.0';

    /** What `cipi ssl custom --pem-stdin` reads at most. */
    public const MAX_BYTES = 262144;

    protected const FEATURE = 'A certificate of your own';

    public function __construct(
        protected CipiCliService $cli,
        protected CipiVersionService $version,
    ) {}

    /**
     * The certificate of its own an app has, and whether the app is served with it.
     *
     * @return array{app: string, installed: bool, active: bool, names: list<string>, subject: ?string, issuer: ?string, self_signed: bool, not_before: ?string, not_after: ?string, expires_at: ?string, days_left: ?int, chain_length: int, fingerprint_sha256: ?string}
     */
    public function show(string $app): array
    {
        $this->version->require(self::MIN_CIPI, self::FEATURE);
        $result = $this->cli->run('ssl custom '.escapeshellarg($app).' --json');
        $plain = self::plain($result['output'] ?? '');
        if (($result['exit_code'] ?? 1) !== 0) {
            throw new \RuntimeException(self::lastError($plain) ?? 'cipi ssl custom --json failed');
        }
        $decoded = json_decode($plain, true);
        if (! is_array($decoded) || ! array_key_exists('installed', $decoded)) {
            throw new \RuntimeException('Cipi CLI returned invalid JSON (Cipi CLI ≥ '.self::MIN_CIPI.' required)');
        }

        return self::normalize($app, $decoded);
    }

    /**
     * What is wrong with the text sent, or null: told here, before the CLI
     * is given a private key it would refuse anyway.
     */
    public static function pemError(string $certificate, string $privateKey, ?string $chain = null): ?string
    {
        $certs = self::blocks($certificate);
        $keys = self::blocks($privateKey);
        $chainBlocks = $chain !== null && trim($chain) !== '' ? self::blocks($chain) : [];

        if (! in_array('CERTIFICATE', $certs, true) && ! in_array('TRUSTED CERTIFICATE', $certs, true)) {
            return "'certificate' is not a PEM certificate (\"-----BEGIN CERTIFICATE-----\"). A .der, .p12 or .pfx is converted with openssl first";
        }
        foreach ($certs as $label) {
            if (str_ends_with($label, 'PRIVATE KEY')) {
                return "'certificate' holds a private key: the key goes in 'private_key'";
            }
        }
        $keyLabels = array_values(array_filter($keys, fn (string $l): bool => str_ends_with($l, 'PRIVATE KEY')));
        if ($keyLabels === []) {
            return "'private_key' is not a PEM private key (\"-----BEGIN PRIVATE KEY-----\")";
        }
        if (count($keyLabels) > 1) {
            return "'private_key' holds more than one key";
        }
        if ($keyLabels[0] === 'ENCRYPTED PRIVATE KEY' || preg_match('/^Proc-Type:\s*4,ENCRYPTED/mi', $privateKey)) {
            return "'private_key' is protected by a passphrase: nginx could not read it. Remove it first (openssl pkey -in key.pem -out key-plain.pem)";
        }
        foreach ($chainBlocks as $label) {
            if (str_ends_with($label, 'PRIVATE KEY')) {
                return "'chain' holds a private key: it takes the CA's certificates only";
            }
        }
        if ($chain !== null && trim($chain) !== '' && ! in_array('CERTIFICATE', $chainBlocks, true)) {
            return "'chain' is not a PEM certificate";
        }
        if (strlen(self::pem($certificate, $privateKey, $chain)) > self::MAX_BYTES) {
            return 'More than '.intdiv(self::MAX_BYTES, 1024).' KB: a certificate, its chain and a key are a few';
        }

        return null;
    }

    /**
     * Install the certificate, or the next one over the one installed.
     *
     * @return array{certificate: array<string, mixed>, notes: list<string>}
     *
     * @throws CustomCertRefusedException what the text or the CLI refused
     */
    public function install(string $app, string $certificate, string $privateKey, ?string $chain = null): array
    {
        $this->version->require(self::MIN_CIPI, self::FEATURE);
        if ($error = self::pemError($certificate, $privateKey, $chain)) {
            throw new CustomCertRefusedException($error);
        }

        $result = $this->cli->runWithText(
            'ssl custom '.escapeshellarg($app).' --pem-stdin',
            self::pem($certificate, $privateKey, $chain),
        );
        $plain = self::plain($result['output'] ?? '');
        if (($result['exit_code'] ?? 1) !== 0) {
            throw new CustomCertRefusedException(self::lastError($plain) ?? 'cipi ssl custom failed');
        }

        return ['certificate' => $this->show($app), 'notes' => self::notes($plain)];
    }

    /**
     * Take the certificate away: the app is served with its Let's Encrypt (or
     * Cloudflare Origin CA) certificate again, or over http:// when it has none.
     *
     * @return array{certificate: array<string, mixed>, notes: list<string>}
     */
    public function remove(string $app): array
    {
        $this->version->require(self::MIN_CIPI, self::FEATURE);
        $result = $this->cli->run('ssl custom '.escapeshellarg($app).' --remove');
        $plain = self::plain($result['output'] ?? '');
        if (($result['exit_code'] ?? 1) !== 0) {
            throw new CustomCertRefusedException(self::lastError($plain) ?? 'cipi ssl custom --remove failed');
        }

        return ['certificate' => $this->show($app), 'notes' => self::notes($plain)];
    }

    /** The text the CLI reads: the certificate, its chain, the key — each ending with a newline. */
    public static function pem(string $certificate, string $privateKey, ?string $chain = null): string
    {
        $parts = [$certificate];
        if ($chain !== null && trim($chain) !== '') {
            $parts[] = $chain;
        }
        $parts[] = $privateKey;

        return implode('', array_map(
            fn (string $p): string => rtrim(str_replace(["\r\n", "\r"], "\n", $p))."\n",
            $parts,
        ));
    }

    /**
     * The labels of the PEM blocks in a text, in order ("CERTIFICATE", "PRIVATE KEY", "RSA PRIVATE KEY"…).
     *
     * @return list<string>
     */
    public static function blocks(string $text): array
    {
        preg_match_all('/^-----BEGIN ([A-Z0-9 ]+)-----\s*$/m', str_replace(["\r\n", "\r"], "\n", $text), $m);

        return $m[1];
    }

    /**
     * What the CLI warned about while it did what was asked: a name of the app
     * the certificate does not cover, an expiry that is near, a missing chain.
     *
     * @return list<string>
     */
    public static function notes(string $plain): array
    {
        $notes = [];
        foreach (preg_split("/\r\n|\r|\n/", $plain) ?: [] as $line) {
            if (preg_match('/^\[WARN\]\s*(.+)$/', trim($line), $m)) {
                $notes[] = trim($m[1]);
            }
        }

        return $notes;
    }

    /** The CLI's own words for a refusal: its first [ERROR] line, with the hint under it. */
    public static function lastError(string $plain): ?string
    {
        $lines = preg_split("/\r\n|\r|\n/", $plain) ?: [];
        foreach ($lines as $i => $line) {
            if (preg_match('/^\[ERROR\]\s*(.+)$/', trim($line), $m)) {
                $message = trim($m[1]);
                $next = trim($lines[$i + 1] ?? '');
                if ($next !== '' && ! str_starts_with($next, '[') && ! str_starts_with($next, '→') && ! str_starts_with($next, '✓')) {
                    $message .= ' '.$next;
                }

                return $message;
            }
        }
        $plain = trim($plain);

        return $plain !== '' ? $plain : null;
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array{app: string, installed: bool, active: bool, names: list<string>, subject: ?string, issuer: ?string, self_signed: bool, not_before: ?string, not_after: ?string, expires_at: ?string, days_left: ?int, chain_length: int, fingerprint_sha256: ?string}
     */
    protected static function normalize(string $app, array $d): array
    {
        $str = fn (string $k): ?string => is_string($d[$k] ?? null) && $d[$k] !== '' ? $d[$k] : null;
        $installed = (bool) ($d['installed'] ?? false);
        // openssl's date ("Dec  4 12:00:00 2027 GMT") as it is, and the same instant in ISO 8601.
        $end = $str('not_after');
        $ts = $end !== null ? strtotime($end) : false;

        return [
            'app' => $app,
            'installed' => $installed,
            'active' => $installed && (bool) ($d['active'] ?? false),
            'names' => array_values(array_filter((array) ($d['names'] ?? []), 'is_string')),
            'subject' => $str('subject'),
            'issuer' => $str('issuer'),
            'self_signed' => (bool) ($d['self_signed'] ?? false),
            'not_before' => $str('not_before'),
            'not_after' => $end,
            'expires_at' => $ts !== false ? gmdate('Y-m-d\\TH:i:s\\Z', $ts) : null,
            'days_left' => is_numeric($d['days_left'] ?? null) ? (int) $d['days_left'] : null,
            'chain_length' => is_numeric($d['chain_length'] ?? null) ? (int) $d['chain_length'] : 0,
            'fingerprint_sha256' => $str('fingerprint_sha256'),
        ];
    }

    protected static function plain(string $output): string
    {
        return trim((string) preg_replace('/\x1b\[[0-9;]*m/', '', $output));
    }
}
