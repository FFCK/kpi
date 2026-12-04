<?php

namespace App\Tests\Support;

/**
 * Validates a decoded JSON value against a schema of the generated OpenAPI document (contract tests).
 *
 * Only the subset of JSON Schema used by the documented responses is supported: `$ref` to
 * `#/components/schemas/…`, `type` (single or list, `null` included), `nullable`, `enum`, `required`,
 * `properties`, `additionalProperties`, `items`, `allOf` and `anyOf`. Any other keyword is reported as an error
 * rather than silently ignored, so that a schema can never pass because the validator did not read it.
 *
 * The value must be decoded with objects as `stdClass` (`json_decode($json, false)`): it is what tells
 * a JSON object from a JSON array, an empty `{}` from an empty `[]` included.
 */
final class OpenApiSchemaValidator
{
    private const REF_PREFIX = '#/components/schemas/';

    /** Annotation keywords: they describe, they do not constrain. */
    private const ANNOTATIONS = ['description', 'example', 'examples', 'format', 'title', 'default', 'deprecated'];

    private const CONSTRAINTS = [
        '$ref', 'type', 'nullable', 'enum', 'required', 'properties', 'additionalProperties', 'items', 'allOf', 'anyOf',
    ];

    /** @param array<string, mixed> $document OpenAPI document, decoded as associative arrays */
    public function __construct(private readonly array $document)
    {
    }

    /**
     * @param array<string, mixed> $schema
     *
     * @return list<string> one message per violation, prefixed with its JSON path; empty when the value is valid
     */
    public function validate(mixed $value, array $schema, string $path = '$'): array
    {
        $unsupported = array_diff(array_keys($schema), self::CONSTRAINTS, self::ANNOTATIONS);
        if ($unsupported !== []) {
            return [sprintf('%s: unsupported schema keyword(s) %s', $path, implode(', ', $unsupported))];
        }

        if (isset($schema['$ref'])) {
            return $this->validate($value, $this->resolve($schema['$ref']), $path);
        }

        if (isset($schema['anyOf'])) {
            return $this->validateAnyOf($value, $schema['anyOf'], $path);
        }

        $errors = [];
        foreach ($schema['allOf'] ?? [] as $part) {
            array_push($errors, ...$this->validate($value, $part, $path));
        }

        if ($value === null) {
            return $this->acceptsNull($schema) ? $errors : [...$errors, sprintf('%s: null is not allowed', $path)];
        }

        if (isset($schema['type']) && !$this->matchesType($value, $schema['type'])) {
            return [...$errors, sprintf('%s: expected %s, got %s', $path, implode('|', (array) $schema['type']), get_debug_type($value))];
        }

        if (isset($schema['enum']) && !in_array($value, $schema['enum'], true)) {
            $errors[] = sprintf('%s: %s is not one of %s', $path, json_encode($value), json_encode($schema['enum']));
        }

        if ($value instanceof \stdClass) {
            array_push($errors, ...$this->validateObject($value, $schema, $path));
        }

        if (is_array($value) && isset($schema['items'])) {
            foreach ($value as $index => $item) {
                array_push($errors, ...$this->validate($item, $schema['items'], sprintf('%s[%d]', $path, $index)));
            }
        }

        return $errors;
    }

    /**
     * @param list<array<string, mixed>> $branches
     *
     * @return list<string>
     */
    private function validateAnyOf(mixed $value, array $branches, string $path): array
    {
        $errors = [];
        foreach ($branches as $branch) {
            $branchErrors = $this->validate($value, $branch, $path);
            if ($branchErrors === []) {
                return [];
            }
            array_push($errors, ...$branchErrors);
        }

        return [sprintf('%s: matches none of the anyOf schemas (%s)', $path, implode('; ', $errors))];
    }

    /**
     * @param array<string, mixed> $schema
     *
     * @return list<string>
     */
    private function validateObject(\stdClass $object, array $schema, string $path): array
    {
        $errors = [];
        $properties = $schema['properties'] ?? [];

        foreach ($schema['required'] ?? [] as $name) {
            if (!property_exists($object, $name)) {
                $errors[] = sprintf('%s: missing required property "%s"', $path, $name);
            }
        }

        foreach (get_object_vars($object) as $name => $propertyValue) {
            $propertyPath = $path . '.' . $name;
            if (isset($properties[$name])) {
                array_push($errors, ...$this->validate($propertyValue, $properties[$name], $propertyPath));
            } elseif (($schema['additionalProperties'] ?? true) === false) {
                $errors[] = sprintf('%s: property not documented', $propertyPath);
            } elseif (is_array($schema['additionalProperties'] ?? null)) {
                array_push($errors, ...$this->validate($propertyValue, $schema['additionalProperties'], $propertyPath));
            }
        }

        return $errors;
    }

    /** @param array<string, mixed> $schema */
    private function acceptsNull(array $schema): bool
    {
        if (isset($schema['$ref'])) {
            return $this->acceptsNull($this->resolve($schema['$ref']));
        }

        return ($schema['nullable'] ?? false) === true
            || in_array('null', (array) ($schema['type'] ?? []), true)
            || (!isset($schema['type']) && !isset($schema['allOf']) && !isset($schema['anyOf']));
    }

    /** @param string|list<string> $types */
    private function matchesType(mixed $value, string|array $types): bool
    {
        foreach ((array) $types as $type) {
            $matches = match ($type) {
                'object' => $value instanceof \stdClass,
                'array' => is_array($value),
                'string' => is_string($value),
                // JSON Schema: an integer is a number without fractional part (1.0 included)
                'integer' => is_int($value) || (is_float($value) && floor($value) === $value),
                'number' => is_int($value) || is_float($value),
                'boolean' => is_bool($value),
                'null' => $value === null,
                default => throw new \LogicException(sprintf('Unknown JSON Schema type "%s"', $type)),
            };
            if ($matches) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, mixed> */
    private function resolve(string $ref): array
    {
        if (!str_starts_with($ref, self::REF_PREFIX)) {
            throw new \LogicException(sprintf('Only local component references are supported, got "%s"', $ref));
        }
        $name = substr($ref, strlen(self::REF_PREFIX));

        return $this->document['components']['schemas'][$name]
            ?? throw new \LogicException(sprintf('Schema "%s" is not defined in the OpenAPI document', $name));
    }
}
