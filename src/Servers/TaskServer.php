<?php

namespace CleaniqueCoders\LaravelMcpKit\Servers;

use Laravel\Mcp\Schema\Icon;
use Laravel\Mcp\Schema\Implementation;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\ServerContext;

/**
 * The MCP server: a registry of primitives (tools, resources, prompts)
 * plus a set of #[Instructions] that orient the agent.
 *
 * Good instructions are worth as much as good tools — they tell the
 * agent the conventions (uuid not id), the workflow (read-first), and the
 * safety rules (writes wait for the gate) so it behaves well by default.
 */
#[Name('mcp-kit')]
#[Version('1.1.0')]
#[Instructions(<<<'INSTRUCTIONS'
MCP Kit — a Laravel MCP server: a reference task domain plus a generic ops
toolbox (identity, health, logs, jobs, and — when the packages are installed —
audits, tokens, RBAC and activity).

Conventions:
- Identify records by their public `uuid` / `id`, never an internal numeric id
  the kit hides.
- Every tool is gated by an ability on your token's user. An unauthorized tool
  returns an error, not partial data.
- Task status flows: open → in_progress → done.

Workflow:
- Orient first. Call `whoami` and `list_my_abilities` to learn who you are and
  what you may do, then read with list_tasks / get_task / system_health /
  tail_logs before proposing anything.
- Tools WITHOUT a read-only annotation (create_task, complete_task,
  retry_failed_job, issue/revoke_mcp_token) CHANGE STATE. Propose the change,
  then wait for human approval before calling them.
- The triage_runbook and support_runbook prompts encode the full read-first,
  human-gated flow.
INSTRUCTIONS)]
class TaskServer extends Server
{
    /**
     * Build the registry in boot() (not as static arrays) so Tier-2 tools can
     * auto-register based on which packages the host has installed. See
     * {@see ToolRegistry}.
     */
    protected function boot(): void
    {
        $this->tools = ToolRegistry::tools();
        $this->resources = ToolRegistry::resources();
        $this->prompts = ToolRegistry::prompts();
    }

    /**
     * Give the connector the app's name, description, website and logo
     * (`mcp-kit.server.*`). laravel/mcp's own createContext() only passes
     * name, version and icons, so without this a host shows "mcp-kit" and
     * a blank tile.
     */
    public function createContext(): ServerContext
    {
        $context = parent::createContext();
        $icons = self::configuredIcons();

        $context->implementation = new Implementation(
            name: $context->implementation->name,
            version: $context->implementation->version,
            title: config('mcp-kit.server.title') ?: config('app.name'),
            description: config('mcp-kit.server.description') ?: null,
            icons: $icons !== [] ? $icons : $context->implementation->icons,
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
            ['src' => 'apple-touch-icon.png', 'mimeType' => 'image/png', 'sizes' => ['180x180']],
            ['src' => 'favicon.svg', 'mimeType' => 'image/svg+xml', 'sizes' => ['any']],
        ])->filter(fn (array $icon): bool => is_file(public_path($icon['src'])))->values()->all();

        return array_map(
            fn (array $icon): Icon => Icon::from($icon['src'], $icon['mimeType'] ?? null, $icon['sizes'] ?? []),
            $icons,
        );
    }
}
