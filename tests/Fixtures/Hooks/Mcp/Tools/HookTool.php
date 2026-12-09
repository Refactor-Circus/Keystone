<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Tests\Fixtures\Hooks\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Keystone\Mcp\Tool;

/**
 * A tool another package adds to a server by class name through McpHooks.
 */
#[Description('A tool added to every server by a hook.')]
final class HookTool extends Tool
{
    public function handle(): ResponseFactory
    {
        return Response::structured(['tool' => $this->name()]);
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'tool' => $schema->string()->required(),
        ];
    }
}
