<?php

declare(strict_types=1);

namespace App\Domain\Legal\Risk;

/**
 * The figures a piece of evidence can bear on.
 *
 * A closed list, so that somebody who opens a figure can be told which evidence touches it. The words
 * are in `legal_matters.affects`.
 */
final class AffectedFigure
{
    /** The two amounts of the risk itself. */
    public const PENALTY = 'penalty';

    public const FINANCIAL_IMPACT = 'financial_impact';

    /** @var list<string> */
    public const ALL = [
        self::PENALTY,
        self::FINANCIAL_IMPACT,
        'sales',
        'purchases',
        'tax_on_sales',
        'tax_on_purchases',
        'tax_on_profit',
        'tax_withheld',
        'filed_return',
        'customer_balances',
        'supplier_balances',
        'stock',
        'cash_and_bank',
        'wages',
        'fixed_assets',
    ];

    /** @return array{code: string, label: string, label_ar: string} */
    public static function named(string $code): array
    {
        $key = 'legal_matters.affects.'.$code;
        $known = in_array($code, self::ALL, true);

        // Written before there was a list, it is shown as it was written.
        return ['code' => $code, 'label' => $known ? (string) __($key, [], 'en') : $code, 'label_ar' => $known ? (string) __($key, [], 'ar') : $code];
    }

    /** @return list<array{code: string, label: string, label_ar: string}> */
    public static function labels(): array
    {
        return array_map(self::named(...), self::ALL);
    }

    /** @return list<array{code: string, label: string, label_ar: string}> what one piece of evidence is recorded as bearing on */
    public static function of(mixed $affects): array
    {
        return array_map(self::named(...), array_values(array_filter(is_array($affects) ? $affects : [], is_string(...))));
    }
}
