<?php

use CleaniqueCoders\LaravelMcpKit\Tests\Fixtures\HostServer;
use CleaniqueCoders\LaravelMcpKit\Tests\Fixtures\User;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Laravel\Mcp\Facades\Mcp;

/**
 * What a connector shows a person once connected: the app's name and logo in
 * serverInfo, and each tool's name in words rather than its class name.
 */
function mcpCall(string $method, array $params = []): TestResponse
{
    $user = User::firstOrCreate(['email' => 'nadia@example.test'], ['grants' => ['*', 'view', 'manage']]);
    $token = $user->createToken('mcp-kit')->plainTextToken;

    return test()->withHeader('Authorization', "Bearer {$token}")
        ->postJson(route('mcp-kit.tasks'), ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params]);
}

function initialize(): TestResponse
{
    return mcpCall('initialize', [
        'protocolVersion' => '2025-06-18',
        'capabilities' => [],
        'clientInfo' => ['name' => 'Claude', 'version' => '1'],
    ]);
}

it('names the server after the app, with its website', function () {
    config(['app.name' => 'Acme Books', 'app.url' => 'https://acme.test']);

    initialize()->assertOk()
        ->assertJsonPath('result.serverInfo.name', 'mcp-kit')
        ->assertJsonPath('result.serverInfo.title', 'Acme Books')
        ->assertJsonPath('result.serverInfo.websiteUrl', 'https://acme.test');
});

it('takes title, description and website from mcp-kit.server', function () {
    config([
        'mcp-kit.server.title' => 'Acme',
        'mcp-kit.server.description' => 'Books for small firms.',
        'mcp-kit.server.website_url' => 'https://acme.example',
    ]);

    initialize()->assertOk()
        ->assertJsonPath('result.serverInfo.title', 'Acme')
        ->assertJsonPath('result.serverInfo.description', 'Books for small firms.')
        ->assertJsonPath('result.serverInfo.websiteUrl', 'https://acme.example');
});

it('uses the app logo files that exist as absolute icon urls, PNG first', function () {
    $png = public_path('apple-touch-icon.png');
    $svg = public_path('favicon.svg');
    File::ensureDirectoryExists(public_path());
    File::put($png, 'png');
    File::put($svg, '<svg/>');

    try {
        $icons = initialize()->assertOk()->json('result.serverInfo.icons');
    } finally {
        File::delete([$png, $svg]);
    }

    expect($icons)->toBe([
        ['src' => asset('apple-touch-icon.png'), 'mimeType' => 'image/png', 'sizes' => ['180x180']],
        ['src' => asset('favicon.svg'), 'mimeType' => 'image/svg+xml', 'sizes' => ['any']],
    ]);
});

it('takes icons from config, keeping absolute urls as they are', function () {
    config(['mcp-kit.server.icons' => [
        ['src' => 'https://cdn.example/logo.png', 'mimeType' => 'image/png', 'sizes' => ['512x512']],
        ['src' => 'img/logo.svg', 'mimeType' => 'image/svg+xml'],
    ]]);

    expect(initialize()->assertOk()->json('result.serverInfo.icons'))->toBe([
        ['src' => 'https://cdn.example/logo.png', 'mimeType' => 'image/png', 'sizes' => ['512x512']],
        ['src' => asset('img/logo.svg'), 'mimeType' => 'image/svg+xml'],
    ]);
});

it('gives an app\'s own server the same identity through the trait', function () {
    config([
        'mcp-kit.server.title' => 'Acme',
        'mcp-kit.server.description' => 'Books for small firms.',
        'mcp-kit.server.website_url' => 'https://acme.example',
    ]);
    Mcp::web('mcp/host', HostServer::class);

    $initialize = fn (): TestResponse => $this->postJson('/mcp/host', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'initialize',
        'params' => ['protocolVersion' => '2025-06-18', 'capabilities' => [], 'clientInfo' => ['name' => 'Claude', 'version' => '1']],
    ])->assertOk();

    $initialize()
        ->assertJsonPath('result.serverInfo.name', 'host')
        ->assertJsonPath('result.serverInfo.version', '2.0.0')
        ->assertJsonPath('result.serverInfo.title', 'Acme')
        ->assertJsonPath('result.serverInfo.description', 'Books for small firms.')
        ->assertJsonPath('result.serverInfo.websiteUrl', 'https://acme.example')
        ->assertJsonPath('result.serverInfo.icons.0.src', 'https://host.example/own.png');

    config(['mcp-kit.server.icons' => [['src' => 'https://cdn.example/logo.png']]]);

    $initialize()->assertJsonPath('result.serverInfo.icons', [['src' => 'https://cdn.example/logo.png']]);
});

it('titles each tool with its name in words', function () {
    $titles = collect(mcpCall('tools/list')->assertOk()->json('result.tools'))->pluck('title', 'name');

    expect($titles->only(['whoami', 'tail_logs', 'list_failed_jobs', 'create_task'])->all())->toEqual([
        'whoami' => 'Whoami',
        'tail_logs' => 'Tail logs',
        'list_failed_jobs' => 'List failed jobs',
        'create_task' => 'Create task',
    ]);
});
