<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Services\CipiSslCaService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Laravel\Mcp\Server\Tool;

#[Description('Show the certificate authorities of a private network: where new certificates are asked for (Let\'s Encrypt, or an ACME server of your own — step-ca, Vault PKI, EJBCA — with whether it answers and the certificates it issued) and the CAs of your own this server trusts besides the public ones (cipi ssl acme, cipi ssl trust). Read-only: trusting a CA or changing the ACME server is done with the REST API or the panel. Requires Cipi CLI ≥ 5.33.0.')]
#[IsReadOnly]
class SslCaShowTool extends Tool
{
    public function __construct(
        protected CipiSslCaService $ca,
    ) {}

    public function handle(Request $request): Response
    {
        try {
            return Response::text(json_encode([
                'acme' => $this->ca->acmeShow(),
                'trusted' => $this->ca->trustList(),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } catch (\RuntimeException $e) {
            return Response::text('Error: '.$e->getMessage());
        }
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
