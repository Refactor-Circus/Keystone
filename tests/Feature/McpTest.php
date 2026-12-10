<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Laravel\Mcp\Server\Testing\TestResponse;
use RefactorCircus\Keystone\Support\Surface;
use RefactorCircus\Keystone\Tests\Fixtures\Acme\Mcp\AcmeServer;
use RefactorCircus\Keystone\Tests\Fixtures\Acme\Mcp\Tools\ProbeTool;

it('marks mcp calls with the mcp surface', function (): void {
    AcmeServer::tool(ProbeTool::class)
        ->assertOk()
        ->assertStructuredContent(['surface' => 'mcp', 'package' => 'acme']);
});

it('surfaces package exceptions to the caller', function (): void {
    AcmeServer::tool(ProbeTool::class, ['fail' => true])
        ->assertHasErrors(['Widgets are sold out.']);
});

it('keeps the declared description', function (): void {
    expect(app(ProbeTool::class)->description())->toBe('Report the surface the call came through.');
});

it('keeps a surface the caller entered with using()', function (): void {
    app(Surface::class)
        ->using('agent', fn (): TestResponse => AcmeServer::tool(ProbeTool::class))
        ->assertStructuredContent(['surface' => 'agent', 'package' => 'acme']);
});

it('keeps a surface the caller entered with enter()', function (): void {
    $surface = app(Surface::class);
    $surface->enter('agent');

    try {
        AcmeServer::tool(ProbeTool::class)->assertStructuredContent(['surface' => 'agent', 'package' => 'acme']);
    } finally {
        $surface->leave();
    }
});

it('marks the next call mcp once using() returns', function (): void {
    app(Surface::class)->using('agent', fn (): TestResponse => AcmeServer::tool(ProbeTool::class));

    AcmeServer::tool(ProbeTool::class)->assertStructuredContent(['surface' => 'mcp', 'package' => 'acme']);
});

it('marks the next call mcp once the caller left its surface', function (): void {
    $surface = app(Surface::class);
    $surface->enter('agent');
    AcmeServer::tool(ProbeTool::class);
    $surface->leave();

    AcmeServer::tool(ProbeTool::class)->assertStructuredContent(['surface' => 'mcp', 'package' => 'acme']);
});

it('marks a call mcp when only the route names a surface', function (): void {
    $request = Request::create('/');
    $request->setRouteResolver(fn (): Route => (new Route('GET', '/', fn (): null => null))->name('acme.widgets.store'));
    app()->instance('request', $request);

    expect(app(Surface::class)->current())->toBe('http');

    AcmeServer::tool(ProbeTool::class)->assertStructuredContent(['surface' => 'mcp', 'package' => 'acme']);
});
