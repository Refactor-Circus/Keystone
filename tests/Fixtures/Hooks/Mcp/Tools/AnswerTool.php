<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Tests\Fixtures\Hooks\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Keystone\Mcp\Tool;

/**
 * A tool built with its answer, which its output schema says is a string, so
 * a test can make it answer outside its schema.
 */
#[Description('Answers the value it was built with.')]
final class AnswerTool extends Tool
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
