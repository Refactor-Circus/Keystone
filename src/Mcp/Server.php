<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Mcp;

use InvalidArgumentException;
use Laravel\Mcp\Server as McpServer;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Server\Tool as McpTool;
use Laravel\Mcp\Server\Tools\ToolSearch;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use Throwable;

/**
 * Base class for every package's MCP server.
 *
 * A server lists its tools in a `TOOLS` constant, offers them behind
 * ToolSearch, and is named on its package's definition:
 *
 *     public const array TOOLS = [ListProductsTool::class, ...];
 *
 *     protected array $tools = [ToolSearch::class => self::TOOLS];
 *
 * Other packages extend every package's server through `McpHooks`: its tools
 * join the declared ones (inside the tool search group when there is one) and
 * its instructions replace the declared ones. A server no package owns is
 * served exactly as declared.
 */
abstract class Server extends McpServer
{
    public function createContext(): ServerContext
    {
        $package = app(PackageRegistry::class)->for(static::class);

        if ($package === null) {
            return parent::createContext();
        }

        $hooks = app(McpHooks::class);
        $declared = $this->tools;
        $added = $this->hookTools($hooks, $package, $declared);

        // Serve the hook tools for this context only, so the declared list
        // never grows however often the context is built.
        try {
            $this->tools = $this->withHookTools($declared, $added);

            $context = parent::createContext();
        } finally {
            $this->tools = $declared;
        }

        $instructions = $this->hookInstructions($hooks, $package);

        if ($instructions !== null) {
            $context->instructions = $instructions;
        }

        return $context;
    }

    /**
     * The hook tools whose names are still free: declared tools win, then
     * hook tools in registration order. A clash is skipped and reported; a
     * throwing callback is reported and adds nothing.
     *
     * @param  array<int|string, McpTool|class-string<McpTool>|array<int, McpTool|class-string<McpTool>>>  $declared
     * @return list<McpTool|class-string<McpTool>>
     */
    private function hookTools(McpHooks $hooks, Package $package, array $declared): array
    {
        try {
            $candidates = [];

            foreach ($hooks->toolsFor($package) as $tool) {
                $candidates[] = [$tool, self::toolName($tool)];
            }
        } catch (Throwable $exception) {
            report($exception);

            return [];
        }

        if ($candidates === []) {
            return [];
        }

        $taken = [];

        foreach ($declared as $entry) {
            foreach (is_array($entry) ? $entry : [$entry] as $tool) {
                $taken[self::toolName($tool)] = true;
            }
        }

        $added = [];

        foreach ($candidates as [$tool, $name]) {
            if (isset($taken[$name])) {
                report(new InvalidArgumentException(sprintf(
                    'The MCP hook tool [%s] was skipped on [%s]: the server already has a tool with that name.',
                    $name,
                    static::class,
                )));

                continue;
            }

            $taken[$name] = true;
            $added[] = $tool;
        }

        return $added;
    }

    /**
     * The declared tools plus the hook tools: inside the tool search group
     * when the server declares one, else after the declared tools.
     *
     * @param  array<int|string, McpTool|class-string<McpTool>|array<int, McpTool|class-string<McpTool>>>  $declared
     * @param  list<McpTool|class-string<McpTool>>  $added
     * @return array<int|string, McpTool|class-string<McpTool>|array<int, McpTool|class-string<McpTool>>>
     */
    private function withHookTools(array $declared, array $added): array
    {
        if ($added === []) {
            return $declared;
        }

        $group = $declared[ToolSearch::class] ?? null;

        if (is_array($group)) {
            $declared[ToolSearch::class] = [...array_values($group), ...$added];

            return $declared;
        }

        return [...$declared, ...$added];
    }

    /**
     * The hooks' instructions for the package; null keeps the declared ones,
     * and so does a throwing callback, which is reported.
     */
    private function hookInstructions(McpHooks $hooks, Package $package): ?string
    {
        try {
            return $hooks->instructionsFor($package);
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /**
     * @param  McpTool|class-string<McpTool>  $tool
     */
    private static function toolName(McpTool|string $tool): string
    {
        return (is_string($tool) ? app($tool) : $tool)->name();
    }
}
