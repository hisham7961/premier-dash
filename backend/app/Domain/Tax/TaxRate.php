<?php

declare(strict_types=1);

namespace App\Domain\Tax;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * The rate a tax was recorded with, or a statement that it has none.
 *
 * Section 11 is unusually direct about this area: *do not assume a fixed VAT rate; do not
 * calculate historical tax by applying a current rate; use actual Odoo-recorded tax
 * information as the accounting source of truth.* There is exactly one place a rate may come
 * from, then — the `amount` and `amount_type` Odoo holds on the `account.tax` record the
 * document was posted with — and a document whose tax record does not carry one has no rate
 * to show. Not 0%, which is a real recorded decision about a zero-rated or exempt supply, and
 * not the standard rate of whichever country the company is in. It says it has none.
 *
 * Three ways a tax has no rate, and they are different sentences:
 *
 * - `fixed` — Odoo recorded a fixed amount per unit. There was never a percentage.
 * - `group` — the record is a container for other taxes. Its children carry the rates.
 * - `not_recorded` — the tax record is not in the mirror, or the instance did not serve
 *   enough of it to say. This is ignorance, not a property of the tax, and reads as such.
 *
 * `division` counts as a rate: it is Odoo's "percentage, tax included", which is a percentage
 * applied the other way round rather than a different kind of charge. `TaxClassification`
 * treats it the same way for the same reason.
 *
 * What this class does *not* do is divide the posted tax by the posted base. That quotient
 * looks like a rate and is not one: Odoo rounds per line, a document can carry several taxes
 * over one base, and a tax can be computed on a base that already includes another tax. A
 * figure derived that way would be a rate this application invented, which is the thing the
 * section forbids.
 */
final class TaxRate
{
    /** Odoo recorded a fixed amount per unit rather than a percentage. */
    public const FIXED = 'fixed';

    /** The record is a container for other taxes, and they carry the rates. */
    public const GROUP = 'group';

    /** The tax record is absent from the mirror, or served too thin to read a rate from. */
    public const NOT_RECORDED = 'not_recorded';

    public const ABSENT = [self::FIXED, self::GROUP, self::NOT_RECORDED];

    /**
     * The rate as a percentage to put in front of a reader, or one of the three reasons
     * there is not one.
     *
     * The percentage is written with its sign so a column of them cannot be mistaken for
     * money, and with its trailing zeros removed so Odoo's four stored decimals do not make
     * a plain 5% read as a precision nobody measured.
     *
     * The return is a percentage or a member of `ABSENT`. There is no fourth kind of answer:
     * every amount type this mirror cannot read a rate from is `not_recorded`.
     */
    public static function label(mixed $amountType, mixed $amount): string
    {
        if (! is_string($amountType) || $amountType === '') {
            return self::NOT_RECORDED;
        }

        return match ($amountType) {
            'fixed' => self::FIXED,
            'group' => self::GROUP,
            'percent', 'division' => self::percentage($amount),
            /*
             * An amount type this mirror has never seen is a rate it cannot read, which is
             * `not_recorded` — ignorance, and the sentence for ignorance.
             *
             * It is not passed through as itself. `StatusLabels` would print it, the way it
             * prints a percentage, but what it would print is an Odoo technical identifier in
             * one language under a column headed "Recorded rate", in a register whose
             * methodology promises three named absences in both languages. Nor is it guessed
             * at: a type resembling `fixed` is not reported as a fixed amount on the strength
             * of its name.
             *
             * This method therefore returns a percentage or one of `ABSENT`, and nothing else.
             * What is lost is the difference between "Odoo named a kind of tax we cannot read"
             * and "there is no tax record here"; telling those apart needs a fourth entry in
             * `StatusLabels::TAX_RATE` and in both client dictionaries, which is a wider
             * change than this one.
             */
            default => self::NOT_RECORDED,
        };
    }

    private static function percentage(mixed $amount): string
    {
        if (! is_numeric($amount)) {
            return self::NOT_RECORDED;
        }

        try {
            // Through BigDecimal rather than number formatting: a rate is not money, but it
            // is not a float either, and 0.1 + 0.2 has no business anywhere near a figure
            // that will be read as a tax rate.
            $rate = (string) BigDecimal::of((string) $amount)->strippedOfTrailingZeros();
        } catch (MathException) {
            return self::NOT_RECORDED;
        }

        return $rate.'%';
    }
}
