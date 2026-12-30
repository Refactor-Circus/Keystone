<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Tests;

use Illuminate\Support\Facades\Http;
use Laravel\Mcp\Server\McpServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use RefactorCircus\Keystone\KeystoneServiceProvider;
use RefactorCircus\Keystone\Tests\Fixtures\Acme\AcmeServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    /**
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            McpServiceProvider::class,
            KeystoneServiceProvider::class,
            AcmeServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('acme', [
            'routes' => ['enabled' => true, 'prefix' => 'acme', 'middleware' => ['api']],
            'mcp' => [
                'web' => ['enabled' => true, 'route' => 'mcp/acme', 'middleware' => []],
                'local' => ['enabled' => true, 'handle' => 'acme'],
            ],
            // Acme's tests call its routes and tools as a guest; the tests
            // that check authorization turn it back on.
            'authorization' => ['enabled' => false],
        ]);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadLaravelMigrations();
        $this->loadMigrationsFrom(__DIR__.'/Fixtures/migrations');
    }
}
