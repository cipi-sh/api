<?php

namespace CipiApi\Services;

/**
 * The SBOM of an app (`cipi app sbom`, Cipi CLI ≥ 5.29.0): what its release is
 * made of, read by the CLI from the files the package managers left in it —
 * composer (installed.json or composer.lock), Cargo.lock, the Go binary or
 * go.mod, package-lock.json, WordPress core, plugins and themes. Nothing is
 * fetched, nothing changes: synchronous, read-only.
 *
 *   cyclonedx  CycloneDX 1.6 JSON — what Dependency-Track, OSV-Scanner and
 *              Grype read, and what the Cyber Resilience Act calls an SBOM
 *   spdx       SPDX 2.3 JSON (ISO/IEC 5962)
 *   summary    Cipi's own: app, release, commit, counts, one line per component
 *
 * The document comes back on standard output: the API never asks for a file
 * (the CLI refuses --output from www-data).
 */
class CipiAppSbomService
{
    public const MIN_CIPI = '5.29.0';

    public const FORMATS = ['cyclonedx', 'spdx', 'summary'];

    /** A release name of releases/ (what `cipi deploy <app> --releases` lists). */
    public const RELEASE_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/';

    public function __construct(
        protected CipiCliService $cli,
        protected CipiVersionService $version,
    ) {}

    /** The `cipi app sbom` command for validated input. */
    public static function command(string $app, string $format = 'cyclonedx', bool $dev = false, ?string $release = null): string
    {
        $cmd = 'app sbom ' . escapeshellarg($app) . ($format === 'summary' ? ' --json' : ' --format=' . $format);
        if ($dev) {
            $cmd .= ' --dev';
        }
        if ($release !== null && $release !== '') {
            $cmd .= ' --release=' . escapeshellarg($release);
        }

        return $cmd;
    }

    /** Error for input that cannot be asked of the CLI, or null. */
    public static function inputError(string $format, ?string $release): ?string
    {
        if (! in_array($format, self::FORMATS, true)) {
            return 'format: cyclonedx, spdx or summary';
        }
        if ($release !== null && $release !== '' && (preg_match(self::RELEASE_PATTERN, $release) !== 1 || str_contains($release, '..'))) {
            return 'release: a release name of the app (cipi deploy <app> --releases)';
        }

        return null;
    }

    /**
     * The document, decoded.
     *
     * @return array<string, mixed>
     *
     * @throws \RuntimeException on an older core or a CLI failure (its message)
     */
    public function document(string $app, string $format = 'cyclonedx', bool $dev = false, ?string $release = null): array
    {
        $this->version->require(self::MIN_CIPI, 'The SBOM of an app');

        $result = $this->cli->run(self::command($app, $format, $dev, $release));
        $output = (string) ($result['output'] ?? '');
        if (($result['exit_code'] ?? 1) !== 0) {
            throw new \RuntimeException(self::firstLine($output, 'cipi app sbom failed'));
        }
        $decoded = CipiAppJitService::decode($output);
        $expected = match ($format) {
            'cyclonedx' => 'bomFormat',
            'spdx' => 'spdxVersion',
            default => 'components',
        };
        if ($decoded === null || ! array_key_exists($expected, $decoded)) {
            throw new \RuntimeException('cipi app sbom returned no document (Cipi CLI ≥ ' . self::MIN_CIPI . ' required)');
        }

        return $decoded;
    }

    /** `<app>-<release>.cdx.json` / `.spdx.json` / `.sbom.json`, for a download. */
    public static function filename(string $app, array $document, string $format): string
    {
        $release = match ($format) {
            'cyclonedx' => self::cdxProperty($document, 'cipi:release'),
            'spdx' => preg_replace('/^' . preg_quote($app, '/') . '-/', '', (string) ($document['name'] ?? '')),
            default => (string) ($document['release'] ?? ''),
        };
        $release = preg_match(self::RELEASE_PATTERN, (string) $release) === 1 ? $release : 'current';
        $ext = ['cyclonedx' => 'cdx.json', 'spdx' => 'spdx.json'][$format] ?? 'sbom.json';

        return "{$app}-{$release}.{$ext}";
    }

    /** The media type of each format (CycloneDX and SPDX register their own). */
    public static function contentType(string $format): string
    {
        return match ($format) {
            'cyclonedx' => 'application/vnd.cyclonedx+json',
            'spdx' => 'application/spdx+json',
            default => 'application/json',
        };
    }

    private static function cdxProperty(array $document, string $name): string
    {
        foreach ((array) ($document['metadata']['component']['properties'] ?? []) as $p) {
            if (is_array($p) && ($p['name'] ?? null) === $name) {
                return (string) ($p['value'] ?? '');
            }
        }

        return '';
    }

    /** The CLI's `[ERROR]` line, else its first line. */
    private static function firstLine(string $output, string $fallback): string
    {
        $plain = trim((string) preg_replace('/\x1b\[[0-9;]*m/', '', $output));
        if (preg_match('/^\[ERROR\]\s*(.+)$/m', $plain, $m)) {
            return trim($m[1]);
        }

        return $plain !== '' ? mb_substr((string) strtok($plain, "\n"), 0, 300) : $fallback;
    }
}
