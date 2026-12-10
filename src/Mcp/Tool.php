<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Mcp;

use Laravel\Mcp\Server\Tool as McpTool;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use Throwable;

/**
 * Base class for every package's MCP tools.
 *
 * A tool does nothing but hand its request to `persist()`. All behaviour lives
 * in the Action the request wraps, which the HTTP surface calls too.
 */
abstract class Tool extends McpTool
{
    /**
     * The first non-null answer of the `McpHooks::description()` callbacks,
     * else the declared description. A tool no package owns never asks them,
     * and a throwing callback is reported and the declared description kept.
     *
     * A description callback must not call `description()` on the tool it is
     * given: that asks the callbacks again and recurses. Use `name()`.
     */
    public function description(): string
    {
        $package = app(PackageRegistry::class)->for(static::class);

        if ($package === null) {
            return parent::description();
        }

        try {
            $description = app(McpHooks::class)->descriptionFor($this, $package);
        } catch (Throwable $exception) {
            report($exception);

            $description = null;
        }

        return $description ?? parent::description();
    }

    /**
     * The package this tool belongs to.
     */
    protected function package(): Package
    {
        return app(PackageRegistry::class)->forOrFail(static::class);
    }
}
