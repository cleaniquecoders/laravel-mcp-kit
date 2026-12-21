<?php

use CleaniqueCoders\LaravelMcpKit\Tests\Fixtures\User;
use Illuminate\Support\Facades\Artisan;

/**
 * ChatGPT asks for `offline_access` to get a refresh token. Passport refuses
 * a scope it does not know, so the kit registers it and advertises it.
 */
it('lists offline_access next to mcp:use in both discovery documents', function (string $uri) {
    expect($this->getJson($uri)->assertOk()->json('scopes_supported'))
        ->toBe(['mcp:use', 'offline_access']);
})->with([
    '/.well-known/oauth-authorization-server',
    '/.well-known/oauth-authorization-server/mcp/tasks',
    '/.well-known/oauth-protected-resource',
    '/.well-known/oauth-protected-resource/mcp/tasks',
]);

it('keeps the rest of laravel/mcp\'s metadata', function () {
    $this->getJson('/.well-known/oauth-authorization-server')->assertOk()
        ->assertJsonPath('grant_types_supported', ['authorization_code', 'refresh_token'])
        ->assertJsonPath('token_endpoint', route('passport.token'));

    $this->getJson('/.well-known/oauth-protected-resource/mcp/tasks')->assertOk()
        ->assertJsonPath('resource', url('/mcp/tasks'));
});

it('does not refuse an authorize request asking for offline_access', function () {
    Artisan::call('passport:keys', ['--force' => true]);
    $user = User::create(['email' => 'farah@example.test', 'grants' => ['view']]);

    $clientId = $this->postJson('/oauth/register', [
        'client_name' => 'ChatGPT',
        'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback'],
    ])->assertCreated()->json('client_id');

    $this->actingAs($user)
        ->get('/oauth/authorize?'.http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => 'https://claude.ai/api/mcp/auth_callback',
            'response_type' => 'code',
            'scope' => 'mcp:use offline_access',
            'state' => 's',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', str_repeat('v', 64), true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ]))
        ->assertOk()
        ->assertSee('Authorization Request');
});

it('still points a 401 at the protected-resource metadata', function () {
    Artisan::call('passport:keys', ['--force' => true]);

    $header = $this->postJson(route('mcp-kit.tasks'), ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])
        ->assertUnauthorized()
        ->headers->get('WWW-Authenticate');

    expect($header)->toContain('resource_metadata="'.route('mcp.oauth.protected-resource.nested', ['path' => 'mcp/tasks']));
    $this->getJson(route('mcp.oauth.protected-resource.nested', ['path' => 'mcp/tasks']))
        ->assertOk()->assertJsonPath('scopes_supported', ['mcp:use', 'offline_access']);
});
