<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

/**
 * One recorded value behind a finding, labelled in both languages.
 *
 * Each check compares different things, and a client that had to know the name of every one of
 * them would go out of date with the next check. So the label travels with the value, and what the
 * value is — money, a quantity, a date — says how to print it.
 */
final class Fact
{
    public const MONEY = 'money';

    public const QUANTITY = 'quantity';

    public const COUNT = 'count';

    public const DATE = 'date';

    /** A code or a reference, printed as recorded. */
    public const TEXT = 'text';

    /** @return array{label: string, label_ar: string, value: ?string, kind: string, currency: ?string} */
    public static function money(string $label, string $labelAr, mixed $value, ?string $currency): array
    {
        return self::of($label, $labelAr, $value, self::MONEY, $currency);
    }

    /** @return array{label: string, label_ar: string, value: ?string, kind: string, currency: ?string} */
    public static function quantity(string $label, string $labelAr, mixed $value): array
    {
        return self::of($label, $labelAr, $value, self::QUANTITY);
    }

    /** @return array{label: string, label_ar: string, value: ?string, kind: string, currency: ?string} */
    public static function count(string $label, string $labelAr, mixed $value): array
    {
        return self::of($label, $labelAr, $value, self::COUNT);
    }

    /** @return array{label: string, label_ar: string, value: ?string, kind: string, currency: ?string} */
    public static function date(string $label, string $labelAr, mixed $value): array
    {
        return self::of($label, $labelAr, $value === null ? null : substr((string) $value, 0, 10), self::DATE);
    }

    /** @return array{label: string, label_ar: string, value: ?string, kind: string, currency: ?string} */
    public static function text(string $label, string $labelAr, mixed $value): array
    {
        return self::of($label, $labelAr, $value, self::TEXT);
    }

    /** @return array{label: string, label_ar: string, value: ?string, kind: string, currency: ?string} */
    private static function of(string $label, string $labelAr, mixed $value, string $kind, ?string $currency = null): array
    {
        return [
            'label' => $label,
            'label_ar' => $labelAr,
            'value' => $value === null ? null : (string) $value,
            'kind' => $kind,
            'currency' => $currency,
        ];
    }
}
