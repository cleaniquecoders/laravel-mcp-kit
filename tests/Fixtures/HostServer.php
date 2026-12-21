<?php

namespace CleaniqueCoders\LaravelMcpKit\Tests\Fixtures;

use CleaniqueCoders\LaravelMcpKit\Servers\Concerns\HasServerIdentity;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Icon;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * An app's own server class, not the kit's TaskServer.
 */
#[Name('host')]
#[Version('2.0.0')]
#[Icon('https://host.example/own.png')]
class HostServer extends Server
{
    use HasServerIdentity;
}
