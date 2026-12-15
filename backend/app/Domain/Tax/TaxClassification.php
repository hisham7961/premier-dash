<?php

declare(strict_types=1);

namespace App\Domain\Tax;

/**
 * What a tax's own recorded attributes can prove, and no more.
 *
 * Odoo has no field that says "standard rate" or "exempt supply". Those are reporting
 * categories, and which tax belongs to which differs by jurisdiction, by accountant and by
 * year. Inventing them from a tax's name would produce a tax return that looks authoritative
 * and is wrong, which is the one outcome worth more than being unhelpful.
 *
 * So this class answers a narrower question — *what did Odoo record?* — and leaves the
 * reporting category to the owner's own mapping in `CompanyTaxSetting`. Five answers:
 *
 * - `RATED` — a percentage above zero was applied.
 * - `ZERO_OR_EXEMPT` — a percentage of exactly zero was applied. Odoo does not distinguish a
 *   zero-rated supply from an exempt one at this level, so neither does this. The brief:
 *   *do not assume all zero tax amounts are exempt transactions.*
 * - `FIXED` — a fixed amount per unit. It has no rate, so it never belongs in a rate column.
 * - `GROUP` — a container for other taxes. Its own amount is meaningless; its children carry
 *   the figures, and summing both would double count.
 * - `UNKNOWN` — the instance did not serve enough to say.
 *
 * Note what is absent: `NO_TAX`. A line with no tax at all is not a classification of a tax,
 * because there is no tax to classify. That case is answered by the absence of a row, and the
 * distinction is drawn where it belongs — in the **Sales with no tax recorded** report, whose
 * `tax_state` column separates *"None recorded"*, a line Odoo holds no tax on, from *"Not read"*,
 * a line synchronised before this mirror began reading tax references, whose tax is unknown
 * rather than absent. Neither is a zero-rated supply, and no report may confuse "nothing was
 * taxed" with "something was taxed at zero" (TAX-11: this paragraph used to credit a
 * `TaxPresence` class, which has never existed in this codebase — the distinction was real and
 * its named mechanism was not).
 */
final class TaxClassification
{
    public const RATED = 'rated';

    public const ZERO_OR_EXEMPT = 'zero_or_exempt';

    public const FIXED = 'fixed';

    public const GROUP = 'group';

    public const UNKNOWN = 'unknown';

    public const ALL = [self::RATED, self::ZERO_OR_EXEMPT, self::FIXED, self::GROUP, self::UNKNOWN];

    /**
     * Classify one `account.tax` record from what Odoo served for it.
     *
     * @param  array<string, mixed>  $record
     */
    public static function forRecord(array $record): string
    {
        $type = $record['amount_type'] ?? null;

        if (! is_string($type) || $type === '') {
            return self::UNKNOWN;
        }

        return match ($type) {
            'group' => self::GROUP,
            'fixed' => self::FIXED,
            // `division` is a percentage too — Odoo's "percentage tax included" — so it
            // classifies by its rate exactly as `percent` does.
            'percent', 'division' => self::byRate($record['amount'] ?? null),
            default => self::UNKNOWN,
        };
    }

    /** A rate of exactly zero is not the same statement as a rate above zero. */
    private static function byRate(mixed $amount): string
    {
        if (! is_numeric($amount)) {
            return self::UNKNOWN;
        }

        // Odoo keeps four decimals on a rate. Anything that rounds to zero at that precision
        // was recorded as zero.
        return round((float) $amount, 4) === 0.0 ? self::ZERO_OR_EXEMPT : self::RATED;
    }

    /** The English label, for an export header or an API answer. */
    public static function label(string $classification): string
    {
        return match ($classification) {
            self::RATED => 'Rated',
            self::ZERO_OR_EXEMPT => 'Zero-rated or exempt',
            self::FIXED => 'Fixed amount',
            self::GROUP => 'Group of taxes',
            default => 'Unknown',
        };
    }

    public static function labelAr(string $classification): string
    {
        return match ($classification) {
            self::RATED => 'خاضع لنسبة',
            self::ZERO_OR_EXEMPT => 'صفري أو معفى',
            self::FIXED => 'مبلغ ثابت',
            self::GROUP => 'مجموعة ضرائب',
            default => 'غير محدد',
        };
    }
}
