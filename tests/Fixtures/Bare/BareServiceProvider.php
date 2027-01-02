<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Tests\Fixtures\Bare;

use Illuminate\Support\Facades\Route;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Support\PackageServiceProvider;
use RefactorCircus\Keystone\Tests\Fixtures\Acme\Mcp\AcmeServer;

/**
 * A package whose config may leave out every shared switch, to show the hard
 * defaults Keystone falls back to.
 */
final class BareServiceProvider extends PackageServiceProvider
{
    protected function definition(): Package
    {
        return Package::make('bare', __NAMESPACE__)->server(AcmeServer::class)
            ->feature('api', config: 'routes.enabled', default: true)
            ->feature('mcp', config: 'mcp.web.enabled', default: true);
    }

    public function register(): void
    {
        $this->registerPackage();
    }

    public function boot(): void
    {
        $this->registerMcpServer();
        $this->loadApiRoutesFrom(function (): void {
            Route::get('ping', fn (): array => ['authorizes' => $this->authorizes()])->name('ping');
        });
    }
}
