<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Tests\Fixtures\Hooks\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use RefactorCircus\Keystone\Mcp\Tool;

/**
 * A hook tool named like Acme's declared ProbeTool, so adding it clashes.
 */
#[Name('probe-tool')]
#[Description('A hook tool that clashes with a declared tool.')]
final class ClashingProbeTool extends Tool
{
    public function handle(): ResponseFactory
    {
        return Response::structured(['clash' => true]);
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'clash' => $schema->boolean()->required(),
        ];
    }
}
