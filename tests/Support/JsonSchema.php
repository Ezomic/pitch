<?php

declare(strict_types=1);

namespace Tests\Support;

use stdClass;

/**
 * The subset of JSON Schema 2020-12 that Nutmeg's runner schemas use, enough to
 * check Pitch's payloads against them without a validator dependency.
 */
final class JsonSchema
{
    /** @var array<string, mixed> */
    private array $root;

    public function __construct(string $path)
    {
        /** @var array<string, mixed> $root */
        $root = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        $this->root = $root;
    }

    /**
     * @return list<string> one line per violation, empty when the value conforms
     */
    public function errors(mixed $value): array
    {
        $json = json_decode(json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), false, flags: JSON_THROW_ON_ERROR);

        return $this->check($this->root, $json, '');
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    private function check(array $schema, mixed $value, string $at): array
    {
        if (is_string($schema['$ref'] ?? null)) {
            return $this->check($this->resolve($schema['$ref']), $value, $at);
        }

        $type = $schema['type'] ?? null;
        if (is_string($type) && ! $this->isType($value, $type)) {
            return ["{$at}: expected {$type}"];
        }

        $errors = [];
        if (is_array($schema['enum'] ?? null) && ! in_array($value, $schema['enum'], true)) {
            $errors[] = "{$at}: not one of the allowed values";
        }
        if (is_int($value) || is_float($value)) {
            if (isset($schema['minimum']) && $value < $schema['minimum']) {
                $errors[] = "{$at}: below {$schema['minimum']}";
            }
            if (isset($schema['maximum']) && $value > $schema['maximum']) {
                $errors[] = "{$at}: above {$schema['maximum']}";
            }
        }
        if (is_string($value)) {
            $errors = [...$errors, ...$this->checkString($schema, $value, $at)];
        }
        if (is_array($value)) {
            $errors = [...$errors, ...$this->checkArray($schema, $value, $at)];
        }
        if ($value instanceof stdClass) {
            $errors = [...$errors, ...$this->checkObject($schema, $value, $at)];
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    private function checkString(array $schema, string $value, string $at): array
    {
        $errors = [];
        if (isset($schema['minLength']) && strlen($value) < $schema['minLength']) {
            $errors[] = "{$at}: shorter than {$schema['minLength']}";
        }
        if (isset($schema['maxLength']) && strlen($value) > $schema['maxLength']) {
            $errors[] = "{$at}: longer than {$schema['maxLength']}";
        }
        if (is_string($schema['pattern'] ?? null) && preg_match('/'.str_replace('/', '\/', $schema['pattern']).'/u', $value) !== 1) {
            $errors[] = "{$at}: does not match {$schema['pattern']}";
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<mixed>  $value
     * @return list<string>
     */
    private function checkArray(array $schema, array $value, string $at): array
    {
        $errors = [];
        if (isset($schema['minItems']) && count($value) < $schema['minItems']) {
            $errors[] = "{$at}: fewer than {$schema['minItems']} items";
        }
        if (isset($schema['maxItems']) && count($value) > $schema['maxItems']) {
            $errors[] = "{$at}: more than {$schema['maxItems']} items";
        }
        if (is_array($schema['items'] ?? null)) {
            foreach ($value as $i => $item) {
                $errors = [...$errors, ...$this->check($schema['items'], $item, "{$at}/{$i}")];
            }
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return list<string>
     */
    private function checkObject(array $schema, stdClass $value, string $at): array
    {
        $errors = [];
        $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];

        foreach (is_array($schema['required'] ?? null) ? $schema['required'] : [] as $key) {
            if (! property_exists($value, (string) $key)) {
                $errors[] = "{$at}/{$key}: required";
            }
        }
        foreach (get_object_vars($value) as $key => $item) {
            $sub = $properties[$key] ?? $schema['additionalProperties'] ?? null;
            if (is_array($sub)) {
                $errors = [...$errors, ...$this->check($sub, $item, "{$at}/{$key}")];
            }
        }

        return $errors;
    }

    private function isType(mixed $value, string $type): bool
    {
        return match ($type) {
            'object' => $value instanceof stdClass,
            'array' => is_array($value),
            'integer' => is_int($value),
            'number' => is_int($value) || is_float($value),
            'string' => is_string($value),
            'boolean' => is_bool($value),
            default => false,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function resolve(string $ref): array
    {
        $node = $this->root;
        foreach (explode('/', substr($ref, 2)) as $part) {
            $next = $node[$part] ?? null;
            assert(is_array($next));
            $node = $next;
        }

        /** @var array<string, mixed> $node */
        return $node;
    }
}
