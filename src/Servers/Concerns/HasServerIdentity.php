<?php

namespace CleaniqueCoders\LaravelMcpKit\Servers\Concerns;

use CleaniqueCoders\LaravelMcpKit\Servers\TaskServer;
use Laravel\Mcp\Schema\Icon;
use Laravel\Mcp\Schema\Implementation;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\ServerContext;

/**
 * Give a server the app's title, description, website and logo
 * (`mcp-kit.server.*`). laravel/mcp's own createContext() only passes name,
 * version and icons, so without this a host shows the technical name and a
 * blank tile. Use it on your own server class; {@see TaskServer} does.
 *
 * @phpstan-require-extends Server
 */
trait HasServerIdentity
{
    public function createContext(): ServerContext
    {
        $context = parent::createContext();
        $icons = $context->implementation->icons;

        // Icons set in config win, then the server's own #[Icon] attributes,
        // then the logo files found in public/.
        if ($icons === [] || config('mcp-kit.server.icons') !== null) {
            $icons = self::configuredIcons() ?: $icons;
        }

        $context->implementation = new Implementation(
            name: $context->implementation->name,
            version: $context->implementation->version,
            title: config('mcp-kit.server.title') ?: config('app.name'),
            description: config('mcp-kit.server.description') ?: null,
            icons: $icons,
            websiteUrl: config('mcp-kit.server.website_url') ?: config('app.url'),
        );

        return $context;
    }

    /**
     * Icons from config, else the app's own logo files that exist in public/.
     *
     * @return list<Icon>
     */
    public static function configuredIcons(): array
    {
        $icons = config('mcp-kit.server.icons') ?? collect([
            ['src' => 'app-icon-512.png', 'mimeType' => 'image/png', 'sizes' => ['512x512']],
            ['src' => 'android-chrome-512x512.png', 'mimeType' => 'image/png', 'sizes' => ['512x512']],
            ['src' => 'apple-touch-icon.png', 'mimeType' => 'image/png', 'sizes' => ['180x180']],
            ['src' => 'favicon.svg', 'mimeType' => 'image/svg+xml', 'sizes' => ['any']],
        ])->filter(fn (array $icon): bool => is_file(public_path($icon['src'])))->values()->all();

        return array_map(
            fn (array $icon): Icon => Icon::from($icon['src'], $icon['mimeType'] ?? null, $icon['sizes'] ?? []),
            $icons,
        );
    }
}
