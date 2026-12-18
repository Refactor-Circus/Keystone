<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Testing;

use Laravel\Mcp\Request;
use Laravel\Mcp\Server\Testing\TestResponse;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\ExecuteTools;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use Laravel\Mcp\Transport\JsonRpcResponse;
use PHPUnit\Framework\Assert;
use RefactorCircus\Keystone\Mcp\Server;

/**
 * Call a package's MCP tool in a test the way a client reaches it: through
 * the server's `execute_tools` tool search when it has one, else directly,
 * as the signed-in user.
 *
 * The single result is lifted back to the top level, so the usual
 * TestResponse assertions apply to the tool that ran. A structured answer is
 * checked against the tool's output schema as the client receives it (its
 * JSON form, so `(object) $map` answers `{}` and passes an `object` field) -
 * a missing schema, a field it does not declare, or a top level that is not
 * a JSON object fails the test - unless `$checkSchema` is false.
 *
 *     McpTools::call(ShowroomServer::class, ListProductsTool::class, ['per_page' => 5])->assertOk();
 *
 * The tool may be given as an instance, such as one another package adds
 * through `McpHooks`; the server answers with the tool it holds by that name.
 */
final class McpTools
{
    /**
     * @param  class-string<Server>  $server
     * @param  class-string<Tool>|Tool  $tool
     * @param  array<string, mixed>  $arguments
     */
    public static function call(string $server, string|Tool $tool, array $arguments = [], bool $checkSchema = true): TestResponse
    {
        $entryPoints = (new $server(new FakeTransporter))->createContext()->tools();

        $execute = $entryPoints->first(fn (mixed $candidate): bool => $candidate instanceof ExecuteTools);

        /** @var Tool $primitive */
        $primitive = is_string($tool) ? app($tool) : $tool;

        // A server without tool search answers its tools directly.
        if (! $execute instanceof ExecuteTools) {
            $response = $server::tool($tool, $arguments);
            /** @var array{result?: array{structuredContent?: mixed, isError?: bool}} $payload */
            $payload = (fn (): array => $this->response->toArray())->call($response);
            $result = $payload['result'] ?? [];

            if ($checkSchema && isset($result['structuredContent']) && ($result['isError'] ?? false) !== true) {
                self::assertMatchesSchema($primitive, $result['structuredContent']);
            }

            return $response;
        }

        $envelope = $execute->handle(new Request([
            'calls' => [['name' => $primitive->name(), 'arguments' => $arguments]],
        ]));

        $first = $envelope[0] ?? null;
        $json = (string) $first?->content();

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        /** @var array<string, mixed> $result */
        $result = $decoded['results'][0] ?? [];

        // Decoded again with objects kept, so `{}` is not flattened to `[]`.
        /** @var object{results?: array<int, object{structuredContent?: mixed}>} $wire */
        $wire = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        $structured = $wire->results[0]->structuredContent ?? null;

        if ($checkSchema && isset($result['structuredContent']) && ($result['isError'] ?? false) !== true) {
            self::assertMatchesSchema($primitive, $structured);
        }

        /** @var array<int, array<string, mixed>> $content */
        $content = $result['content'] ?? [];

        // Since laravel/mcp 1.0.2, execute_tools leaves out the JSON text copy of
        // structured content that a direct tools/call carries, so put it back.
        if (isset($result['structuredContent'])) {
            $mirror = json_encode($structured, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            if (! in_array($mirror, array_column($content, 'text'), true)) {
                $content[] = ['type' => 'text', 'text' => $mirror];
            }
        }

        return new TestResponse($primitive, JsonRpcResponse::result(1, array_filter([
            'content' => $content,
            'structuredContent' => $result['structuredContent'] ?? null,
            'isError' => $result['isError'] ?? false,
        ], fn (mixed $value): bool => $value !== null)));
    }

    /**
     * The content is judged as the client receives it: its JSON form, which
     * the MCP tools spec requires to be an object.
     */
    private static function assertMatchesSchema(Tool $tool, mixed $content): void
    {
        /** @var array<string, mixed> $schema */
        $schema = $tool->toArray()['outputSchema'] ?? [];

        Assert::assertNotSame([], $schema, $tool->name().' answers with structured content but declares no outputSchema().');

        $notAnObject = StructuredSchema::violations(['type' => 'object'], $content);
        Assert::assertSame([], $notAnObject, $tool->name().' answered structured content that is not a JSON object: structuredContent must be a JSON object.');

        $violations = StructuredSchema::violations($schema, $content);
        Assert::assertSame([], $violations, $tool->name().' answered outside its outputSchema(): '.implode('; ', $violations));
    }
}
