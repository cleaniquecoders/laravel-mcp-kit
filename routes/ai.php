<?php

use CleaniqueCoders\LaravelMcpKit\Http\Controllers\DownloadExportController;
use CleaniqueCoders\LaravelMcpKit\Servers\TaskServer;
use CleaniqueCoders\LaravelMcpKit\Support\McpToggle;
use CleaniqueCoders\LaravelMcpKit\Support\OAuthMetadata;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Passport\Passport;

/*
|--------------------------------------------------------------------------
| MCP Kit AI routes
|--------------------------------------------------------------------------
|
| This file mirrors how a real app exposes an MCP server (compare with
| the production reference's routes/ai.php). The package loads it for you
| so the demo works out of the box, but in your OWN app you would copy
| this into your routes/ai.php and adjust the middleware.
|
*/

// Master switch (MCP_KIT_ENABLED) AND the runtime toggle (cache-backed) must
// both be on. McpToggle::enabled() folds the env flag in, so flipping the
// toggle off turns the server dark without a redeploy. See Support\McpToggle.
if (! McpToggle::enabled()) {
    return;
}

// Signed, short-lived download endpoint for export artifacts (export_logs and
// any host export_* tool). The signature IS the capability — the `signed`
// middleware rejects tampered/expired URLs before the controller runs. Lives
// at top level because a stdio-produced export still downloads over HTTP.
Route::get(
    trim((string) config('mcp-kit.ops.export.route', 'mcp-kit/exports'), '/').'/{file}',
    DownloadExportController::class
)->middleware('signed')->name('mcp-kit.download');

// STDIO transport — Claude Code runs the server itself as a local process
// (`php artisan mcp:start mcp-kit`). Implicit OS-user trust, no auth.
if (config('mcp-kit.local.enabled', true)) {
    Mcp::local(config('mcp-kit.local.handle', 'mcp-kit'), TaskServer::class);
}

// Streamable HTTP transport — remote clients authenticate.
//
// Guard order matters: when you combine guards, put `sanctum` BEFORE
// `api` (Passport). Passport's token guard strips the Authorization
// header when a bearer token fails JWT validation, so a Sanctum token
// would never reach the sanctum guard if Passport ran first.
if (config('mcp-kit.web.enabled', true)) {
    $oauth = config('mcp-kit.web.oauth.enabled', false)
        && class_exists(Passport::class);

    // OAuth 2.1 discovery (RFC 9728 + RFC 8414) and Dynamic Client
    // Registration (RFC 7591), backed by Passport. Lets header-less
    // connectors (claude.ai) self-register and obtain a token.
    if ($oauth) {
        Mcp::oauthRoutes();

        // Re-serve laravel/mcp's discovery documents with `offline_access` in
        // scopes_supported (its Registrar hardcodes [mcp:use]). Same URIs and
        // names, registered after, so they replace its routes. Skipped when
        // the host serves its own document (laravel/mcp then registers none).
        if (config('mcp-kit.web.oauth.offline_access', true)) {
            // Route::has() reads a name index that is not refreshed yet here.
            $registered = fn (string $name): bool => collect(Route::getRoutes()->getRoutes())
                ->contains(fn ($route) => $route->getName() === $name);

            if ($registered('mcp.oauth.authorization-server')) {
                Route::get('/.well-known/oauth-authorization-server', fn () => response()->json(OAuthMetadata::authorizationServer()))
                    ->name('mcp.oauth.authorization-server');
            }

            if ($registered('mcp.oauth.protected-resource')) {
                Route::get('/.well-known/oauth-protected-resource', fn () => response()->json(OAuthMetadata::protectedResource()))
                    ->name('mcp.oauth.protected-resource');
            }

            Route::get('/.well-known/oauth-authorization-server/{path}', fn () => response()->json(OAuthMetadata::authorizationServer()))
                ->where('path', '.*')
                ->name('mcp.oauth.authorization-server.nested');

            Route::get('/.well-known/oauth-protected-resource/{path}', fn (string $path) => response()->json(OAuthMetadata::protectedResource($path)))
                ->where('path', '.*')
                ->name('mcp.oauth.protected-resource.nested');
        }

        // oauthRoutes() registers the two OAuth discovery documents but not
        // OpenID Connect discovery. Some connectors (and laravel/mcp's own
        // client) still probe /.well-known/openid-configuration; alias it to
        // the authorization-server metadata so hosts don't need a reverse-proxy
        // redirect. 308 preserves the request for clients that follow it.
        if (config('mcp-kit.web.oauth.openid_configuration', true)) {
            Route::get(
                '/.well-known/openid-configuration',
                fn () => redirect()->route('mcp.oauth.authorization-server', [], 308)
            )->name('mcp-kit.openid-configuration');
        }
    }

    // Compute the guard stack unless the host overrode it. With OAuth on
    // we accept either a Sanctum token or a Passport token — `sanctum`
    // first, for the header-stripping reason above.
    $middleware = config('mcp-kit.web.middleware') ?? [
        $oauth ? 'auth:sanctum,api' : 'auth:sanctum',
        'throttle:'.config('mcp-kit.web.throttle', '60,1'),
    ];

    Mcp::web(config('mcp-kit.web.path', 'mcp/tasks'), TaskServer::class)
        ->middleware($middleware)
        ->name('mcp-kit.tasks');
}
