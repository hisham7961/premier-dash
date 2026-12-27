<?php

declare(strict_types=1);

namespace App\Domain\Connect\Build;

use Illuminate\Support\Arr;

/**
 * What was proposed for a description, line by line: where it goes, what it rests on, how sure it is, and what a person
 * said to it. What turns on it (where a right goes, whose a row is, an amount, a currency, a day, a state) waits until
 * somebody takes it on, whoever proposed it. Only the rest stands in the description at once.
 */
final class Lines
{
    public const WAITING = 'waiting';

    /** It went in by itself: nobody has said anything to it yet. */
    public const STOOD = 'stood';

    /** A person took it on. */
    public const TAKEN = 'taken';

    public const LEFT = 'left';

    public const SURE = 'sure';

    public const LIKELY = 'likely';

    public const GUESSED = 'guess';

    public const MOST = 600;

    private const MOST_SAID = 6_000;

    /** Whoever proposed them, these are never taken on without a person. */
    private const WAITS_BY_TYPE = ['money', 'currency', 'moment', 'day', 'one_of', 'person', 'private', 'key', 'rate', 'quantity'];

    private const WAITS_BY_NAME = ['sku', 'barcode', 'number', 'order_number', 'order_key', 'lot'];

    private const WAITS_BY_PLACE = '/^(?:hosts|settings|auth|probe|sources|costs|messages)(?:\.|$)/';

    /**
     * @param  mixed  $value  as it would stand in the manifest
     * @param  ?string  $says  the very words it rests on
     * @param  ?string  $source  where they stand: an address, or a place in a description
     * @return array<string, mixed>
     */
    public static function line(string $at, mixed $value, string $because, string $sure, string $by, ?string $says = null, ?string $source = null, ?string $type = null): array
    {
        $needs = self::needsAPerson($at, $type) || self::isAPost($at, $value);

        return [
            'at' => $at, 'value' => $value, 'because' => $because, 'sure' => $sure, 'by' => $by, 'says' => $says === null ? null : mb_substr($says, 0, self::MOST_SAID), 'source' => $source === null ? null : mb_substr($source, 0, 400),
            'type' => $type, 'needs' => $needs, 'state' => $needs ? self::WAITING : self::STOOD,
        ];
    }

    public static function needsAPerson(string $at, ?string $type): bool
    {
        $field = (string) array_last(explode('.', $at));

        return preg_match(self::WAITS_BY_PLACE, $at) === 1 || (str_contains($at, '.map.') && ($type === null || in_array($type, self::WAITS_BY_TYPE, true) || in_array($field, [...self::WAITS_BY_NAME, 'key', 'seen_at', 'is_gone'], true)));
    }

    /** What is asked by POST could change something, so whether it only reads is the word of a person each time. */
    private static function isAPost(string $at, mixed $value): bool
    {
        return preg_match('/(?:^|\.)ask$/', $at) === 1 && is_array($value) && strtoupper((string) (is_scalar($value['method'] ?? null) ? $value['method'] : 'GET')) !== 'GET';
    }

    /**
     * New ones behind those that stand. What was said of a place before stays said: the same proposal is not asked again.
     *
     * @param  list<array<string, mixed>>  $standing
     * @param  list<array<string, mixed>>  $new
     * @return list<array<string, mixed>>
     */
    public static function with(array $standing, array $new): array
    {
        $last = max([0, ...array_column($standing, 'id')]);

        foreach ($new as $one) {
            if (count($standing) >= self::MOST) {
                break;
            }

            if (array_any($standing, static fn (array $its): bool => $its['at'] === $one['at'] && $its['value'] == $one['value'] && ($its['source'] ?? null) === ($one['source'] ?? null))) {
                continue;
            }

            $standing[] = ['id' => ++$last] + $one;
        }

        return $standing;
    }

    /** @param  array<string, mixed>  $told  @param  array<string, mixed>  $line  @return array<string, mixed> */
    public static function put(array $told, array $line): array
    {
        Arr::set($told, $line['at'], $line['value']);

        return $told;
    }

    /** A line that went in by itself and was written otherwise since is no longer what stands. @param list<array<string, mixed>> $lines @param array<string, mixed> $told @return list<array<string, mixed>> */
    public static function after(array $lines, array $told): array
    {
        return array_map(static fn (array $one): array => $one['state'] === self::STOOD && Arr::get($told, $one['at']) != $one['value'] ? ['state' => self::LEFT] + $one : $one, $lines);
    }

    /** @param  list<array<string, mixed>>  $lines  @return list<array<string, mixed>> */
    public static function waiting(array $lines): array
    {
        return array_values(array_filter($lines, static fn (array $one): bool => $one['state'] === self::WAITING));
    }
}
