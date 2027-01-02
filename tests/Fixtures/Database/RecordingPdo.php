<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Tests\Fixtures\Database;

use PDO;

final class RecordingPdo extends PDO
{
    /**
     * @var list<string>
     */
    public array $statements = [];

    public function __construct(private readonly bool $fails = false)
    {
        parent::__construct('sqlite::memory:');
    }

    public function exec(string $statement): int|false
    {
        $this->statements[] = $statement;

        return $this->fails ? false : 0;
    }
}
