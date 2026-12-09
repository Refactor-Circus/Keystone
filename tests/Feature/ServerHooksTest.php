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
use RefactorCircus\Keystone\Tests\Fixtures\Hooks\Mcp\Tools\ClashingProbeTool;
use RefactorCircus\Keystone\Tests\Fixtures\Hooks\Mcp\Tools\HookTool;
use RefactorCircus\Keystone\Tests\Fixtures\Hooks\Mcp\Tools\InstanceHookTool;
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

describe('a plain server', function (): void {
    it('offers a hook tool given by class name, and answers it', function (): void {
        app(McpHooks::class)->tools(fn (Package $package): array => [HookTool::class]);

        expect(listedToolNames(AcmeServer::class))->toBe(['probe-tool', 'hook-tool']);

        AcmeServer::tool(HookTool::class)->assertOk()->assertStructuredContent(['tool' => 'hook-tool']);
        McpTools::call(AcmeServer::class, HookTool::class)->assertOk()->assertStructuredContent(['tool' => 'hook-tool']);
    });

    it('offers a hook tool given as an instance, and answers it', function (): void {
        $tool = new InstanceHookTool('built by the hook');
        app(McpHooks::class)->tools(fn (Package $package): array => [$tool]);

        expect(listedToolNames(AcmeServer::class))->toBe(['probe-tool', 'instance-hook-tool']);

        AcmeServer::tool($tool)->assertOk()->assertStructuredContent(['answer' => 'built by the hook']);
        McpTools::call(AcmeServer::class, $tool)->assertOk()->assertStructuredContent(['answer' => 'built by the hook']);
    });

    it('asks the hook with the package the server belongs to, so a hook for acme adds nothing elsewhere', function (): void {
        $asked = [];

        app(McpHooks::class)->tools(function (Package $package) use (&$asked): array {
            $asked[] = $package->key;

            return $package->key === 'acme' ? [HookTool::class] : [];
        });

        expect(listedToolNames(AcmeServer::class))->toContain('hook-tool')
            ->and(searchedToolNames(SearchServer::class, ''))->toBe(['searchable-tool'])
            ->and(listedToolNames(SearchServer::class))->not->toContain('hook-tool')
            ->and(array_values(array_unique($asked)))->toBe(['acme', 'hooks']);
    });
});

describe('a tool-search server', function (): void {
    it('adds a hook tool given by class name inside the tool search group', function (): void {
        app(McpHooks::class)->tools(fn (Package $package): array => [HookTool::class]);

        expect(searchedToolNames(SearchServer::class, 'hook-tool'))->toContain('hook-tool')
            ->and(listedToolNames(SearchServer::class))->toBe(['search_tools', 'execute_tools']);

        McpTools::call(SearchServer::class, HookTool::class)->assertOk()->assertStructuredContent(['tool' => 'hook-tool']);
    });

    it('adds a hook tool given as an instance inside the tool search group', function (): void {
        $tool = new InstanceHookTool('found by search');
        app(McpHooks::class)->tools(fn (Package $package): array => [$tool]);

        expect(searchedToolNames(SearchServer::class, 'instance-hook-tool'))->toContain('instance-hook-tool')
            ->and(listedToolNames(SearchServer::class))->toBe(['search_tools', 'execute_tools']);

        McpTools::call(SearchServer::class, $tool)->assertOk()->assertStructuredContent(['answer' => 'found by search']);
    });

    it('still serves its declared tools through tool search', function (): void {
        app(McpHooks::class)->tools(fn (Package $package): array => [HookTool::class]);

        expect(searchedToolNames(SearchServer::class, ''))->toBe(['searchable-tool', 'hook-tool']);

        McpTools::call(SearchServer::class, SearchableTool::class)->assertOk()->assertStructuredContent(['tool' => 'searchable-tool']);
    });
});

describe('createContext()', function (): void {
    it('gives a plain server the same tools every time and leaves its declared tools as they were', function (): void {
        app(McpHooks::class)->tools(fn (Package $package): array => [HookTool::class, new InstanceHookTool]);

        $server = new AcmeServer(new FakeTransporter);
        $expected = ['probe-tool', 'hook-tool', 'instance-hook-tool'];

        expect(contextToolNames($server))->toBe($expected)
            ->and(contextToolNames($server))->toBe($expected)
            ->and(declaredTools($server))->toBe(AcmeServer::TOOLS);
    });

    it('gives a tool-search server the same catalog every time and leaves its declared tools as they were', function (): void {
        app(McpHooks::class)->tools(fn (Package $package): array => [HookTool::class, new InstanceHookTool]);

        $server = new SearchServer(new FakeTransporter);
        $declared = declaredTools($server);
        $expected = ['searchable-tool', 'hook-tool', 'instance-hook-tool'];

        expect(contextToolNames($server))->toBe(['search_tools', 'execute_tools'])
            ->and(searchedToolNames($server, ''))->toBe($expected)
            ->and(searchedToolNames($server, ''))->toBe($expected)
            ->and(declaredTools($server))->toBe($declared)
            ->and($declared)->toBe([ToolSearch::class => SearchServer::TOOLS]);
    });

    it('keeps the declared tools after a call during which a tools callback threw', function (): void {
        Exceptions::fake();

        app(McpHooks::class)->tools(fn (Package $package): array => throw new RuntimeException('The tools hook failed.'));

        $server = new AcmeServer(new FakeTransporter);

        expect(contextToolNames($server))->toBe(['probe-tool'])
            ->and(declaredTools($server))->toBe(AcmeServer::TOOLS)
            ->and(contextToolNames($server))->toBe(['probe-tool'])
            ->and(declaredTools($server))->toBe(AcmeServer::TOOLS);
    });

    it('yields exactly what laravel/mcp yields when no hook is registered', function (string $server): void {
        $instance = new $server(new FakeTransporter);

        $plain = (new ReflectionMethod(McpServer::class, 'createContext'))->invoke($instance);

        expect($instance->createContext())->toEqual($plain);
    })->with([
        'plain' => [AcmeServer::class],
        'tool search' => [SearchServer::class],
    ]);
});

describe('a server no package owns', function (): void {
    it('gets no hook tools, keeps its instructions and never asks the hooks', function (): void {
        $calls = 0;

        app(McpHooks::class)
            ->tools(function (Package $package) use (&$calls): array {
                $calls++;

                return [HookTool::class];
            })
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

describe('hook tool name clashes', function (): void {
    it('skips and reports a hook tool named like a declared tool, and keeps serving', function (): void {
        Exceptions::fake();

        app(McpHooks::class)->tools(fn (Package $package): array => [ClashingProbeTool::class, HookTool::class]);

        expect(listedToolNames(AcmeServer::class))->toBe(['probe-tool', 'hook-tool']);

        AcmeServer::tool(ProbeTool::class)->assertOk()->assertStructuredContent(['surface' => 'mcp', 'package' => 'acme']);
        AcmeServer::tool(HookTool::class)->assertOk()->assertStructuredContent(['tool' => 'hook-tool']);

        Exceptions::assertReported(fn (InvalidArgumentException $exception): bool => str_contains($exception->getMessage(), '[probe-tool]'));
    });

    it('skips and reports a hook tool named like an earlier hook tool', function (): void {
        Exceptions::fake();

        app(McpHooks::class)
            ->tools(fn (Package $package): array => [HookTool::class])
            ->tools(fn (Package $package): array => [HookTool::class, new InstanceHookTool('kept')]);

        expect(listedToolNames(AcmeServer::class))->toBe(['probe-tool', 'hook-tool', 'instance-hook-tool']);

        Exceptions::assertReported(fn (InvalidArgumentException $exception): bool => str_contains($exception->getMessage(), '[hook-tool]'));
    });

    it('skips and reports a clash inside the tool search group instead of breaking the catalog', function (): void {
        Exceptions::fake();

        app(McpHooks::class)
            ->tools(fn (Package $package): array => [HookTool::class])
            ->tools(fn (Package $package): array => [HookTool::class]);

        expect(searchedToolNames(SearchServer::class, ''))->toBe(['searchable-tool', 'hook-tool']);

        McpTools::call(SearchServer::class, HookTool::class)->assertOk()->assertStructuredContent(['tool' => 'hook-tool']);

        Exceptions::assertReported(fn (InvalidArgumentException $exception): bool => str_contains($exception->getMessage(), '[hook-tool]'));
    });
});

describe('a throwing hook callback', function (): void {
    it('is reported, and the server serves its declared tools', function (): void {
        Exceptions::fake();

        app(McpHooks::class)
            ->tools(fn (Package $package): array => [HookTool::class])
            ->tools(fn (Package $package): array => throw new RuntimeException('The tools hook failed.'));

        expect(listedToolNames(AcmeServer::class))->toBe(['probe-tool']);

        AcmeServer::tool(ProbeTool::class)->assertOk();

        Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'The tools hook failed.');
    });

    it('is reported, and the server serves its declared instructions', function (): void {
        Exceptions::fake();

        app(McpHooks::class)->instructions(fn (Package $package): ?string => throw new RuntimeException('The instructions hook failed.'));

        expect((new AcmeServer(new FakeTransporter))->createContext()->instructions)->toBe('Manage Acme widgets.');

        Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'The instructions hook failed.');
    });
});
