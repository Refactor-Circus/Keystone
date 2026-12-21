<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Mcp;

use Closure;
use RefactorCircus\Keystone\Packages\Package;

/**
 * What other packages may change on every package's MCP server: the text,
 * never the capabilities. Fill it from a provider's boot():
 *
 *     $this->app->make(McpHooks::class)
 *         ->instructions(fn (Package $package): ?string => $published[$package->key] ?? null)
 *         ->description(fn (Tool $tool, Package $package): ?string => $overrides[$tool->name()] ?? null);
 *
 * There is no tools hook: a package's server serves exactly the tools it
 * declares, and a sibling's tool reaches it only when the owning package
 * declares it.
 *
 * `Mcp\Server::createContext()` and `Mcp\Tool::description()` ask these
 * callbacks for the package that owns the server or tool; a server or tool
 * no package owns never asks them.
 *
 * - Callbacks run on every MCP request: instructions once per request,
 *   descriptions on every `tools/list`, once per tool. Keep them cheap;
 *   nothing is memoized.
 * - A callback that throws is reported, and the server serves its declared
 *   instructions or description instead.
 * - A description callback must not call `$tool->description()`, which asks
 *   the callbacks again and recurses; use `$tool->name()`.
 */
final class McpHooks
{
    /**
     * @var list<Closure(Package): ?string>
     */
    private array $instructions = [];

    /**
     * @var list<Closure(Tool, Package): ?string>
     */
    private array $descriptions = [];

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
