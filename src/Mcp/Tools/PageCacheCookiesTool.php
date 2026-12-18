<?php

namespace CipiApi\Mcp\Tools;

use CipiApi\Services\PageCacheRefusedException;
use CipiApi\Mcp\Support\McpArgValidator;
use CipiApi\Services\CipiPageCacheService;
use CipiApi\Services\CipiValidationService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Set the cookies of its own that keep a request out of an app\'s nginx page cache (cipi cache <app> cookies, Cipi CLI ≥ 5.35.0) — the whole list. For a cookie that changes the page: a currency or a language chosen through one (wmc_current_currency, pll_*). A visitor who sends one reaches PHP and what PHP answers is not kept; the others keep the cached page. Cipi\'s own rules (logins, sessions, carts) always stay. An empty list for none.')]
class PageCacheCookiesTool extends Tool
{
    public function __construct(
        protected CipiPageCacheService $cache,
        protected CipiValidationService $validator,
    ) {}

    public function handle(Request $request): Response
    {
        [$name, $error] = McpArgValidator::requiredString($request, 'name');
        if ($error !== null) {
            return $error;
        }
        if (! $this->validator->appExists($name)) {
            return Response::text("Error: App '{$name}' not found");
        }
        $cookies = $request->get('cookies');
        if (! is_array($cookies)) {
            return Response::text('Error: cookies: the whole list of names (an empty list for none)');
        }
        if ($err = CipiPageCacheService::cookiesError(array_values($cookies))) {
            return Response::text("Error: {$err}");
        }
        if ($this->validator->isNodeApp($name)) {
            return Response::text("Error: '{$name}' is a Node app: its pages come from its own server, and the page cache is written for PHP apps");
        }

        try {
            return Response::text(json_encode($this->cache->cookies($name, array_values($cookies)), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } catch (PageCacheRefusedException|\RuntimeException $e) {
            return Response::text('Error: ' . $e->getMessage());
        }
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('App name')->required(),
            'cookies' => $schema->array()->items($schema->string())->description('The whole list: letters, digits, _ and -, with a * at the end for every name that starts so (wmc_current_currency, pll_*). 20 at most; an empty list for none.')->required(),
        ];
    }
}
