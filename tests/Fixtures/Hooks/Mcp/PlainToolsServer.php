<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Tests\Fixtures\Hooks\Mcp;

use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\Tool;
use RefactorCircus\Keystone\Mcp\Server;
use RefactorCircus\Keystone\Tests\Fixtures\Hooks\Mcp\Tools\AnswerTool;
use RefactorCircus\Keystone\Tests\Fixtures\Hooks\Mcp\Tools\MapTool;

/**
 * A plain server declaring tools built with their answer: a test binds the
 * instance it wants in the container before calling it.
 */
#[Name('Plain Tools')]
#[Version('1.0.0')]
final class PlainToolsServer extends Server
{
    /**
     * @var array<int|string, Tool|class-string<Tool>|array<int, Tool|class-string<Tool>>>
     */
    protected array $tools = [MapTool::class, AnswerTool::class];
}
