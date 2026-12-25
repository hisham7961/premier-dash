<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills;

/**
 * Holds a value to the part of JSON schema the skills are written in: `type`, `enum`, `properties`, `required`, `items`,
 * the bounds of a number, a text and a list, `pattern` and the format `date`. What a schema does not name is a problem,
 * so that nothing slips in beside what was asked for, unless it says `additionalProperties`.
 */
final class Schema
{
    public const MISSING = 'missing';

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, string> what is wrong, by the path of the field
     */
    public static function problems(array $schema, mixed $value, string $at = ''): array
    {
        $types = (array) ($schema['type'] ?? []);

        if ($types !== [] && ! array_any($types, static fn (string $type): bool => self::is($type, $value, $schema))) {
            return [$at => 'type'];
        }

        if (isset($schema['enum']) && ! in_array($value, $schema['enum'], true)) {
            return [$at => 'not_offered'];
        }

        if (is_string($value)) {
            return self::ofAText($schema, $value, $at);
        }

        if (is_int($value)) {
            return ($schema['minimum'] ?? $value) > $value || ($schema['maximum'] ?? $value) < $value ? [$at => 'out_of_bounds'] : [];
        }

        if (! is_array($value)) {
            return [];
        }

        return isset($schema['items']) ? self::ofAList($schema, $value, $at) : self::ofFields($schema, $value, $at);
    }

    /** @param  array<string, mixed>  $schema */
    private static function is(string $type, mixed $value, array $schema): bool
    {
        return match ($type) {
            'string' => is_string($value),
            'integer' => is_int($value),
            'boolean' => is_bool($value),
            'null' => $value === null,
            'array' => is_array($value) && array_is_list($value),
            // An empty list and an object without a field are one in PHP.
            'object' => is_array($value) && ($value === [] || ! array_is_list($value)),
            default => false,
        };
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, string>
     */
    private static function ofAText(array $schema, string $value, string $at): array
    {
        $length = mb_strlen($value);
        $isADay = ($schema['format'] ?? null) !== 'date' || (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $day) === 1 && checkdate((int) $day[2], (int) $day[3], (int) $day[1]));

        return match (true) {
            $length < ($schema['minLength'] ?? 0) || $length > ($schema['maxLength'] ?? PHP_INT_MAX) => [$at => 'length'],
            isset($schema['pattern']) && preg_match('/'.str_replace('/', '\/', $schema['pattern']).'/u', $value) !== 1, ! $isADay => [$at => 'form'],
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<array-key, mixed>  $value
     * @return array<string, string>
     */
    private static function ofAList(array $schema, array $value, string $at): array
    {
        if (count($value) < ($schema['minItems'] ?? 0) || count($value) > ($schema['maxItems'] ?? PHP_INT_MAX)) {
            return [$at => 'length'];
        }

        $problems = [];

        foreach ($value as $number => $one) {
            $problems += self::problems($schema['items'], $one, $at.'.'.$number);
        }

        return $problems;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  array<array-key, mixed>  $value
     * @return array<string, string>
     */
    private static function ofFields(array $schema, array $value, string $at): array
    {
        $in = static fn (string|int $field): string => ltrim($at.'.'.$field, '.');
        $problems = [];

        foreach ($schema['required'] ?? [] as $field) {
            if (! isset($value[$field]) || $value[$field] === '' || $value[$field] === []) {
                $problems[$in($field)] = self::MISSING;
            }
        }

        if (! isset($schema['properties'])) {
            return $problems;
        }

        foreach ($value as $field => $one) {
            $of = $schema['properties'][$field] ?? null;
            $problems += $of === null ? (($schema['additionalProperties'] ?? false) === true ? [] : [$in($field) => 'not_known']) : self::problems($of, $one, $in($field));
        }

        return $problems;
    }
}
