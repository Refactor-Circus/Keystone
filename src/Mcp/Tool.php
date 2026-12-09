<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Mcp;

use Laravel\Mcp\Server\Tool as McpTool;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;

/**
 * Base class for every package's MCP tools.
 *
 * A tool does nothing but hand its request to `persist()`. All behaviour lives
 * in the Action the request wraps, which the HTTP surface calls too.
 */
abstract class Tool extends McpTool
{
    /**
     * The package this tool belongs to.
     */
    protected function package(): Package
    {
        return app(PackageRegistry::class)->forOrFail(static::class);
    }
}
