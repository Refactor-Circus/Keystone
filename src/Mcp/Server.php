<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Mcp;

use Laravel\Mcp\Server as McpServer;
use Laravel\Mcp\Server\ServerContext;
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
 * A server serves exactly the tools it declares: no other package can add
 * one. A sibling package's tool reaches it only when this package declares
 * it. Other packages may replace the server's instructions through
 * `McpHooks`; a server no package owns is served exactly as declared.
 */
abstract class Server extends McpServer
{
    public function createContext(): ServerContext
    {
        $context = parent::createContext();
        $package = app(PackageRegistry::class)->for(static::class);

        if ($package === null) {
            return $context;
        }

        $instructions = $this->hookInstructions(app(McpHooks::class), $package);

        if ($instructions !== null) {
            $context->instructions = $instructions;
        }

        return $context;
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
}
