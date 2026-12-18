<?php

declare(strict_types=1);

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Exceptions;
use Laravel\Mcp\Request;
use Laravel\Mcp\Server as McpServer;
use Laravel\Mcp\Server\Testing\TestListResponse;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\SearchTools;
use Laravel\Mcp\Server\Tools\ToolSearch;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use RefactorCircus\Keystone\Mcp\McpHooks;
use RefactorCircus\Keystone\Mcp\Server;
use RefactorCircus\Keystone\Mcp\Tool as KeystoneTool;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Testing\McpTools;
use RefactorCircus\Keystone\Tests\Fixtures\Acme\Mcp\AcmeServer;
use RefactorCircus\Keystone\Tests\Fixtures\Acme\Mcp\Tools\ProbeTool;
use RefactorCircus\Keystone\Tests\Fixtures\Hooks\HooksServiceProvider;
use RefactorCircus\Keystone\Tests\Fixtures\Hooks\Mcp\SearchServer;
use RefactorCircus\Keystone\Tests\Fixtures\Hooks\Mcp\Tools\SearchableTool;
use RefactorCircus\Keystone\Tests\Fixtures\Unowned\UnownedServer;

beforeEach(function (): void {
    $this->app->register(HooksServiceProvider::class);
});

/**
 * The tool names a server answers to `tools/list`.
 *
 * @param  class-string<Server>  $server
 * @return list<string>
 */
function listedToolNames(string $server): array
{
    /** @var TestListResponse $response */
    $response = $server::tools();

    /** @var array<int, array<string, mixed>> $items */
    $items = (fn (): array => $this->items)->call($response);

    return array_values(Arr::pluck($items, 'name'));
}

/**
 * The tool names a server's tool search finds for a query.
 *
 * @param  class-string<Server>|McpServer  $server
 * @return list<string>
 */
function searchedToolNames(string|McpServer $server, string $query): array
{
    $server = is_string($server) ? new $server(new FakeTransporter) : $server;

    $search = $server->createContext()->tools()
        ->first(fn (Tool $tool): bool => $tool instanceof SearchTools);

    expect($search)->toBeInstanceOf(SearchTools::class);

    /** @var array{tools: list<array{name: string}>} $found */
    $found = json_decode((string) $search->handle(new Request(['query' => $query]))->content(), true, 512, JSON_THROW_ON_ERROR);

    return array_column($found['tools'], 'name');
}

/**
 * The tool names in a server's context, as one createContext() call sees them.
 *
 * @return list<string>
 */
function contextToolNames(McpServer $server): array
{
    return $server->createContext()->tools()->map(fn (Tool $tool): string => $tool->name())->values()->all();
}

/**
 * The tools a server declares, read without going through createContext().
 *
 * @return array<int|string, mixed>
 */
function declaredTools(McpServer $server): array
{
    return (fn (): array => $this->tools)->call($server);
}

describe('the tools a package server serves', function (): void {
    it('are exactly the declared tools on a plain server, whatever hooks are registered', function (): void {
        app(McpHooks::class)
            ->instructions(fn (Package $package): ?string => 'Hooked instructions.')
            ->description(fn (KeystoneTool $tool, Package $package): ?string => 'Hooked description.');

        $server = new AcmeServer(new FakeTransporter);

        expect(listedToolNames(AcmeServer::class))->toBe(['probe-tool'])
            ->and(contextToolNames($server))->toBe(['probe-tool'])
            ->and(contextToolNames($server))->toBe(['probe-tool'])
            ->and(declaredTools($server))->toBe(AcmeServer::TOOLS);

        AcmeServer::tool(ProbeTool::class)->assertOk()->assertStructuredContent(['surface' => 'mcp', 'package' => 'acme']);
    });

    it('are exactly the declared tools behind a tool-search server, whatever hooks are registered', function (): void {
        app(McpHooks::class)
            ->instructions(fn (Package $package): ?string => 'Hooked instructions.')
            ->description(fn (KeystoneTool $tool, Package $package): ?string => 'Hooked description.');

        $server = new SearchServer(new FakeTransporter);

        expect(listedToolNames(SearchServer::class))->toBe(['search_tools', 'execute_tools'])
            ->and(searchedToolNames($server, ''))->toBe(['searchable-tool'])
            ->and(searchedToolNames($server, ''))->toBe(['searchable-tool'])
            ->and(declaredTools($server))->toBe([ToolSearch::class => SearchServer::TOOLS]);

        McpTools::call(SearchServer::class, SearchableTool::class)->assertOk()->assertStructuredContent(['tool' => 'searchable-tool']);
    });
});

describe('createContext()', function (): void {
    it('yields exactly what laravel/mcp yields when no hook is registered', function (string $server): void {
        $instance = new $server(new FakeTransporter);

        $plain = (new ReflectionMethod(McpServer::class, 'createContext'))->invoke($instance);

        expect($instance->createContext())->toEqual($plain);
    })->with([
        'plain' => [AcmeServer::class],
        'tool search' => [SearchServer::class],
    ]);

    it('yields what laravel/mcp yields when every instructions hook answers null', function (string $server): void {
        app(McpHooks::class)->instructions(fn (Package $package): ?string => null);

        $instance = new $server(new FakeTransporter);

        $plain = (new ReflectionMethod(McpServer::class, 'createContext'))->invoke($instance);

        expect($instance->createContext())->toEqual($plain);
    })->with([
        'plain' => [AcmeServer::class],
        'tool search' => [SearchServer::class],
    ]);
});

describe('a server no package owns', function (): void {
    it('keeps its tools and instructions and never asks the hooks', function (): void {
        $calls = 0;

        app(McpHooks::class)
            ->instructions(function (Package $package) use (&$calls): ?string {
                $calls++;

                return 'Never asked.';
            })
            ->description(function (KeystoneTool $tool, Package $package) use (&$calls): ?string {
                $calls++;

                return 'Never asked.';
            });

        expect(listedToolNames(UnownedServer::class))->toBe(['unowned-tool'])
            ->and((new UnownedServer(new FakeTransporter))->createContext()->instructions)->toBe('Declared unowned instructions.')
            ->and($calls)->toBe(0);
    });
});

describe('the instructions hook', function (): void {
    it('replaces the declared instructions with the first non-null answer, asking in registration order', function (): void {
        $asked = [];

        app(McpHooks::class)
            ->instructions(function (Package $package) use (&$asked): ?string {
                $asked[] = "first:{$package->key}";

                return null;
            })
            ->instructions(function (Package $package) use (&$asked): ?string {
                $asked[] = 'second';

                return 'Published Acme instructions.';
            })
            ->instructions(function (Package $package) use (&$asked): ?string {
                $asked[] = 'third';

                return 'Never asked.';
            });

        expect((new AcmeServer(new FakeTransporter))->createContext()->instructions)->toBe('Published Acme instructions.')
            ->and($asked)->toBe(['first:acme', 'second']);
    });

    it('keeps the declared instructions when every callback answers null', function (): void {
        app(McpHooks::class)
            ->instructions(fn (Package $package): ?string => null)
            ->instructions(fn (Package $package): ?string => null);

        expect((new AcmeServer(new FakeTransporter))->createContext()->instructions)->toBe('Manage Acme widgets.');
    });
});

describe('a throwing hook callback', function (): void {
    it('is reported, and the server serves its declared instructions', function (): void {
        Exceptions::fake();

        app(McpHooks::class)->instructions(fn (Package $package): ?string => throw new RuntimeException('The instructions hook failed.'));

        expect((new AcmeServer(new FakeTransporter))->createContext()->instructions)->toBe('Manage Acme widgets.');

        Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'The instructions hook failed.');
    });
});
