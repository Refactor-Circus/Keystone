<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Mcp;

use Closure;
use Laravel\Mcp\Server\Tool as McpTool;
use RefactorCircus\Keystone\Packages\Package;

/**
 * What other packages add to every package's MCP server: extra tools,
 * instructions and tool descriptions. Fill it from a provider's boot():
 *
 *     $this->app->make(McpHooks::class)
 *         ->tools(fn (Package $package): array => [new PackageReportTool($package->key)])
 *         ->instructions(fn (Package $package): ?string => $published[$package->key] ?? null)
 *         ->description(fn (Tool $tool, Package $package): ?string => $overrides[$tool->name()] ?? null);
 *
 * `Mcp\Server::createContext()` and `Mcp\Tool::description()` ask these
 * callbacks for the package that owns the server or tool; a server or tool
 * no package owns never asks them.
 *
 * - Callbacks run on every MCP request: tools and instructions once per
 *   request, descriptions on every `tools/list`, once per tool. Keep them
 *   cheap; nothing is memoized.
 * - A hook tool whose name is already on the server (declared, or added by
 *   an earlier callback) is skipped and reported; the first one wins.
 * - A callback that throws is reported, and the server serves its declared
 *   tools, instructions or description instead.
 * - A description callback must not call `$tool->description()`, which asks
 *   the callbacks again and recurses; use `$tool->name()`.
 */
final class McpHooks
{
    /**
     * @var list<Closure(Package): iterable<McpTool|class-string<McpTool>>>
     */
    private array $tools = [];

    /**
     * @var list<Closure(Package): ?string>
     */
    private array $instructions = [];

    /**
     * @var list<Closure(Tool, Package): ?string>
     */
    private array $descriptions = [];

    /**
     * Add tools to every package's server: inside its tool search group when
     * it has one, else next to its declared tools.
     *
     * @param  Closure(Package): iterable<McpTool|class-string<McpTool>>  $tools
     */
    public function tools(Closure $tools): self
    {
        $this->tools[] = $tools;

        return $this;
    }

    /**
     * Replace a package server's declared instructions; answer null to keep them.
     *
     * @param  Closure(Package): ?string  $instructions
     */
    public function instructions(Closure $instructions): self
    {
        $this->instructions[] = $instructions;

        return $this;
    }

    /**
     * Replace a package tool's declared description; answer null to keep it.
     * Never call `$tool->description()` from the callback.
     *
     * @param  Closure(Tool, Package): ?string  $description
     */
    public function description(Closure $description): self
    {
        $this->descriptions[] = $description;

        return $this;
    }

    /**
     * Every tools callback's tools for the package, in registration order.
     *
     * @return list<McpTool|class-string<McpTool>>
     */
    public function toolsFor(Package $package): array
    {
        $tools = [];

        foreach ($this->tools as $callback) {
            foreach ($callback($package) as $tool) {
                $tools[] = $tool;
            }
        }

        return $tools;
    }

    /**
     * The first non-null answer, in registration order.
     */
    public function instructionsFor(Package $package): ?string
    {
        foreach ($this->instructions as $callback) {
            $instructions = $callback($package);

            if ($instructions !== null) {
                return $instructions;
            }
        }

        return null;
    }

    /**
     * The first non-null answer, in registration order.
     */
    public function descriptionFor(Tool $tool, Package $package): ?string
    {
        foreach ($this->descriptions as $callback) {
            $description = $callback($tool, $package);

            if ($description !== null) {
                return $description;
            }
        }

        return null;
    }
}
