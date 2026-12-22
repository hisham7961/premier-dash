<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

/**
 * One recorded value behind a finding, labelled in both languages.
 *
 * Each check compares different things, and a client that had to know the name of every one of
 * them would go out of date with the next check. So the label travels with the value, and what the
 * value is — money, a quantity, a date — says how to print it.
 *
 * A check is opened by one permission, and now and then one value inside it needs another: the
 * amount of a journal entry that touches payroll, say. Such a value names the permissions that open
 * it, and `Evidence::shownTo()` withholds it from everybody else while the finding stays.
 *
 * @phpstan-type Value array{label: string, label_ar: string, value: ?string, value_ar?: string, kind: string, currency: ?string, needs: list<string>}
 */
final class Fact
{
    public const MONEY = 'money';

    public const QUANTITY = 'quantity';

    public const COUNT = 'count';

    public const DATE = 'date';

    /** A code or a reference, printed as recorded. */
    public const TEXT = 'text';

    /** @return Value */
    public static function money(string $label, string $labelAr, mixed $value, ?string $currency): array
    {
        return self::of($label, $labelAr, $value, self::MONEY, $currency);
    }

    /** @return Value */
    public static function quantity(string $label, string $labelAr, mixed $value): array
    {
        return self::of($label, $labelAr, $value, self::QUANTITY);
    }

    /** @return Value */
    public static function count(string $label, string $labelAr, mixed $value): array
    {
        return self::of($label, $labelAr, $value, self::COUNT);
    }

    /** @return Value */
    public static function date(string $label, string $labelAr, mixed $value): array
    {
        return self::of($label, $labelAr, $value === null ? null : substr((string) $value, 0, 10), self::DATE);
    }

    /** @return Value */
    public static function text(string $label, string $labelAr, mixed $value): array
    {
        return self::of($label, $labelAr, $value, self::TEXT);
    }

    /**
     * A value that is itself words, and therefore written in both languages.
     *
     * @return Value
     */
    public static function words(string $label, string $labelAr, string $value, string $valueAr): array
    {
        return [...self::of($label, $labelAr, $value, self::TEXT), 'value_ar' => $valueAr];
    }

    /**
     * Only the ones there is a value for.
     *
     * @param  list<Value>  $facts
     * @return list<Value>
     */
    public static function held(array $facts): array
    {
        return array_values(array_filter($facts, static fn (array $fact): bool => $fact['value'] !== null));
    }

    /**
     * The same value, shown only to a reader who holds every one of these.
     *
     * @param  Value  $fact
     * @return Value
     */
    public static function behind(array $fact, string ...$permissions): array
    {
        return [...$fact, 'needs' => array_values(array_unique($permissions))];
    }

    /** @return Value */
    private static function of(string $label, string $labelAr, mixed $value, string $kind, ?string $currency = null): array
    {
        return [
            'label' => $label,
            'label_ar' => $labelAr,
            'value' => $value === null ? null : (string) $value,
            'kind' => $kind,
            'currency' => $currency,
            'needs' => [],
        ];
    }
}
