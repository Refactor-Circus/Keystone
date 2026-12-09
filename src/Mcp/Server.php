<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Mcp;

use Laravel\Mcp\Server as McpServer;

/**
 * Base class for every package's MCP server.
 *
 * A server lists its tools in a `TOOLS` constant, offers them behind
 * ToolSearch, and is named on its package's definition:
 *
 *     public const array TOOLS = [ListProductsTool::class, ...];
 *
 *     protected array $tools = [ToolSearch::class => self::TOOLS];
 */
abstract class Server extends McpServer
{
    //
}
