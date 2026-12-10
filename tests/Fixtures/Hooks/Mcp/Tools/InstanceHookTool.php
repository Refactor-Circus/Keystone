<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Tests\Fixtures\Hooks\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Keystone\Mcp\Tool;

/**
 * A tool another package adds as an instance through McpHooks: it answers
 * the value it was built with, which its output schema says is a string.
 */
#[Description('A tool added as an instance by a hook.')]
final class InstanceHookTool extends Tool
{
    public function __construct(private readonly string|int $answer = 'default') {}

    public function handle(): ResponseFactory
    {
        return Response::structured(['answer' => $this->answer]);
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'answer' => $schema->string()->required(),
        ];
    }
}
