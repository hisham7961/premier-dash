<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills\Ways;

use App\Domain\Analytics\Support\DateRange;

/** The fields several skills take in. */
final class Fields
{
    /** @return array<string, array<string, mixed>> */
    public static function days(): array
    {
        return ['range' => ['type' => 'string', 'enum' => DateRange::presets()], 'from' => self::day(), 'to' => self::day()];
    }

    /** @return array<string, mixed> */
    public static function day(): array
    {
        return ['type' => 'string', 'format' => 'date'];
    }

    /** @return array<string, mixed> */
    public static function words(int $most, int $least = 1): array
    {
        return ['type' => 'string', 'minLength' => $least, 'maxLength' => $most];
    }

    /** @return array<string, mixed> */
    public static function number(int $least = 1, int $most = PHP_INT_MAX): array
    {
        return ['type' => 'integer', 'minimum' => $least, 'maximum' => $most];
    }

    /**
     * @param  list<string>  $words
     * @return array<string, mixed>
     */
    public static function oneOf(array $words): array
    {
        return ['type' => 'string', 'enum' => array_values($words)];
    }

    /**
     * @param  array<string, mixed>  $of
     * @return array<string, mixed>
     */
    public static function several(array $of, int $most): array
    {
        return ['type' => 'array', 'items' => $of, 'maxItems' => $most];
    }

    /**
     * The days that were asked for, or a span that is usual for the skill.
     *
     * @param  array<string, mixed>  $input
     */
    public static function range(array $input, string $usual): DateRange
    {
        return isset($input['from'], $input['to']) ? DateRange::of($input['from'], $input['to']) : DateRange::preset($input['range'] ?? $usual);
    }
}
