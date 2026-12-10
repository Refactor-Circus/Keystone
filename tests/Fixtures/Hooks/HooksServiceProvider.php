<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Tests\Fixtures\Hooks;

use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Support\PackageServiceProvider;
use RefactorCircus\Keystone\Tests\Fixtures\Hooks\Mcp\SearchServer;

/**
 * A second package, whose server offers its tools behind tool search, so the
 * MCP hooks can be checked on both server shapes and across packages.
 */
final class HooksServiceProvider extends PackageServiceProvider
{
    protected function definition(): Package
    {
        return Package::make('hooks', __NAMESPACE__)->label('Hooks')->server(SearchServer::class);
    }

    public function register(): void
    {
        $this->registerPackage();
    }
}
