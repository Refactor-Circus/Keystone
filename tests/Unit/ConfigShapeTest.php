<?php

declare(strict_types=1);

use PHPUnit\Framework\AssertionFailedError;
use RefactorCircus\Keystone\Testing\ConfigShape;

function shapedConfigPath(): string
{
    return dirname(__DIR__).'/config/acme.php';
}

/**
 * The fixture config as it reads outside a local environment.
 *
 * @return array<string, mixed>
 */
function shapedConfig(): array
{
    /** @var array<string, mixed> $config */
    $config = require shapedConfigPath();

    return $config;
}

it('passes a config file that follows the suite pattern, under a local and a non-local APP_ENV', function (): void {
    ConfigShape::assertFollowsSuitePattern('acme', shapedConfigPath());

    expect(ConfigShape::violations('acme', shapedConfigPath()))->toBe([]);
});

it('passes the evaluated config against the current APP_ENV', function (): void {
    expect(ConfigShape::violations('acme', shapedConfig()))->toBe([]);
});

it('restores APP_ENV after evaluating a config file', function (): void {
    $before = getenv('APP_ENV');

    ConfigShape::violations('acme', shapedConfigPath());

    expect(getenv('APP_ENV'))->toBe($before);
});

it('fails the test and names every departure', function (): void {
    $config = shapedConfig();
    $config['routes']['enabled'] = false;

    ConfigShape::assertFollowsSuitePattern('acme', $config);
})->throws(AssertionFailedError::class, '[acme.routes.enabled] must be true by default');

it('requires the shared sections every package has', function (): void {
    $config = shapedConfig();
    unset($config['routes'], $config['policies'], $config['mcp']['local']);

    expect(ConfigShape::violations('acme', $config))
        ->toContain('[acme.routes] is missing.')
        ->toContain('[acme.policies] is missing.')
        ->toContain('[acme.mcp.local] is missing.');
});

it('requires the shared sections in the suite order', function (): void {
    $config = shapedConfig();
    $config = ['authorization' => $config['authorization'], ...array_diff_key($config, ['authorization' => true])];

    expect(ConfigShape::violations('acme', $config))
        ->toContain('The shared sections are listed as [authorization, routes, mcp, policies, audit, cortex]; list them as [routes, mcp, authorization, policies, audit, cortex].');
});

it('requires every switch on by default and local MCP to follow APP_ENV', function (): void {
    $config = shapedConfig();
    $config['mcp']['web']['enabled'] = 'true';
    $config['mcp']['local']['enabled'] = true;
    $config['authorization']['enabled'] = false;
    $config['audit']['enabled'] = false;
    $config['cortex']['enabled'] = false;

    expect(ConfigShape::violations('acme', $config))->toBe([
        '[acme.mcp.web.enabled] must be true by default, a boolean; it is "true".',
        '[acme.mcp.local.enabled] must be false while APP_ENV is not local, a boolean; it is true.',
        '[acme.authorization.enabled] must be true by default, a boolean; it is false.',
        '[acme.audit.enabled] must be true by default, a boolean; it is false.',
        '[acme.cortex.enabled] must be true by default, a boolean; it is false.',
    ]);
});

it('refuses a plain authorization bool', function (): void {
    $config = shapedConfig();
    $config['authorization'] = true;

    expect(ConfigShape::violations('acme', $config))->toBe(['[acme.authorization] must be an array, not bool.']);
});

it('requires auth:api on routes and web MCP', function (): void {
    $config = shapedConfig();
    $config['routes']['middleware'] = ['api'];
    $config['mcp']['web']['middleware'] = [];

    expect(ConfigShape::violations('acme', $config))->toBe([
        "[acme.routes.middleware] must include 'auth:api'.",
        "[acme.mcp.web.middleware] must include 'auth:api'.",
    ]);
});

it('requires the MCP route and handle named after the config key', function (): void {
    $config = shapedConfig();
    $config['routes']['prefix'] = '';
    $config['mcp']['web']['route'] = 'mcp';
    $config['mcp']['local']['handle'] = 'other';

    expect(ConfigShape::violations('acme', $config))->toBe([
        '[acme.routes.prefix] must be a non-empty string.',
        "[acme.mcp.web.route] must be 'mcp/acme'; it is 'mcp'.",
        "[acme.mcp.local.handle] must be 'acme'; it is 'other'.",
    ]);
});

it('leaves audit, cortex and abilities optional', function (): void {
    $config = shapedConfig();
    unset($config['audit'], $config['cortex']);
    $config = [...array_slice($config, 0, 4, true), 'abilities' => [], ...array_slice($config, 4, null, true)];

    expect(ConfigShape::violations('acme', $config))->toBe([]);
});

it('refuses policies that are not a map', function (): void {
    $config = shapedConfig();
    $config['policies'] = 'none';

    expect(ConfigShape::violations('acme', $config))->toBe(['[acme.policies] must be an array of model => policy classes.']);
});
