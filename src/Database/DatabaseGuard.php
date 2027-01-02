<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Database;

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Connectors\ConnectorInterface;
use Illuminate\Database\Connectors\MariaDbConnector;
use Illuminate\Database\Connectors\MySqlConnector;
use Illuminate\Database\Connectors\PostgresConnector;
use Illuminate\Database\Connectors\SqlServerConnector;
use Illuminate\Database\Console\Seeds\SeedCommand;
use Illuminate\Support\Arr;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\DB;
use RefactorCircus\Keystone\Exceptions\SharedDatabaseException;

/**
 * Keeps a developer's machine and the test suite from changing a database
 * other people use. Off until the host calls {@see self::enforce()}.
 *
 * In `local` and `testing`, a connection to a host that is neither this
 * machine nor on the allow list is shared: its sessions open read-only, and
 * the commands that seed or migrate are refused against it. In `testing` it is
 * not connected to at all. In every other environment connections are left
 * alone, and seeding and the destructive migration commands are refused.
 */
final class DatabaseGuard
{
    /**
     * @var array<string, class-string<ConnectorInterface>>
     */
    private const array CONNECTORS = [
        'mysql' => MySqlConnector::class,
        'mariadb' => MariaDbConnector::class,
        'pgsql' => PostgresConnector::class,
        'sqlsrv' => SqlServerConnector::class,
    ];

    private const array WRITING_COMMANDS = [
        'db:seed',
        'db:wipe',
        'migrate',
        'migrate:fresh',
        'migrate:refresh',
        'migrate:reset',
        'migrate:rollback',
    ];

    /**
     * @var list<string>
     */
    private array $localHosts = ['localhost', '127.0.0.1', '::1'];

    private bool $enforced = false;

    public function __construct(
        private readonly Application $app,
        private readonly Repository $config,
        private readonly Dispatcher $events,
    ) {}

    /**
     * Treat more hosts as this machine, such as a container's service name.
     * Each is compared whole, ignoring case; there are no wildcards.
     *
     * @param  array<array-key, string>  $hosts
     */
    public function allowHosts(array $hosts): self
    {
        $this->localHosts = array_values(array_unique([
            ...$this->localHosts,
            ...array_filter(array_map($this->normalize(...), $hosts), fn (string $host): bool => $host !== ''),
        ]));

        return $this;
    }

    /**
     * Turn the guard on, from a service provider.
     *
     * Laravel's own refusals are static and so last for the process; they are
     * only ever switched on here, never off.
     */
    public function enforce(): void
    {
        if (! $this->enforced) {
            $this->enforced = true;
            $this->guardConnectors();
            $this->events->listen(CommandStarting::class, $this->refuseCommand(...));
        }

        if (! $this->sandboxed()) {
            SeedCommand::prohibit();
            DB::prohibitDestructiveCommands();
        }
    }

    /**
     * Whether any host of the connection - its url, read, write and direct
     * hosts included - is not this machine. Takes a connection's name or its
     * configuration.
     *
     * @param  string|array<array-key, mixed>  $connection
     */
    public function isShared(string|array $connection): bool
    {
        $config = is_array($connection) ? $connection : $this->config->get("database.connections.{$connection}");

        if (! is_array($config)) {
            return false;
        }

        $base = Arr::except($config, ['read', 'write', 'direct']);
        $candidates = [$base];

        foreach (['read', 'write', 'direct'] as $type) {
            $overrides = $config[$type] ?? null;

            if (! is_array($overrides)) {
                continue;
            }

            foreach (isset($overrides[0]) ? $overrides : [$overrides] as $override) {
                if (is_array($override)) {
                    $candidates[] = [...$this->parse($base), ...$override];
                }
            }
        }

        return array_any($candidates, $this->leavesThisMachine(...));
    }

    /**
     * Whether the guard has a say in opening this connection.
     *
     * @param  array<array-key, mixed>  $config
     */
    public function protects(array $config): bool
    {
        return $this->sandboxed() && $this->isShared($config);
    }

    public function refusesConnections(): bool
    {
        return $this->app->environment('testing') === true;
    }

    private function sandboxed(): bool
    {
        return $this->app->environment(['local', 'testing']) === true;
    }

    private function guardConnectors(): void
    {
        foreach (self::CONNECTORS as $driver => $connector) {
            $key = "db.connector.{$driver}";

            $this->app->bindIf($key, $connector);
            $this->app->extend($key, fn (ConnectorInterface $connector): GuardedConnector => new GuardedConnector($connector, $this, $driver));
        }
    }

    /**
     * The clear refusal, before the command starts. A command that calls one
     * of these itself is still held by the read-only session.
     */
    private function refuseCommand(CommandStarting $event): void
    {
        if (! $this->sandboxed() || ! in_array($event->command, self::WRITING_COMMANDS, true)) {
            return;
        }

        $connection = $event->input->hasOption('database')
            ? $event->input->getOption('database')
            : $event->input->getParameterOption('--database', null);

        if (! is_string($connection) || $connection === '') {
            $connection = $this->config->get('database.default');
        }

        if (is_string($connection) && $this->isShared($connection)) {
            throw SharedDatabaseException::forCommand($event->command, $connection);
        }
    }

    /**
     * @param  array<array-key, mixed>  $config
     */
    private function leavesThisMachine(array $config): bool
    {
        $config = $this->parse($config);

        $driver = $config['driver'] ?? null;

        if ($driver === 'sqlite' || (in_array($driver, ['mysql', 'mariadb'], true) && filled($config['unix_socket'] ?? null))) {
            return false;
        }

        return array_any(
            Arr::wrap($config['host'] ?? null),
            fn (mixed $host): bool => ! is_string($host) || ! $this->isThisMachine($host),
        );
    }

    /**
     * An empty host and a path are both a local socket.
     */
    private function isThisMachine(string $host): bool
    {
        $host = $this->normalize($host);

        return $host === '' || str_starts_with($host, '/') || in_array($host, $this->localHosts, true);
    }

    private function normalize(string $host): string
    {
        return trim(strtolower(trim($host)), '[]');
    }

    /**
     * @param  array<array-key, mixed>  $config
     * @return array<array-key, mixed>
     */
    private function parse(array $config): array
    {
        return (new ConfigurationUrlParser)->parseConfiguration($config);
    }
}
