<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Exceptions;
use RefactorCircus\Keystone\Mcp\McpHooks;
use RefactorCircus\Keystone\Mcp\Tool;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Tests\Fixtures\Acme\Mcp\Tools\ProbeTool;
use RefactorCircus\Keystone\Tests\Fixtures\Unowned\UnownedTool;

it('answers the first non-null description callback, in registration order', function (): void {
    $asked = [];

    app(McpHooks::class)
        ->description(function (Tool $tool, Package $package) use (&$asked): ?string {
            $asked[] = 'first';

            return null;
        })
        ->description(function (Tool $tool, Package $package) use (&$asked): ?string {
            $asked[] = 'second';

            return "Published for {$package->key}: {$tool->name()}.";
        })
        ->description(function (Tool $tool, Package $package) use (&$asked): ?string {
            $asked[] = 'third';

            return 'Never asked.';
        });

    expect(app(ProbeTool::class)->description())->toBe('Published for acme: probe-tool.')
        ->and($asked)->toBe(['first', 'second']);
});

it('keeps the declared description when every callback answers null', function (): void {
    app(McpHooks::class)
        ->description(fn (Tool $tool, Package $package): ?string => null)
        ->description(fn (Tool $tool, Package $package): ?string => null);

    expect(app(ProbeTool::class)->description())->toBe('Report the surface the call came through.');
});

it('keeps the declared description of a tool no package owns, without asking the callbacks', function (): void {
    $calls = 0;

    app(McpHooks::class)->description(function (Tool $tool, Package $package) use (&$calls): ?string {
        $calls++;

        return 'Never asked.';
    });

    expect(app(UnownedTool::class)->description())->toBe('Declared unowned description.')
        ->and($calls)->toBe(0);
});

it('reports a throwing description callback and keeps the declared description', function (): void {
    Exceptions::fake();

    app(McpHooks::class)->description(fn (Tool $tool, Package $package): ?string => throw new RuntimeException('The description hook failed.'));

    expect(app(ProbeTool::class)->description())->toBe('Report the surface the call came through.');

    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'The description hook failed.');
});
