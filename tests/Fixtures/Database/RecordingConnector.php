<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Tests\Fixtures\Database;

use Illuminate\Database\Connectors\ConnectorInterface;

/**
 * Stands in for a real server: every connection is an in-memory one that
 * records what the guard ran on it.
 */
final class RecordingConnector implements ConnectorInterface
{
    public int $connections = 0;

    public function __construct(private readonly bool $fails = false) {}

    /**
     * @param  array<array-key, mixed>  $config
     */
    public function connect(array $config): RecordingPdo
    {
        $this->connections++;

        return new RecordingPdo($this->fails);
    }
}
