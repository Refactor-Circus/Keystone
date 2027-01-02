<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Database;

use Illuminate\Database\Connectors\ConnectorInterface;
use PDO;
use RefactorCircus\Keystone\Exceptions\SharedDatabaseException;

/**
 * A driver's connector behind the {@see DatabaseGuard}.
 *
 * Laravel asks the connector for every PDO it opens - read, write, direct and
 * reconnected - with the one host it is about to use, so the decision here is
 * made on the host really connected to.
 */
final readonly class GuardedConnector implements ConnectorInterface
{
    public function __construct(
        private ConnectorInterface $connector,
        private DatabaseGuard $guard,
        private string $driver,
    ) {}

    /**
     * @param  array<array-key, mixed>  $config
     */
    public function connect(array $config): PDO
    {
        if (! $this->guard->protects($config)) {
            return $this->connector->connect($config);
        }

        if ($this->guard->refusesConnections()) {
            throw SharedDatabaseException::forTests($this->driver);
        }

        $statement = match ($this->driver) {
            'mysql', 'mariadb' => 'SET SESSION TRANSACTION READ ONLY',
            'pgsql' => 'SET SESSION CHARACTERISTICS AS TRANSACTION READ ONLY',
            default => throw SharedDatabaseException::withoutReadOnlySessions($this->driver),
        };

        $pdo = $this->connector->connect($config);

        // A silent error mode must not leave the session writable.
        if ($pdo->exec($statement) === false) {
            throw SharedDatabaseException::withoutReadOnlySessions($this->driver);
        }

        return $pdo;
    }
}
