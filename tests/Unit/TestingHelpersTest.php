<?php

declare(strict_types=1);

use PHPUnit\Framework\AssertionFailedError;
use RefactorCircus\Keystone\Mcp\McpHooks;
use RefactorCircus\Keystone\Packages\Package;
use RefactorCircus\Keystone\Testing\Arch;
use RefactorCircus\Keystone\Testing\McpTools;
use RefactorCircus\Keystone\Testing\Parity;
use RefactorCircus\Keystone\Tests\Fixtures\Acme\Domains\Widget\Models\WidgetModel;
use RefactorCircus\Keystone\Tests\Fixtures\Acme\Mcp\AcmeServer;
use RefactorCircus\Keystone\Tests\Fixtures\Acme\Mcp\Tools\ProbeTool;
use RefactorCircus\Keystone\Tests\Fixtures\Hooks\HooksServiceProvider;
use RefactorCircus\Keystone\Tests\Fixtures\Hooks\Mcp\SearchServer;
use RefactorCircus\Keystone\Tests\Fixtures\Hooks\Mcp\Tools\InstanceHookTool;
use RefactorCircus\Keystone\Tests\Fixtures\Hooks\Mcp\Tools\MapTool;
use RefactorCircus\Keystone\Tests\Fixtures\Hooks\Mcp\Tools\SearchableTool;

/**
 * A scratch directory of PHP files, by name => contents.
 *
 * @param  array<string, string>  $files
 */
function scratch(array $files): string
{
    $dir = sys_get_temp_dir().'/keystone-'.uniqid();

    foreach ($files as $name => $contents) {
        @mkdir(dirname($dir.'/'.$name), recursive: true);
        file_put_contents($dir.'/'.$name, $contents);
    }

    return $dir;
}

it('fails a tool that answers with structured content but declares no output schema', function (): void {
    expect(fn () => McpTools::call(AcmeServer::class, ProbeTool::class))->toThrow(AssertionFailedError::class, 'declares no outputSchema()');

    McpTools::call(AcmeServer::class, ProbeTool::class, checkSchema: false)->assertOk();
});

it('calls a tool given as an instance on a plain server, still checking its output schema', function (): void {
    McpTools::call(AcmeServer::class, new ProbeTool, checkSchema: false)
        ->assertOk()
        ->assertStructuredContent(['surface' => 'mcp', 'package' => 'acme']);

    expect(fn () => McpTools::call(AcmeServer::class, new ProbeTool))->toThrow(AssertionFailedError::class, 'declares no outputSchema()');
});

it('calls a tool given as an instance on a tool-search server, still checking its output schema', function (): void {
    app()->register(HooksServiceProvider::class);

    McpTools::call(SearchServer::class, new SearchableTool)
        ->assertOk()
        ->assertStructuredContent(['tool' => 'searchable-tool']);

    $outside = new InstanceHookTool(42);
    app(McpHooks::class)->tools(fn (Package $package): array => [$outside]);

    expect(fn () => McpTools::call(SearchServer::class, $outside))->toThrow(AssertionFailedError::class, 'answered outside its outputSchema()');

    McpTools::call(SearchServer::class, $outside, checkSchema: false)->assertOk();
});

/**
 * A MapTool answering the given content, added to every server through
 * McpHooks so both fixture servers hold it.
 *
 * @param  array<array-key, mixed>  $answer
 */
function hookedMapTool(array $answer): MapTool
{
    app()->register(HooksServiceProvider::class);

    $tool = new MapTool($answer);
    app()->forgetInstance(McpHooks::class);
    app(McpHooks::class)->tools(fn (Package $package): array => [$tool]);

    return $tool;
}

it('accepts a tool answering JSON objects, empty ones included, on a plain and a tool-search server', function (array $answer, string $text): void {
    $tool = hookedMapTool($answer);

    McpTools::call(AcmeServer::class, $tool)->assertOk()->assertSee($text);
    McpTools::call(SearchServer::class, $tool)->assertOk()->assertSee($text);
})->with([
    'an empty map' => [['labels' => (object) [], 'tags' => []], '{"labels":{},"tags":[]}'],
    'a filled map' => [['labels' => (object) ['region' => 'State'], 'tags' => ['a']], '{"labels":{"region":"State"},"tags":["a"]}'],
]);

it('fails a tool whose output breaks its schema on either server, objects and lists kept apart', function (array $answer, string $violation): void {
    $tool = hookedMapTool($answer);

    expect(fn () => McpTools::call(AcmeServer::class, $tool))->toThrow(AssertionFailedError::class, $violation)
        ->and(fn () => McpTools::call(SearchServer::class, $tool))->toThrow(AssertionFailedError::class, $violation);
})->with([
    'an object for a list' => [['labels' => (object) [], 'tags' => (object) []], '$.tags: expected array, got object'],
    'a list for an object' => [['labels' => ['a'], 'tags' => []], '$.labels: expected object, got array'],
]);

it('fails a tool whose structured content is not a JSON object', function (): void {
    $tool = hookedMapTool(['a', 'b']);

    expect(fn () => McpTools::call(AcmeServer::class, $tool))->toThrow(AssertionFailedError::class, 'structuredContent must be a JSON object');
});

it('lists the actions a surface cannot reach, less the deliberate exceptions', function (): void {
    $dir = scratch([
        'Actions/CreateWidgetAction.php' => '<?php',
        'Actions/ShipWidgetAction.php' => '<?php',
        'Actions/LoginAction.php' => '<?php',
        'Http/WidgetRequest.php' => '<?php // CreateWidgetAction',
        'Mcp/WidgetTool.php' => '<?php // CreateWidgetAction ShipWidgetAction',
    ]);

    expect(Parity::gaps($dir.'/Actions/*.php', ['http' => $dir.'/Http/*.php', 'mcp' => $dir.'/Mcp/*.php'], ['LoginAction' => ['http', 'mcp']]))
        ->toBe(['http' => ['ShipWidgetAction']]);
});

it('lists the domain classes and the actions missing their events', function (): void {
    $domains = dirname(__DIR__).'/Fixtures/Acme/Domains';
    $dir = scratch(['Actions/SilentAction.php' => "<?php\n\nfinal class SilentAction {}\n"]);

    expect(Arch::domainNamespaces('RefactorCircus\\Keystone\\Tests\\Fixtures\\Acme', $domains, 'Models'))->toBe(['RefactorCircus\\Keystone\\Tests\\Fixtures\\Acme\\Domains\\Widget\\Models'])
        ->and(Arch::domainClasses('RefactorCircus\\Keystone\\Tests\\Fixtures\\Acme', $domains, 'Models'))->toBe([WidgetModel::class])
        ->and(Arch::actionEventGaps($dir.'/Actions/*.php'))->toBe(['SilentAction' => ['starting', 'finished']]);
});

it('lists the models missing a lifecycle event', function (): void {
    expect(Arch::modelEventGaps([WidgetModel::class]))->toBe([
        'WidgetModel' => ['creating', 'updating', 'updated', 'saving', 'saved', 'deleting', 'deleted', 'replicating'],
    ]);
});

it('lists the actions that write outside a transaction', function (): void {
    $dir = scratch([
        'Actions/CreateWidgetAction.php' => "<?php\n\nWidgetModel::query()->create([]);\n",
        'Actions/UpdateWidgetAction.php' => "<?php\n\nDB::transaction(fn () => \$widget->update([]));\n",
        'Actions/ShowWidgetAction.php' => "<?php\n\nreturn \$widget->load('parts');\n",
    ]);

    expect(Arch::writesOutsideTransactions($dir.'/Actions/*.php'))->toBe(['CreateWidgetAction'])
        ->and(Arch::writesOutsideTransactions($dir.'/Actions/*.php', ['load']))->toBe(['CreateWidgetAction', 'ShowWidgetAction']);
});

it('lists the models without a configured policy', function (): void {
    expect(Arch::modelsWithoutPolicies([WidgetModel::class], []))->toBe(['WidgetModel'])
        ->and(Arch::modelsWithoutPolicies([WidgetModel::class], [WidgetModel::class => 'Missing\\Policy']))->toBe(['WidgetModel'])
        ->and(Arch::modelsWithoutPolicies([WidgetModel::class], [WidgetModel::class => ProbeTool::class]))->toBe([]);
});

it('lists the files that name a table as a literal', function (): void {
    $dir = scratch([
        'migrations/create.php' => "<?php\n\nSchema::create('acme_widgets', fn () => null);\n",
        'migrations/parts.php' => "<?php\n\nSchema::create(Tables::name('parts'), fn () => null);\n",
    ]);

    expect(Arch::literalTableNames($dir.'/migrations/*.php', ['acme_widgets', 'acme_parts']))->toBe(['create.php' => ['acme_widgets']]);
});

it('lists the files that reach the default connection instead of the package one', function (): void {
    $dir = scratch([
        'src/Facade.php' => "<?php\n\nDB::transaction(fn () => DB::table('x')->get());\nDB::table('y');\n",
        'src/Injected.php' => "<?php\n\nfinal class A { public function __construct(private ConnectionInterface \$db) {} }\n",
        'src/Package.php' => "<?php\n\nTables::db()->transaction(fn () => null);\n",
    ]);

    expect(Arch::defaultConnectionUses($dir.'/src/*.php'))->toBe([
        'Facade' => ['DB::transaction', 'DB::table'],
        'Injected' => ['ConnectionInterface $db'],
    ]);
});
