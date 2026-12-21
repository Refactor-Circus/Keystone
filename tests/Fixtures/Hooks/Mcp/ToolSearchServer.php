<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Tests\Fixtures\Hooks\Mcp;

use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\ToolSearch;
use RefactorCircus\Keystone\Mcp\Server;
use RefactorCircus\Keystone\Tests\Fixtures\Hooks\Mcp\Tools\AnswerTool;
use RefactorCircus\Keystone\Tests\Fixtures\Hooks\Mcp\Tools\MapTool;

/**
 * The tool-search twin of PlainToolsServer: the same tools behind ToolSearch.
 */
#[Name('Tool Search Tools')]
#[Version('1.0.0')]
final class ToolSearchServer extends Server
{
    /**
     * @var array<int|string, Tool|class-string<Tool>|array<int, Tool|class-string<Tool>>>
     */
    protected array $tools = [ToolSearch::class => [MapTool::class, AnswerTool::class]];
}
