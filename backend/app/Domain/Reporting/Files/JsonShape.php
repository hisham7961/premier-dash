<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Files;

/**
 * Checks a decoded JSON value against the part of JSON Schema this application writes.
 *
 * Small on purpose: `type`, `enum`, `const`, `pattern`, `required`, `properties`,
 * `additionalProperties: false` and `items`. A keyword outside that list is refused rather than
 * skipped, because a schema that asks for something nobody checked reads as a check that passed.
 *
 * What it reports is where, never what: the place in the file goes into an error that is stored and
 * shown, and the value there may be somebody's name or salary.
 */
final class JsonShape
{
    /** @var list<string> */
    private const KEYWORDS = ['type', 'enum', 'const', 'pattern', 'required', 'properties', 'additionalProperties', 'items'];

    /** Said about a schema, and checked by nobody. */
    private const ANNOTATIONS = ['$schema', '$id', 'title', 'description'];

    /**
     * @param  array<string, mixed>  $schema
     * @return list<string> where the value departs from the schema, empty when it does not
     */
    public static function problems(array $schema, mixed $value, string $at = '$'): array
    {
        $unknown = array_diff(array_keys($schema), self::KEYWORDS, self::ANNOTATIONS);

        if ($unknown !== []) {
            throw new \LogicException('This schema uses '.implode(', ', $unknown).', which nothing here checks.');
        }

        if (isset($schema['type']) && ! self::isA($value, (array) $schema['type'])) {
            return [$at.': expected '.implode(' or ', (array) $schema['type'])];
        }

        $problems = [];

        if (array_key_exists('const', $schema) && $value !== $schema['const']) {
            $problems[] = $at.': not the declared value';
        }

        if (isset($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
            $problems[] = $at.': not one of the declared values';
        }

        if (isset($schema['pattern']) && is_string($value) && preg_match('/'.str_replace('/', '\/', $schema['pattern']).'/u', $value) !== 1) {
            $problems[] = $at.': does not read as declared';
        }

        if (is_array($value) && ! array_is_list($value) || ($value === [] && isset($schema['properties']))) {
            foreach ((array) ($schema['required'] ?? []) as $key) {
                if (! array_key_exists($key, $value)) {
                    $problems[] = $at.'.'.$key.': missing';
                }
            }

            foreach ($value as $key => $member) {
                $declared = $schema['properties'][$key] ?? null;

                if ($declared !== null) {
                    array_push($problems, ...self::problems($declared, $member, $at.'.'.$key));
                } elseif (($schema['additionalProperties'] ?? true) === false) {
                    $problems[] = $at.'.'.$key.': not declared';
                }
            }
        } elseif (is_array($value) && isset($schema['items'])) {
            foreach ($value as $index => $member) {
                array_push($problems, ...self::problems($schema['items'], $member, $at.'['.$index.']'));
            }
        }

        return $problems;
    }

    /** @param list<string> $types */
    private static function isA(mixed $value, array $types): bool
    {
        foreach ($types as $type) {
            $is = match ($type) {
                'string' => is_string($value),
                'integer' => is_int($value),
                'boolean' => is_bool($value),
                'null' => $value === null,
                'array' => is_array($value) && array_is_list($value),
                'object' => is_array($value) && ($value === [] || ! array_is_list($value)),
                default => throw new \LogicException("A schema names the type '{$type}', which JSON does not have."),
            };

            if ($is) {
                return true;
            }
        }

        return false;
    }
}
