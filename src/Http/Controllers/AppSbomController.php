<?php

namespace CipiApi\Http\Controllers;

use CipiApi\Services\CipiAppSbomService;
use CipiApi\Services\CipiValidationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * `GET /apps/{name}/sbom` (Cipi CLI ≥ 5.29.0): what the live release of an app
 * — or one kept in releases/ — is made of. CycloneDX and SPDX come back as the
 * document itself, with their own media type (`download=1`: as an attachment);
 * `summary` as `{data: …}`, like every other route. Synchronous, read-only.
 */
class AppSbomController extends Controller
{
    public function __construct(
        protected CipiAppSbomService $sbom,
        protected CipiValidationService $validator,
    ) {}

    public function show(Request $request, string $name): JsonResponse
    {
        if (! $this->validator->appExists($name)) {
            return response()->json(['error' => "App '{$name}' not found"], 404);
        }

        $format = strtolower((string) $request->query('format', 'cyclonedx'));
        $format = $format === 'cdx' ? 'cyclonedx' : $format;
        $release = $request->query('release');
        $release = is_string($release) && $release !== '' ? $release : null;
        if ($err = CipiAppSbomService::inputError($format, $release)) {
            return response()->json(['error' => $err], 422);
        }
        $dev = filter_var($request->query('dev', false), FILTER_VALIDATE_BOOLEAN);

        try {
            $doc = $this->sbom->document($name, $format, $dev, $release);
        } catch (\RuntimeException $e) {
            $msg = $e->getMessage();
            // An app never deployed, or a release that is not there: the app's state, not the server's.
            $status = str_contains($msg, 'no live release') || str_contains($msg, 'has no release') ? 409 : 503;

            return response()->json(['error' => $msg], $status);
        }

        if ($format === 'summary') {
            return response()->json(['data' => $doc], 200);
        }

        $response = response()->json($doc, 200, ['Content-Type' => CipiAppSbomService::contentType($format)], JSON_UNESCAPED_SLASHES);
        if (filter_var($request->query('download', false), FILTER_VALIDATE_BOOLEAN)) {
            $response->headers->set('Content-Disposition', 'attachment; filename="' . CipiAppSbomService::filename($name, $doc, $format) . '"');
        }

        return $response;
    }
}
