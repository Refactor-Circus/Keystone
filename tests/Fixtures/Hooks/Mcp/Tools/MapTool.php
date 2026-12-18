<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Tests\Fixtures\Hooks\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Keystone\Mcp\Tool;

/**
 * A tool answering a keyed map (`labels`, an object that may be empty) and
 * a list (`tags`): it answers the content it was built with.
 */
#[Description('Answers a map of labels and a list of tags.')]
final class MapTool extends Tool
{
    /**
     * @param  array<array-key, mixed>  $answer
     */
    public function __construct(private readonly array $answer) {}

    public function name(): string
    {
        return 'map-tool';
    }

    public function handle(): ResponseFactory
    {
        /** @var array<string, mixed> $answer */
        $answer = $this->answer;

        return Response::structured($answer);
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'labels' => $schema->object()->required(),
            'tags' => $schema->array()->items($schema->string())->required(),
        ];
    }
}
