<?php

declare(strict_types=1);

namespace App\Domain\Legal;

/**
 * What an authority can register a company for, as this platform has met them so far.
 *
 * Known and not closed. A country may ask for a registration nobody here has seen, and adding a
 * country must not mean changing code, so a kind outside the list is stored as it was written and is
 * reported as unlisted: no rule can read it until somebody says what it is.
 */
final class LegalRegistrationKind
{
    public const COMMERCIAL_LICENCE = 'commercial_licence';

    public const CHAMBER_OF_COMMERCE = 'chamber_of_commerce';

    /** Registrations with a tax authority, each its own number, dates and returns. */
    public const TAXES = [
        'vat', 'gst', 'sales_tax', 'corporate_tax', 'income_tax', 'withholding', 'excise', 'customs', 'digital_services',
    ];

    /** Registrations that come with employing people. */
    public const EMPLOYER = ['payroll', 'social_insurance'];

    /** The company's own standing: who licenses it, and what it reports about itself. */
    public const STANDING = [self::COMMERCIAL_LICENCE, self::CHAMBER_OF_COMMERCE, 'economic_substance'];

    /** Every kind met so far, in the order a form offers them. */
    public const KNOWN = [...self::TAXES, ...self::EMPLOYER, ...self::STANDING];

    /** The width of the column, which is also the longest word anybody should need. */
    private const LONGEST = 32;

    public static function isKnown(string $kind): bool
    {
        return in_array($kind, self::KNOWN, true);
    }

    public static function isTax(string $kind): bool
    {
        return in_array($kind, self::TAXES, true);
    }

    /** Whether it can be stored at all: a word a rule could one day name. */
    public static function isWellFormed(string $kind): bool
    {
        return preg_match('/^[a-z][a-z0-9_]{1,'.(self::LONGEST - 1).'}$/D', $kind) === 1;
    }
}
