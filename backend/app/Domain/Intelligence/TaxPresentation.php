<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

/**
 * How sales figures are presented with respect to tax.
 *
 * This is a presentation choice over amounts that Odoo already recorded. It never computes tax
 * by applying a rate to a net amount: the companies behind this dashboard may sit in different
 * tax environments, a rate in force today was not in force three years ago, and one company may
 * not be registered at all. Tax is read from the transaction or it is not shown.
 *
 * Only metrics that declare a tax behaviour respond to this switch. A statutory measure such as
 * net profit does not move when the owner asks to see sales including tax, because the phrase
 * means nothing when applied to it.
 */
final class TaxPresentation
{
    /** Net of tax — the default, and the basis on which margins and growth are computed. */
    public const EXCLUDING = 'excluding';

    /** Gross, as the customer was billed. */
    public const INCLUDING = 'including';

    /** The recorded tax alone. */
    public const TAX_ONLY = 'tax_only';

    /** Net, tax and gross reported side by side. */
    public const BREAKDOWN = 'breakdown';

    /** @return list<string> */
    public static function all(): array
    {
        return [self::EXCLUDING, self::INCLUDING, self::TAX_ONLY, self::BREAKDOWN];
    }

    public static function valid(string $mode): bool
    {
        return in_array($mode, self::all(), true);
    }

    /**
     * Labels for the switch, in both languages, so the owner reads the choice in the language
     * they signed in with.
     *
     * @return array<string, array{en: string, ar: string}>
     */
    public static function labels(): array
    {
        return [
            self::EXCLUDING => ['en' => 'Excluding tax', 'ar' => 'بدون الضريبة'],
            self::INCLUDING => ['en' => 'Including tax', 'ar' => 'شاملاً الضريبة'],
            self::TAX_ONLY => ['en' => 'Tax only', 'ar' => 'الضريبة فقط'],
            self::BREAKDOWN => ['en' => 'Full breakdown', 'ar' => 'تفصيل كامل'],
        ];
    }
}
