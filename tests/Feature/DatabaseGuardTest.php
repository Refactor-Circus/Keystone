<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Connectors\ConnectorInterface;
use Illuminate\Database\Console\Migrations\FreshCommand;
use Illuminate\Database\Console\Migrations\RefreshCommand;
use Illuminate\Database\Console\Migrations\ResetCommand;
use Illuminate\Database\Console\Migrations\RollbackCommand;
use Illuminate\Database\Console\Seeds\SeedCommand;
use Illuminate\Database\Console\WipeCommand;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RefactorCircus\Keystone\Database\DatabaseGuard;
use RefactorCircus\Keystone\Exceptions\SharedDatabaseException;
use RefactorCircus\Keystone\Tests\Fixtures\Database\RecordingConnector;

/**
 * The commands Laravel can prohibit. The switch is static, so each test puts
 * it back.
 */
const PROHIBITABLE = [SeedCommand::class, FreshCommand::class, RefreshCommand::class, ResetCommand::class, RollbackCommand::class, WipeCommand::class];

beforeEach(function (): void {
    foreach (['mysql', 'mariadb', 'pgsql', 'sqlsrv'] as $driver) {
        $this->app->instance("db.connector.{$driver}", new RecordingConnector);
    }
});

afterEach(function (): void {
    foreach (PROHIBITABLE as $command) {
        $command::prohibit(false);
    }

    // The test case rolls its migrations back after this.
    app()->detectEnvironment(fn (): string => 'testing');
    config(['database.default' => 'testing']);
});

function guardIn(string $environment): DatabaseGuard
{
    app()->detectEnvironment(fn (): string => $environment);

    $guard = app(DatabaseGuard::class);
    $guard->enforce();

    return $guard;
}

/**
 * @param  array<string, mixed>  $config
 */
function connectionNamed(string $name, array $config): void
{
    config(["database.connections.{$name}" => ['driver' => 'mysql', 'database' => 'app', 'prefix' => '', ...$config]]);
}

it('tells a shared database from one on this machine', function (array $config, bool $shared): void {
    expect(app(DatabaseGuard::class)->isShared(['driver' => 'mysql', ...$config]))->toBe($shared);
})->with([
    'sqlite' => [['driver' => 'sqlite', 'host' => 'db.example.com'], false],
    'localhost' => [['host' => 'LOCALHOST'], false],
    '127.0.0.1' => [['host' => '127.0.0.1'], false],
    'ipv6 loopback' => [['host' => '[::1]'], false],
    'no host' => [[], false],
    'a socket path as host' => [['driver' => 'pgsql', 'host' => '/var/run/postgresql'], false],
    'a mysql socket' => [['host' => 'db.example.com', 'unix_socket' => '/tmp/mysql.sock'], false],
    'a socket the driver ignores' => [['driver' => 'pgsql', 'host' => 'db.example.com', 'unix_socket' => '/tmp/mysql.sock'], true],
    'a remote host' => [['host' => 'db.example.com'], true],
    'a name that starts like localhost' => [['host' => 'localhost.example.com'], true],
    'one remote host among local ones' => [['host' => ['127.0.0.1', 'db.example.com']], true],
    'a local url over a remote host' => [['host' => 'db.example.com', 'url' => 'mysql://u:p@127.0.0.1/app'], false],
    'a remote url over a local host' => [['host' => '127.0.0.1', 'url' => 'mysql://u:p@db.example.com/app'], true],
    'a remote read host' => [['host' => '127.0.0.1', 'read' => ['host' => ['db.example.com']]], true],
    'a remote write host' => [['host' => '127.0.0.1', 'write' => ['host' => 'db.example.com']], true],
    'a remote host in a list of read hosts' => [['host' => '127.0.0.1', 'read' => [['host' => '127.0.0.1'], ['host' => 'db.example.com']]], true],
    'a remote read url' => [['host' => '127.0.0.1', 'read' => ['url' => 'mysql://db.example.com/app']], true],
    'local read and write hosts' => [['host' => '127.0.0.1', 'read' => ['host' => 'localhost'], 'write' => ['host' => '::1']], false],
]);

it('takes a connection by name, and calls an unknown one not shared', function (): void {
    connectionNamed('erp', ['host' => 'db.example.com']);

    expect(app(DatabaseGuard::class)->isShared('erp'))->toBeTrue()
        ->and(app(DatabaseGuard::class)->isShared('missing'))->toBeFalse();
});

it('takes more hosts as this machine, whole names only', function (): void {
    $guard = app(DatabaseGuard::class)->allowHosts(['MySQL ', '']);

    expect($guard->isShared(['driver' => 'mysql', 'host' => 'mysql']))->toBeFalse()
        ->and($guard->isShared(['driver' => 'mysql', 'host' => 'mysql.example.com']))->toBeTrue();
});

it('opens a shared session read-only in local', function (string $driver, string $statement): void {
    guardIn('local');
    connectionNamed('erp', ['driver' => $driver, 'host' => 'db.example.com']);

    expect(DB::connection('erp')->getPdo()->statements)->toBe([$statement]);
})->with([
    ['mysql', 'SET SESSION TRANSACTION READ ONLY'],
    ['mariadb', 'SET SESSION TRANSACTION READ ONLY'],
    ['pgsql', 'SET SESSION CHARACTERISTICS AS TRANSACTION READ ONLY'],
]);

it('keeps the session read-only on the read and write hosts and after a reconnect', function (): void {
    guardIn('local');
    connectionNamed('erp', ['read' => ['host' => 'replica.example.com'], 'write' => ['host' => 'db.example.com']]);
    $connection = DB::connection('erp');

    expect($connection->getReadPdo()->statements)->toHaveCount(1)
        ->and($connection->getPdo()->statements)->toHaveCount(1);

    $connection->reconnect();

    expect($connection->getPdo()->statements)->toHaveCount(1);
});

it('leaves a database on this machine writable in local', function (): void {
    guardIn('local');
    connectionNamed('mine', ['host' => '127.0.0.1']);

    expect(DB::connection('mine')->getPdo()->statements)->toBe([]);
});

it('refuses a shared database whose sessions cannot be read-only', function (): void {
    guardIn('local');
    connectionNamed('erp', ['driver' => 'sqlsrv', 'host' => 'db.example.com']);

    expect(fn () => DB::connection('erp')->getPdo())->toThrow(SharedDatabaseException::class, 'cannot be opened read-only');
});

it('refuses a session the database did not make read-only', function (): void {
    $this->app->instance('db.connector.mysql', new RecordingConnector(fails: true));
    guardIn('local');
    connectionNamed('erp', ['host' => 'db.example.com']);

    expect(fn () => DB::connection('erp')->getPdo())->toThrow(SharedDatabaseException::class, 'cannot be opened read-only');
});

it('never connects to a shared database in testing', function (): void {
    $connector = new RecordingConnector;
    $this->app->instance('db.connector.mysql', $connector);
    guardIn('testing');
    connectionNamed('erp', ['host' => 'db.example.com']);

    expect(fn () => DB::connection('erp')->select('select 1'))->toThrow('Tests may not connect to a shared database')
        ->and($connector->connections)->toBe(0);
});

it('leaves connections alone in a deployed environment', function (): void {
    guardIn('production');
    connectionNamed('main', ['host' => 'db.example.com']);

    expect(DB::connection('main')->getPdo()->statements)->toBe([]);
});

it('does nothing until it is enforced', function (): void {
    app()->detectEnvironment(fn (): string => 'local');
    connectionNamed('erp', ['host' => 'db.example.com']);

    expect(DB::connection('erp')->getPdo()->statements)->toBe([]);
});

it('refuses each writing command against a shared connection', function (string $environment, string $command): void {
    app(Kernel::class)->rerouteSymfonyCommandEvents();
    guardIn($environment);
    connectionNamed('erp', ['host' => 'db.example.com']);

    expect(fn () => Artisan::call($command, ['--database' => 'erp', '--force' => true]))
        ->toThrow(SharedDatabaseException::class, "[{$command}] is refused: the connection [erp]");

    config(['database.default' => 'erp']);

    expect(fn () => Artisan::call($command, ['--force' => true]))->toThrow(SharedDatabaseException::class, "[{$command}] is refused");
})->with(['local', 'testing'])->with(['db:seed', 'db:wipe', 'migrate', 'migrate:fresh', 'migrate:refresh', 'migrate:reset', 'migrate:rollback']);

it('names neither the host nor the credentials in a refusal', function (): void {
    app(Kernel::class)->rerouteSymfonyCommandEvents();
    guardIn('local');
    connectionNamed('erp', ['url' => 'mysql://someone:hunter2@db.example.com/app']);

    try {
        Artisan::call('migrate', ['--database' => 'erp']);
    } catch (SharedDatabaseException $e) {
        expect($e->getMessage())->not->toContain('db.example.com')->not->toContain('hunter2')->not->toContain('someone');

        return;
    }

    $this->fail('The command was not refused.');
});

it('runs the same commands against this machine, and reading ones against a shared one', function (): void {
    app(Kernel::class)->rerouteSymfonyCommandEvents();
    guardIn('local');
    connectionNamed('erp', ['host' => 'db.example.com']);

    expect(Artisan::call('migrate', ['--force' => true]))->toBe(0)
        ->and(Artisan::call('migrate:rollback', ['--force' => true]))->toBe(0);

    config(['database.default' => 'erp']);

    expect(Artisan::call('list'))->toBe(0);
});

it('refuses seeding and destructive migrations in a deployed environment, and still migrates', function (string $environment): void {
    guardIn($environment);

    foreach (['db:seed', 'db:wipe', 'migrate:fresh', 'migrate:refresh', 'migrate:reset', 'migrate:rollback'] as $command) {
        $this->artisan($command, ['--force' => true])->expectsOutputToContain('prohibited')->assertFailed();
    }

    $this->artisan('migrate', ['--force' => true])->assertSuccessful();
})->with(['production', 'staging']);

it('can be enforced twice without wrapping a connector twice', function (): void {
    guardIn('local')->enforce();
    connectionNamed('erp', ['host' => 'db.example.com']);

    expect(DB::connection('erp')->getPdo()->statements)->toHaveCount(1)
        ->and(app('db.connector.mysql'))->toBeInstanceOf(ConnectorInterface::class);
});
