<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Testing;

use stdClass;

/**
 * Checks an MCP tool's structured content against the output schema it
 * declares, so a test catches a resource and its schema drifting apart.
 *
 * The content is judged as the client receives it: its JSON form. A JSON
 * object - from a keyed array, `stdClass`, an `(object)` cast, an
 * `ArrayObject` or a `JsonSerializable` - matches `object`, empty or not; a
 * JSON array (a PHP list) matches `array`. An empty PHP array encodes as
 * `[]`, so it matches both. A keyed map that may be empty should be emitted
 * as `(object) $map`, so clients get `{}` rather than `[]`.
 *
 * It understands what the JSON Schema builder writes: `type` (one or a
 * list, `null` for nullable), `properties`, `required`, `items` and `enum`.
 * It is stricter than JSON Schema in one way: a field the content holds
 * but the schema does not declare is a violation, unless the object
 * declares no properties at all.
 *
 *     expect(StructuredSchema::violations($tool->toArray()['outputSchema'], $content))->toBe([]);
 */
final class StructuredSchema
{
    /**
     * Every way the value breaks the schema, each naming its path.
     *
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    public static function violations(array $schema, mixed $value, string $path = '$'): array
    {
        return self::check($schema, self::json($value), $path);
    }

    /**
     * The value as a client decodes it: JSON objects as `stdClass`, JSON
     * arrays as PHP lists.
     */
    private static function json(mixed $value): mixed
    {
        return json_decode(
            json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            associative: false,
            flags: JSON_THROW_ON_ERROR,
        );
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    private static function check(array $schema, mixed $value, string $path): array
    {
        $types = isset($schema['type']) ? (array) $schema['type'] : [];

        if ($types !== [] && ! self::matchesAny($types, $value)) {
            return [sprintf('%s: expected %s, got %s', $path, implode('|', $types), $value instanceof stdClass ? 'object' : get_debug_type($value))];
        }

        if (isset($schema['enum']) && is_array($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
            return [sprintf('%s: %s is not one of %s', $path, json_encode($value), json_encode($schema['enum']))];
        }

        if (is_array($value) && isset($schema['items']) && is_array($schema['items'])) {
            $violations = [];

            foreach ($value as $index => $item) {
                array_push($violations, ...self::check($schema['items'], $item, $path.'['.$index.']'));
            }

            return $violations;
        }

        if (($value instanceof stdClass || $value === []) && in_array('object', $types, true)) {
            return self::objectViolations($schema, $value instanceof stdClass ? get_object_vars($value) : [], $path);
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<array-key, mixed>  $value
     * @return list<string>
     */
    private static function objectViolations(array $schema, array $value, string $path): array
    {
        /** @var array<string, array<string, mixed>> $properties */
        $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
        $violations = [];

        foreach ((array) ($schema['required'] ?? []) as $required) {
            if (! array_key_exists($required, $value)) {
                $violations[] = sprintf('%s.%s: required but missing', $path, $required);
            }
        }

        foreach ($value as $key => $item) {
            if (isset($properties[$key])) {
                array_push($violations, ...self::check($properties[$key], $item, $path.'.'.$key));
            } elseif ($properties !== []) {
                $violations[] = sprintf('%s.%s: not declared in the schema', $path, $key);
            }
        }

        return $violations;
    }

    /**
     * @param  array<int, mixed>  $types
     */
    private static function matchesAny(array $types, mixed $value): bool
    {
        foreach ($types as $type) {
            $matches = match ($type) {
                'null' => $value === null,
                'string' => is_string($value),
                'integer' => is_int($value),
                'number' => is_int($value) || is_float($value),
                'boolean' => is_bool($value),
                // In JSON form only lists are arrays; an empty PHP array
                // encodes as `[]`, which PHP cannot tell from an empty map.
                'array' => is_array($value),
                'object' => $value instanceof stdClass || $value === [],
                default => true,
            };

            if ($matches) {
                return true;
            }
        }

        return false;
    }
}
