<?php

use App\Http\Middleware\EnsureMcpScope;
use App\Http\Middleware\EnsurePlanAccess;
use App\Http\Middleware\IdentifyAuthenticatedUser;
use App\Http\Middleware\RecordUserActivity;
use App\Mcp\Servers\SocialMediaServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;

/**
 * Two guards on one endpoint, tried in order.
 *
 * `sanctum` first because it is the path every existing client is already on:
 * the CLI, the SDK, and the seven editor clients in the settings panel all
 * paste a personal access token into an Authorization header, and that must
 * keep working untouched. Sanctum's guard returns null rather than throwing
 * when a bearer token is not one of its own, so an OAuth token simply falls
 * through to `api` (Passport), which is here for browser-driven OAuth clients
 * such as Claude's custom connectors.
 *
 * Scope enforcement has to understand the same split. Passport's CheckToken
 * middleware cannot sit on the shared route because a Sanctum token does not
 * implement Passport's scope contract. EnsureMcpScope checks `mcp:use` only
 * when the guard attached a Passport access token.
 *
 * Every tool call is a POST to this one route, so `throttle:mcp` can only count
 * calls, not tell them apart. The tool that creates posts charges the `publish`
 * budget itself.
 */
Mcp::web('/mcp/social-media', SocialMediaServer::class)
    ->middleware([
        'auth:sanctum,api',
        EnsureMcpScope::class,
        'throttle:mcp',
        IdentifyAuthenticatedUser::class,
        RecordUserActivity::class,
        EnsurePlanAccess::class,
    ]);

/**
 * The discovery and registration endpoints an OAuth client needs to find its
 * way in: protected-resource metadata (RFC 9728), authorization-server
 * metadata (RFC 8414), and dynamic client registration (RFC 7591). The
 * authorize and token endpoints themselves are Passport's, and this metadata
 * points at them by route name.
 *
 * The limit is deliberately loose. Registration writes a row, so it cannot be
 * unbounded, but every request here arrives from the connector vendor's egress
 * addresses rather than the end user's — throttling it tightly per IP would
 * fail the tenth customer to add the connector that minute, not an attacker.
 * What actually contains abuse is `redirect_domains` in config/mcp.php: a
 * client may only be registered against a host we named.
 */
Route::middleware('throttle:mcp-oauth')->group(function (): void {
    Mcp::oauthRoutes();
});
