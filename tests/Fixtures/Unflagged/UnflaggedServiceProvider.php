<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Tests\Fixtures\Unflagged;

use Illuminate\Support\Facades\Route;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Support\PackageServiceProvider;
use RefactorCircus\Keystone\Tests\Fixtures\Acme\Mcp\AcmeServer;

/**
 * A package that declares no feature: its config switches decide, with or
 * without Pennant.
 */
final class UnflaggedServiceProvider extends PackageServiceProvider
{
    protected function definition(): Package
    {
        return Package::make('unflagged', __NAMESPACE__)->server(AcmeServer::class);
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
