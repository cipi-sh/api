<?php

namespace CipiApi\Http\Controllers;

use CipiApi\Services\CipiPanelAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

/** GET /access-commands — may this panel give access to the server (Cipi ≥ 6.1.0). Changed from the server's shell only. */
class PanelAccessController extends Controller
{
    public function __construct(
        protected CipiPanelAccessService $access,
    ) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->access->state()], 200);
    }
}
