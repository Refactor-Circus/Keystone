<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Tests\Fixtures\Closed;

use Illuminate\Support\Facades\Route;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Support\PackageServiceProvider;

/**
 * A package whose tests turn its routes off (`closed.routes.enabled` false).
 * It loads a route through both call forms, its own group and the group of
 * the package given, so both can be shown to load nothing while it is off.
 */
final class ClosedServiceProvider extends PackageServiceProvider
{
    protected function definition(): Package
    {
        return Package::make('closed', __NAMESPACE__);
    }

    public function register(): void
    {
        $this->registerPackage();
    }

    public function boot(): void
    {
        $this->loadApiRoutesFrom(function (): void {
            Route::get('ping', fn (): array => ['package' => 'closed'])->name('ping');
        });

        $this->loadApiRoutesFrom(function (): void {
            Route::get('pong', fn (): array => ['package' => 'closed'])->name('pong');
        }, $this->package());
    }
}
