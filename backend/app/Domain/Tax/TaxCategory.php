<?php

declare(strict_types=1);

namespace App\Domain\Tax;

/**
 * The reporting categories a return is filed under — the owner's statement, never ours.
 *
 * Odoo does not hold this distinction. A standard rate and a reduced rate are the same
 * `percent` tax to it; a zero-rated supply and an exempt one both record zero; recoverable
 * and non-recoverable input tax are told apart by the account a repartition line posts to,
 * which differs per chart of accounts. Which category a given tax belongs to is a question
 * about the jurisdiction and the year, and only the owner and their accountant can answer it.
 *
 * So this class is a vocabulary and a validator, not an inference engine. `TaxClassification`
 * says what the recorded numbers prove; this says what the owner has declared about them; and
 * a tax with no declaration reads as `UNKNOWN` on every report rather than being quietly
 * folded into whichever category would look tidiest.
 */
final class TaxCategory
{
    public const STANDARD = 'standard';

    public const REDUCED = 'reduced';

    public const ZERO_RATED = 'zero_rated';

    public const EXEMPT = 'exempt';

    public const OUT_OF_SCOPE = 'out_of_scope';

    public const NO_TAX = 'no_tax';

    public const RECOVERABLE = 'recoverable';

    public const NON_RECOVERABLE = 'non_recoverable';

    public const REVERSE_CHARGE = 'reverse_charge';

    public const WITHHOLDING = 'withholding';

    public const UNKNOWN = 'unknown';

    public const ALL = [
        self::STANDARD,
        self::REDUCED,
        self::ZERO_RATED,
        self::EXEMPT,
        self::OUT_OF_SCOPE,
        self::NO_TAX,
        self::RECOVERABLE,
        self::NON_RECOVERABLE,
        self::REVERSE_CHARGE,
        self::WITHHOLDING,
        self::UNKNOWN,
    ];

    public static function valid(string $category): bool
    {
        return in_array($category, self::ALL, true);
    }

    public static function label(string $category): string
    {
        return match ($category) {
            self::STANDARD => 'Standard rate',
            self::REDUCED => 'Reduced rate',
            self::ZERO_RATED => 'Zero-rated',
            self::EXEMPT => 'Exempt',
            self::OUT_OF_SCOPE => 'Out of scope',
            self::NO_TAX => 'No tax',
            self::RECOVERABLE => 'Recoverable input tax',
            self::NON_RECOVERABLE => 'Non-recoverable input tax',
            self::REVERSE_CHARGE => 'Reverse charge',
            self::WITHHOLDING => 'Withholding',
            default => 'Not categorised',
        };
    }

    public static function labelAr(string $category): string
    {
        return match ($category) {
            self::STANDARD => 'النسبة الأساسية',
            self::REDUCED => 'نسبة مخفّضة',
            self::ZERO_RATED => 'خاضع بنسبة صفر',
            self::EXEMPT => 'معفى',
            self::OUT_OF_SCOPE => 'خارج النطاق',
            self::NO_TAX => 'بلا ضريبة',
            self::RECOVERABLE => 'ضريبة مدخلات قابلة للاسترداد',
            self::NON_RECOVERABLE => 'ضريبة مدخلات غير قابلة للاسترداد',
            self::REVERSE_CHARGE => 'التكليف العكسي',
            self::WITHHOLDING => 'استقطاع',
            default => 'غير مصنّف',
        };
    }

    /**
     * Which categories a tax could honestly be, given what Odoo recorded about it.
     *
     * This narrows a menu; it does not choose from it. A tax recorded at zero is offered
     * zero-rated, exempt and out of scope because Odoo's record cannot tell those apart —
     * and is not offered the standard rate, because that one it can rule out.
     *
     * @return list<string>
     */
    public static function candidatesFor(string $classification): array
    {
        return match ($classification) {
            TaxClassification::RATED => [
                self::STANDARD, self::REDUCED, self::RECOVERABLE,
                self::NON_RECOVERABLE, self::REVERSE_CHARGE, self::WITHHOLDING, self::UNKNOWN,
            ],
            TaxClassification::ZERO_OR_EXEMPT => [
                self::ZERO_RATED, self::EXEMPT, self::OUT_OF_SCOPE, self::REVERSE_CHARGE, self::UNKNOWN,
            ],
            TaxClassification::FIXED => [
                self::STANDARD, self::REDUCED, self::WITHHOLDING, self::UNKNOWN,
            ],
            // A container's children carry the figures; categorising the container as well
            // would file the same tax on two lines of the return.
            TaxClassification::GROUP => [self::UNKNOWN],
            default => self::ALL,
        };
    }
}
