<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Tests\Fixtures\Unowned;

use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\Tool;
use RefactorCircus\Keystone\Mcp\Server;

/**
 * A server in a namespace no registered package owns.
 */
#[Name('Unowned')]
#[Version('1.0.0')]
#[Instructions('Declared unowned instructions.')]
final class UnownedServer extends Server
{
    /**
     * @var array<int|string, Tool|class-string<Tool>|array<int, Tool|class-string<Tool>>>
     */
    protected array $tools = [UnownedTool::class];
}
