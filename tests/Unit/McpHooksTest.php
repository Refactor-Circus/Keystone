<?php

declare(strict_types=1);

use RefactorCircus\Keystone\Mcp\McpHooks;
use RefactorCircus\Keystone\Mcp\Tool;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Tests\Fixtures\Acme\Mcp\Tools\ProbeTool;

it('is a final class with only the text hooks public, and no tools hook', function (): void {
    $class = new ReflectionClass(McpHooks::class);

    $methods = array_map(fn (ReflectionMethod $method): string => $method->name, $class->getMethods(ReflectionMethod::IS_PUBLIC));
    sort($methods);

    expect($class->isFinal())->toBeTrue()
        ->and($methods)->toBe(['description', 'descriptionFor', 'instructions', 'instructionsFor'])
        ->and($class->getProperties(ReflectionProperty::IS_PUBLIC))->toBe([]);
});

it('is resolved as one shared instance', function (): void {
    expect(app(McpHooks::class))->toBe(app(McpHooks::class));
});

it('returns itself from every registration, for chaining', function (): void {
    $hooks = new McpHooks;

    expect($hooks->instructions(fn (Package $package): ?string => null))->toBe($hooks)
        ->and($hooks->description(fn (Tool $tool, Package $package): ?string => null))->toBe($hooks);
});

it('answers the first non-null instructions in registration order', function (): void {
    $package = app(PackageRegistry::class)->get('acme');
    $asked = [];

    $hooks = (new McpHooks)
        ->instructions(function (Package $package) use (&$asked): ?string {
            $asked[] = 'first';

            return null;
        })
        ->instructions(function (Package $package) use (&$asked): ?string {
            $asked[] = 'second';

            return "Instructions for {$package->key}.";
        })
        ->instructions(function (Package $package) use (&$asked): ?string {
            $asked[] = 'third';

            return 'Never asked.';
        });

    expect($hooks->instructionsFor($package))->toBe('Instructions for acme.')
        ->and($asked)->toBe(['first', 'second']);
});

it('has no instructions when every callback answers null or none is registered', function (): void {
    $package = app(PackageRegistry::class)->get('acme');

    expect((new McpHooks)->instructionsFor($package))->toBeNull()
        ->and((new McpHooks)->instructions(fn (Package $package): ?string => null)->instructionsFor($package))->toBeNull();
});

it('answers the first non-null description in registration order', function (): void {
    $package = app(PackageRegistry::class)->get('acme');
    $tool = app(ProbeTool::class);
    $asked = [];

    $hooks = (new McpHooks)
        ->description(function (Tool $tool, Package $package) use (&$asked): ?string {
            $asked[] = 'first';

            return null;
        })
        ->description(function (Tool $tool, Package $package) use (&$asked): ?string {
            $asked[] = 'second';

            return "{$package->key}: {$tool->name()}";
        })
        ->description(function (Tool $tool, Package $package) use (&$asked): ?string {
            $asked[] = 'third';

            return 'Never asked.';
        });

    expect($hooks->descriptionFor($tool, $package))->toBe('acme: probe-tool')
        ->and($asked)->toBe(['first', 'second']);
});

it('has no description when every callback answers null or none is registered', function (): void {
    $package = app(PackageRegistry::class)->get('acme');
    $tool = app(ProbeTool::class);

    expect((new McpHooks)->descriptionFor($tool, $package))->toBeNull()
        ->and((new McpHooks)->description(fn (Tool $tool, Package $package): ?string => null)->descriptionFor($tool, $package))->toBeNull();
});
