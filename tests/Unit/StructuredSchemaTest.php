<?php

declare(strict_types=1);

use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\Pagination\LengthAwarePaginator;
use RefactorCircus\Keystone\Testing\StructuredSchema;
use RefactorCircus\Keystone\Tests\Fixtures\Resources\GadgetResource;

/**
 * A tool output schema, as laravel/mcp serializes it.
 *
 * @param  array<string, mixed>  $properties
 * @return array<string, mixed>
 */
function outputSchema(array $properties): array
{
    return (new JsonSchemaTypeFactory)->object($properties)->toArray();
}

it('accepts content that matches, including nullable and paginated lists', function (): void {
    $schema = new JsonSchemaTypeFactory;
    $page = new LengthAwarePaginator([['name' => 'A']], total: 1, perPage: 15, currentPage: 1);

    expect(StructuredSchema::violations(outputSchema(GadgetResource::collectionSchema($schema)), GadgetResource::collection($page)->toStructuredResponse()->getStructuredContent()))->toBe([])
        ->and(StructuredSchema::violations(outputSchema(GadgetResource::structuredSchema($schema)), ['data' => ['name' => 'Gear']]))->toBe([])
        ->and(StructuredSchema::violations(outputSchema(['note' => $schema->string()->nullable()->required()]), ['note' => null]))->toBe([]);
});

it('reports missing, mistyped, undeclared and out-of-enum fields by path', function (): void {
    $schema = new JsonSchemaTypeFactory;

    expect(StructuredSchema::violations(outputSchema(GadgetResource::structuredSchema($schema)), ['data' => ['name' => 5, 'colour' => 'red']]))->toBe([
        '$.data.name: expected string, got int',
        '$.data.colour: not declared in the schema',
    ])->and(StructuredSchema::violations(outputSchema(['status' => $schema->string()->enum(['a'])->required(), 'id' => $schema->integer()->required()]), ['status' => 'b']))->toBe([
        '$.id: required but missing',
        '$.status: "b" is not one of ["a"]',
    ]);
});

it('accepts an empty JSON object for an object, whatever PHP shape it comes in', function (mixed $empty): void {
    $schema = new JsonSchemaTypeFactory;

    expect(StructuredSchema::violations(outputSchema(['labels' => $schema->object()->required()]), ['labels' => $empty]))->toBe([]);
})->with([
    'an object cast' => fn (): object => (object) [],
    'a stdClass' => fn (): stdClass => new stdClass,
    'an ArrayObject' => fn (): ArrayObject => new ArrayObject([]),
    'a JsonSerializable' => fn (): JsonSerializable => new class implements JsonSerializable
    {
        public function jsonSerialize(): object
        {
            return (object) [];
        }
    },
    'an empty array, as before' => fn (): array => [],
]);

it('accepts a non-empty map for an object and still checks its declared keys', function (mixed $map): void {
    $schema = new JsonSchemaTypeFactory;
    $declared = outputSchema(['labels' => $schema->object(['city' => $schema->string()->required()])->required()]);

    expect(StructuredSchema::violations(outputSchema(['labels' => $schema->object()->required()]), ['labels' => $map]))->toBe([])
        ->and(StructuredSchema::violations($declared, ['labels' => $map]))->toBe([])
        ->and(StructuredSchema::violations($declared, ['labels' => (object) ['region' => 'State']]))->toBe([
            '$.labels.city: required but missing',
            '$.labels.region: not declared in the schema',
        ]);
})->with([
    'a keyed array' => fn (): array => ['city' => 'Town'],
    'an object cast' => fn (): object => (object) ['city' => 'Town'],
    'an ArrayObject' => fn (): ArrayObject => new ArrayObject(['city' => 'Town']),
]);

it('keeps lists as arrays and refuses an object where a list is declared', function (): void {
    $schema = new JsonSchemaTypeFactory;
    $tags = outputSchema(['tags' => $schema->array()->items($schema->string())->required()]);

    expect(StructuredSchema::violations($tags, ['tags' => ['a', 'b']]))->toBe([])
        ->and(StructuredSchema::violations($tags, ['tags' => []]))->toBe([])
        ->and(StructuredSchema::violations($tags, ['tags' => ['a', 5]]))->toBe(['$.tags[1]: expected string, got int'])
        ->and(StructuredSchema::violations($tags, ['tags' => (object) []]))->toBe(['$.tags: expected array, got object'])
        ->and(StructuredSchema::violations($tags, ['tags' => ['first' => 'a']]))->toBe(['$.tags: expected array, got object']);
});

it('checks maps and lists nested at every level, naming each path', function (): void {
    $schema = new JsonSchemaTypeFactory;
    $rows = outputSchema([
        'meta' => $schema->object(['labels' => $schema->object()->required()])->required(),
        'rows' => $schema->array()->items($schema->object([
            'errors' => $schema->object(['postcode' => $schema->array()->items($schema->string())])->required(),
        ]))->required(),
    ]);

    expect(StructuredSchema::violations($rows, [
        'meta' => ['labels' => (object) []],
        'rows' => [['errors' => (object) []], ['errors' => ['postcode' => ['Too short.']]]],
    ]))->toBe([])->and(StructuredSchema::violations($rows, [
        'meta' => ['labels' => ['a']],
        'rows' => [['errors' => (object) ['postcode' => 'Too short.']]],
    ]))->toBe([
        '$.meta.labels: expected object, got array',
        '$.rows[0].errors.postcode: expected array, got string',
    ]);
});
