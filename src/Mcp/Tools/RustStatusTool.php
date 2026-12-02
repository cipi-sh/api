<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Services\CipiRustCliService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Laravel\Mcp\Server\Tool;

#[Description('The Rust toolchain Laravel Rust apps are compiled with: the server\'s stable Rust, the toolchains an app pins with rust-toolchain.toml, and each Laravel Rust app with its queue worker, scheduler, Inertia SSR, Reverb and toolchain (cipi rust status --json). Requires Cipi CLI ≥ 5.23.0.')]
#[IsReadOnly]
class RustStatusTool extends Tool
{
    public function __construct(
        protected CipiRustCliService $rust,
    ) {}

    public function handle(Request $request): Response
    {
        try {
            return Response::text(json_encode($this->rust->status(), JSON_PRETTY_PRINT));
        } catch (\RuntimeException $e) {
            return Response::text('Error: ' . $e->getMessage());
        }
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
