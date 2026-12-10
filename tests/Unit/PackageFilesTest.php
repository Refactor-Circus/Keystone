<?php

declare(strict_types=1);

use RefactorCircus\Keystone\Mcp\Server;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Support\PackageServiceProvider;

function packageRoot(): string
{
    return dirname(__DIR__, 2);
}

/**
 * @return array<string, mixed>
 */
function composerManifest(): array
{
    /** @var array<string, mixed> $manifest */
    $manifest = json_decode((string) file_get_contents(packageRoot().'/composer.json'), true, 512, JSON_THROW_ON_ERROR);

    return $manifest;
}

it('no longer ships the audit, history and agent runtime classes', function (string $class): void {
    $fqcn = 'RefactorCircus\\Keystone\\'.$class;
    $path = packageRoot().'/src/'.str_replace('\\', '/', $class).'.php';

    expect(class_exists($fqcn))->toBeFalse()
        ->and(interface_exists($fqcn))->toBeFalse()
        ->and(file_exists($path))->toBeFalse();
})->with([
    'Audit\AuditHooks',
    'Audit\History',
    'Audit\NullAuditTrail',
    'Audit\Contracts\AuditTrail',
    'Audit\Contracts\Auditable',
    'Audit\Data\AuditEntry',
    'Audit\Data\AuditFilter',
    'Audit\Data\AuditPage',
    'Contracts\UnauditedActionEvent',
    'Cortex\CortexIntegration',
    'Http\Controllers\HistoryController',
    'Http\Requests\ListHistoryRequest',
    'Mcp\Requests\ListHistoryMcpRequest',
    'Mcp\Tools\ListHistoryTool',
]);

it('has no Audit or Cortex source folder', function (string $folder): void {
    expect(file_exists(packageRoot().'/src/'.$folder))->toBeFalse();
})->with(['Audit', 'Cortex']);

it('no longer has the audit, history and agent runtime methods', function (string $class, string $method): void {
    expect(method_exists($class, $method))->toBeFalse();
})->with([
    [Package::class, 'audits'],
    [Package::class, 'authorizeHistory'],
    [Package::class, 'decidesHistory'],
    [Package::class, 'allowsHistory'],
    [PackageServiceProvider::class, 'registerCortex'],
    [PackageServiceProvider::class, 'loadHistoryRoutes'],
    [Server::class, 'withoutHistory'],
]);

it('keeps no history rule on the package', function (): void {
    expect(property_exists(Package::class, 'historyCheck'))->toBeFalse();
});

it('neither requires nor suggests laravel/ai', function (string $section): void {
    /** @var array<string, string> $packages */
    $packages = composerManifest()[$section] ?? [];

    expect($packages)->not->toHaveKey('laravel/ai');
})->with(['require', 'require-dev', 'suggest']);

it('aliases the main branch as 3.0.x-dev', function (): void {
    expect(data_get(composerManifest(), 'extra.branch-alias.dev-main'))->toBe('3.0.x-dev');
});

it('has no static analysis exception for the agent runtime', function (): void {
    $config = (string) file_get_contents(packageRoot().'/phpstan.neon.dist');

    expect($config)->not->toContain('RefactorCircus\\\\Cortex')
        ->and($config)->not->toContain('src/Cortex');
});
