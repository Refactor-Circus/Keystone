<?php

declare(strict_types=1);

function packageFile(string $path): string
{
    return (string) file_get_contents(dirname(__DIR__, 2).'/'.$path);
}

/**
 * The body of a markdown section, from its heading line up to the next
 * heading of the same or a higher level.
 */
function markdownSection(string $markdown, string $heading): string
{
    $markdown = "\n".$markdown;
    $start = strpos($markdown, "\n".$heading."\n");

    expect($start)->not->toBeFalse("Missing the [{$heading}] heading.");

    $section = substr($markdown, (int) $start + strlen("\n".$heading."\n"));
    $level = strspn($heading, '#');

    return preg_split('/\n#{1,'.$level.'} /', $section, 2)[0] ?? $section;
}

function releaseChangelog(): string
{
    return markdownSection(packageFile('CHANGELOG.md'), '## [v2.0.0](https://github.com/Refactor-Circus/Keystone/compare/v0.1.1...v2.0.0) - 2026-11-28');
}

function v3Changelog(): string
{
    return markdownSection(packageFile('CHANGELOG.md'), '## [v3.0.0](https://github.com/Refactor-Circus/Keystone/compare/v2.1.0...v3.0.0) - 2026-12-09');
}

it('keeps the readme free of the dashboard hook and the ui config key', function (): void {
    $readme = packageFile('README.md');

    expect(stripos($readme, 'atrium'))->toBeFalse()
        ->and($readme)->not->toContain('registerAtriumPlugin')
        ->and($readme)->not->toContain("'ui' =>");
});

it('keeps the readme free of the audit seams and the moved integrations', function (string $removed): void {
    expect(packageFile('README.md'))->not->toContain($removed);
})->with([
    'audit seams section' => ['## Audit seams'],
    'registerCortex()' => ['registerCortex()'],
    'loadHistoryRoutes()' => ['loadHistoryRoutes()'],
    'CortexIntegration' => ['CortexIntegration'],
    'ListHistoryTool' => ['ListHistoryTool'],
    'AuditTrail' => ['AuditTrail'],
    'authorizeHistory()' => ['authorizeHistory()'],
]);

it('calls only registerPolicies() and registerMcpServer() in the readme provider example', function (): void {
    $describing = markdownSection(packageFile('README.md'), '## Describing a package');
    $boot = strstr($describing, 'public function boot(): void');

    expect($boot)->not->toBeFalse();

    $boot = substr((string) $boot, 0, (int) strpos((string) $boot, "\n    }"));
    preg_match_all('/\$this->(\w+)\(/', $boot, $calls);

    expect($calls[1])->toBe(['registerPolicies', 'registerMcpServer']);
});

it('lists only the five shared sections in the readme config example', function (): void {
    $describing = markdownSection(packageFile('README.md'), '## Describing a package');
    $config = strstr($describing, 'return [');

    expect($config)->not->toBeFalse();

    $config = substr((string) $config, 0, (int) strpos((string) $config, "\n];"));
    preg_match_all("/^    (?:\/\/ )?'(\w+)' =>/m", $config, $sections);

    expect($sections[1])->toBe(['routes', 'mcp', 'authorization', 'abilities', 'policies'])
        ->and(stripos($describing, 'audit'))->toBeFalse()
        ->and(stripos($describing, 'cortex'))->toBeFalse();
});

it('lists only the five shared sections in the readme ConfigShape paragraph', function (): void {
    $shape = markdownSection(packageFile('README.md'), '### Checking the shape');

    expect($shape)
        ->toContain('ConfigShape::assertFollowsSuitePattern(')
        ->toContain('`routes`, `mcp` (with `web` and `local`), `authorization`, `abilities` (when present) and `policies`')
        ->and(stripos($shape, 'audit'))->toBeFalse()
        ->and(stripos($shape, 'cortex'))->toBeFalse();
});

it('documents every extension hook in the readme', function (string $hook): void {
    expect(markdownSection(packageFile('README.md'), '## Extension hooks'))->toContain($hook);
})->with([
    'McpHooks',
    'instructions(',
    'description(',
    'Surface::entered',
    'routePrefix',
    'routeMiddleware',
    'Package::tools',
    'loadApiRoutesFrom',
    'PackageRegistry::each',
    'McpTools::call',
]);

it('shows one example adding a route and server instructions to every package', function (): void {
    $hooks = markdownSection(packageFile('README.md'), '## Extension hooks');

    expect($hooks)
        ->toContain('$packages->each(fn (Package $package) => $this->loadApiRoutesFrom(')
        ->toContain("Route::get('reports', ReportController::class)")
        ->toContain('$this->app->make(McpHooks::class)->instructions(');
});

it('says a server serves exactly the tools it declares, and has no tools hook', function (): void {
    $hooks = markdownSection(packageFile('README.md'), '## Extension hooks');

    expect($hooks)
        ->toContain('A package\'s MCP server serves exactly the tools it declares')
        ->not->toContain('->tools(')
        ->not->toContain('hook tool')
        ->and(packageFile('AGENTS.md'))->not->toContain('tools hook');
});

it('warns that turning authorization off does not make a surface safe for guests', function (): void {
    expect(markdownSection(packageFile('README.md'), '### Authorization switch'))
        ->toContain('does not make a surface safe for guests')
        ->toContain('the route middleware is the only authentication');
});

it('records the removed tools hook as breaking for v4.0.0', function (string $removal): void {
    $release = markdownSection(packageFile('CHANGELOG.md'), '## [v4.0.0](https://github.com/Refactor-Circus/Keystone/compare/v3.0.3...v4.0.0) - 2026-12-21');

    expect($release)->toContain('v4.0.0')
        ->and(markdownSection($release, '### Breaking'))->toContain($removal);
})->with([
    'McpHooks::tools()',
    'McpHooks::toolsFor()',
]);

it('tells packages how to upgrade to 4.0', function (string $step): void {
    expect(markdownSection(packageFile('UPGRADE.md'), '## Upgrading to 4.0 from 3.x'))->toContain($step);
})->with([
    'tools hook' => ['`McpHooks::tools()`'],
    'owner declares' => ['the package that owns the server declares'],
    'reader' => ['`Package::tools()`'],
]);

it('warns about the extension hooks pitfalls in the readme', function (string $warning): void {
    expect(markdownSection(packageFile('README.md'), '## Extension hooks'))->toContain($warning);
})->with([
    'description recursion' => ['must not call `$tool->description()`'],
    'per-request cost' => ['Callbacks run on every request'],
    'description cost' => ['every `tools/list`, once per tool'],
    'cheap callbacks' => ['keep them cheap'],
    'enter() and leave()' => ['Pair every `enter()` with `leave()`'],
    'prefer using()' => ['prefer `using()`'],
    'capture the key' => ['capture the package key'],
]);

it('shows only the remaining helpers and config keys in the readme examples', function (): void {
    $readme = packageFile('README.md');

    expect($readme)
        ->toContain('$this->registerPolicies();')
        ->toContain('$this->registerMcpServer();')
        ->toContain("'authorization' =>")
        ->toContain("'policies' =>")
        ->toContain("'routes' =>")
        ->toContain("'mcp' =>")
        ->not->toContain("'audit' =>")
        ->not->toContain("'cortex' =>");
});

it('files the v3.0.0 notes under their own release heading', function (): void {
    expect(v3Changelog())
        ->toContain('v3.0.0')
        ->toContain('### Breaking')
        ->toContain('### Added');
});

it('records every removal of v3.0.0 as breaking', function (string $removal): void {
    expect(markdownSection(v3Changelog(), '### Breaking'))->toContain($removal);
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
    'Package::audits()',
    'authorizeHistory()',
    'decidesHistory()',
    'allowsHistory()',
    'registerCortex()',
    'loadHistoryRoutes()',
    'Server::withoutHistory()',
    'KeystoneServiceProvider',
    'ConfigShape::SECTIONS',
    '`laravel/ai`',
    '3.0.x-dev',
    'Mcp\Requests\Request::persist()',
    'Surface::entered()',
]);

it('records every v3.0.0 addition', function (string $addition): void {
    expect(markdownSection(v3Changelog(), '### Added'))->toContain($addition);
})->with([
    'Mcp\McpHooks',
    'tools()',
    'instructions()',
    'description()',
    'Surface::entered()',
    'Package::routePrefix()',
    'Package::routeMiddleware()',
    'Package::tools()',
    'loadApiRoutesFrom(string|Closure $routes, ?Package $package = null)',
    'PackageRegistry::each()',
    'McpTools::call()',
]);

it('says who takes over the removed features and who stays on 2.1', function (): void {
    expect(v3Changelog())
        ->toContain('Keen v3 and Cortex v3 take over the removed features')
        ->toContain('every other suite package stays on `^2.1` until its own migration');
});

it('maps every removed 2.x api to its 3.0 replacement in the upgrade guide', function (string $removed): void {
    $guide = markdownSection(packageFile('UPGRADE.md'), '## Upgrading to 3.0 from 2.x');

    expect($guide)->toContain("\n| {$removed} | ");
})->with([
    '`$this->registerCortex()`',
    '`$this->loadHistoryRoutes()`',
    "`ListHistoryTool` subclass in the server's `TOOLS`",
    '`Server::withoutHistory($tools)`',
    '`Package::authorizeHistory($check)`',
    '`Package::audits()`',
    '`Audit\*`, `Contracts\UnauditedActionEvent`',
    '`Cortex\CortexIntegration`',
    '`ConfigShape` checking `audit`/`cortex`',
    '`laravel/ai` suggestion',
    '`routes.middleware` as a single string or a keyed array, cast to an array',
]);

it('lists the steps a package takes to upgrade', function (string $step): void {
    expect(markdownSection(packageFile('UPGRADE.md'), '## Upgrading to 3.0 from 2.x'))->toContain($step);
})->with([
    'drop the calls' => ['Drop the `registerCortex()` and `loadHistoryRoutes()` calls'],
    'drop the history tool' => ['Drop the `ListHistoryTool` subclass from `TOOLS`'],
    'move the history rule' => ['Move `authorizeHistory()` to Keen'],
    'rule first' => ['register the rule before the history route goes live'],
    'default deny' => ["Keen's default must be deny when no rule is registered"],
    'switch imports' => ['Switch the audit imports to Keen'],
    'require keen' => ['require `refactor-circus/keen ^3.0`'],
    'audit hooks or events' => ['when the package emits audit hooks or `Auditable` events'],
    'keep the config' => ['Keep the `audit` and `cortex` sections of the config'],
    'middleware list' => ['Make `routes.middleware` a list of strings'],
    'middleware default' => ['applies the default `api`, `auth:api` instead'],
]);

it('describes Keystone as generic helpers only in the agent guides', function (string $file): void {
    $role = markdownSection(packageFile($file), '## Role in the suite');

    expect(stripos($role, 'audit seams'))->toBeFalse()
        ->and(stripos($role, 'history routes'))->toBeFalse()
        ->and($role)->not->toContain('class_exists()')
        ->toContain('generic helpers')
        ->toContain('Keystone names no suite package')
        ->toContain('packages require the siblings they integrate with');
})->with(['CLAUDE.md', 'AGENTS.md']);

it('records the breaking changes of v2.0.0 in the v2.0.0 release notes', function (): void {
    $release = releaseChangelog();

    expect($release)
        ->toContain('### Breaking')
        ->toContain('v2.0.0')
        ->toContain('registerAtriumPlugin()')
        ->toContain('ui.enabled')
        ->toContain("Surface::route('atrium.', 'atrium')");
});

it('documents the authorization contract in the readme', function (): void {
    expect(markdownSection(packageFile('README.md'), '## Authorization'))
        ->toContain('Contracts\Permissions')
        ->toContain('Contracts\Roles')
        ->toContain('Contracts\Scope')
        ->toContain('GatePermissions')
        ->toContain('NullRoles')
        ->toContain('Abilities::define')
        ->toContain('Authorizer::allows')
        ->toContain('allowsAbility')
        ->toContain('Authorizer::can')
        ->toContain('singleton(')
        ->toContain('scoped(')
        ->toContain('extend(')
        ->toContain('FakePermissions')
        ->toContain('FakeRoles');
});

it('records the authorization contract as added in the v2.0.0 release notes', function (): void {
    expect(markdownSection(releaseChangelog(), '### Added'))
        ->toContain('Contracts\Permissions')
        ->toContain('Contracts\Roles')
        ->toContain('Contracts\Scope')
        ->toContain('GatePermissions')
        ->toContain('NullRoles')
        ->toContain('Abilities')
        ->toContain('Authorizer::allows()')
        ->toContain('allowsAbility()')
        ->toContain('FakePermissions')
        ->toContain('FakeRoles');
});

it('aliases the main branch to 4.0.x-dev', function (): void {
    /** @var array{extra: array{branch-alias: array{dev-main: string}}} $composer */
    $composer = json_decode(packageFile('composer.json'), true, flags: JSON_THROW_ON_ERROR);

    expect($composer['extra']['branch-alias']['dev-main'])->toBe('4.0.x-dev');
});

it('documents the shared config pattern and its helpers for v2.1.0', function (): void {
    $readme = packageFile('README.md');
    $section = markdownSection(packageFile('CHANGELOG.md'), '## [v2.1.0](https://github.com/Refactor-Circus/Keystone/compare/v2.0.0...v2.1.0) - 2026-12-09');

    expect($readme)
        ->toContain('ConfigShape::assertFollowsSuitePattern(')
        ->toContain('Package::authorizes()')
        ->toContain('Package::flag(')
        ->toContain("'auth:api'")
        ->and($section)
        ->toContain('### Breaking')
        ->toContain('authorization.enabled')
        ->toContain('Testing\ConfigShape')
        ->toContain('Package::authorizes()');
});

it('documents the client for outside services in the readme', function (string $part): void {
    expect(markdownSection(packageFile('README.md'), '## Outside services'))->toContain($part);
})->with([
    'ClientSettings::fromArray()',
    'ClientCredentialsAuthenticator',
    'SafeToRepeat',
    'RateLimitReachedException',
    'ConcurrentRequests::send(',
    'HttpClients::fake(',
    'Arch::directHttpCalls(',
]);
