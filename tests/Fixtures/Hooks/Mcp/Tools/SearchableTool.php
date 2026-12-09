<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Tests\Fixtures\Hooks\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Keystone\Mcp\Tool;

#[Description('A tool the hooks package declares behind tool search.')]
final class SearchableTool extends Tool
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
