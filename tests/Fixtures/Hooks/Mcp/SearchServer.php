<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Tests\Fixtures\Hooks\Mcp;

use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\ToolSearch;
use RefactorCircus\Keystone\Mcp\Server;
use RefactorCircus\Keystone\Tests\Fixtures\Hooks\Mcp\Tools\SearchableTool;

#[Name('Hooks')]
#[Version('1.0.0')]
#[Instructions('Search the hooks package.')]
final class SearchServer extends Server
{
    /**
     * @var array<int, class-string<Tool>>
     */
    public const array TOOLS = [
        SearchableTool::class,
    ];

    /**
     * @var array<int|string, Tool|class-string<Tool>|array<int, Tool|class-string<Tool>>>
     */
    protected array $tools = [ToolSearch::class => self::TOOLS];
}
