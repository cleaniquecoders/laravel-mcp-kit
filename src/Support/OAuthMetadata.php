<?php

namespace CleaniqueCoders\LaravelMcpKit\Support;

use Laravel\Mcp\Server\Registrar;

/**
 * The OAuth discovery documents laravel/mcp serves, with the kit's extra
 * scopes in `scopes_supported`.
 *
 * laravel/mcp's Registrar hardcodes `scopes_supported: [mcp:use]`. A client
 * that asks for `offline_access` (ChatGPT does, to get a refresh token) reads
 * that list, so the kit re-serves the same metadata with the scope added.
 * Extends the Registrar only to reuse its (protected, static) builders.
 */
class OAuthMetadata extends Registrar
{
    public const OFFLINE_ACCESS = 'offline_access';

    /**
     * Scopes the kit registers on Passport, beyond laravel/mcp's `mcp:use`.
     *
     * @return array<string, string>
     */
    public static function scopeDescriptions(): array
    {
        return config('mcp-kit.web.oauth.offline_access', true)
            ? [self::OFFLINE_ACCESS => 'Stay connected (refresh token)']
            : [];
    }

    /**
     * @return list<string>
     */
    public static function scopes(): array
    {
        return [self::OAUTH_SCOPE, ...array_keys(self::scopeDescriptions())];
    }

    /**
     * @return array<string, mixed>
     */
    public static function authorizationServer(string $oauthPrefix = 'oauth'): array
    {
        return ['scopes_supported' => self::scopes()] + static::authorizationServerMetadata($oauthPrefix);
    }

    /**
     * @return array<string, mixed>
     */
    public static function protectedResource(string $path = ''): array
    {
        return ['scopes_supported' => self::scopes()] + static::protectedResourceMetadata($path);
    }
}
