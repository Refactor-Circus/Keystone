<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Exceptions;

use LogicException;

/**
 * A step the database guard refuses because the database is not on this
 * machine. Messages name the connection or driver only, never the host.
 */
final class SharedDatabaseException extends LogicException
{
    public static function forCommand(string $command, string $connection): self
    {
        return new self("[{$command}] is refused: the connection [{$connection}] points at a shared database, not one on this machine.");
    }

    public static function forTests(string $driver): self
    {
        return new self("Tests may not connect to a shared database: a [{$driver}] connection points at a host that is not this machine.");
    }

    public static function withoutReadOnlySessions(string $driver): self
    {
        return new self("A shared [{$driver}] database is refused here: its sessions cannot be opened read-only.");
    }
}
