<?php

declare(strict_types=1);

namespace App\Domain\Legal\Audit;

/**
 * What an audit of the past is about.
 *
 * One run is about one of these and never about two, so that "every period was compared" is said of
 * something, and a period nothing was found in is not read as one in which everything was looked at.
 */
final class AuditSubject
{
    /** The tax posted on sales, beside the rates in force on the day of each. */
    public const SALES_TAX = 'sales_tax';

    /** The tax suppliers charged, beside the same. */
    public const PURCHASE_TAX = 'purchase_tax';

    /** The tax to hold back from suppliers, beside what was held back, declared or assessed. */
    public const WITHHOLDING_TAX = 'withholding_tax';

    /** The tax on the profit of each of the company's own years, beside what was declared, assessed or posted. */
    public const PROFIT_TAX = 'profit_tax';

    /** The returns, renewals, registrations and limits the law of each year asked for, beside what is on record. */
    public const DUTIES = 'duties';

    /** @var list<string> */
    public const ALL = [self::SALES_TAX, self::PURCHASE_TAX, self::WITHHOLDING_TAX, self::PROFIT_TAX, self::DUTIES];

    /** @return list<string> how long its periods may be. Whoever asks for one with a single length is not asked how long. */
    public static function frequencies(string $subject): array
    {
        return match ($subject) {
            self::PROFIT_TAX => [AuditPeriod::FINANCIAL_YEAR],
            self::DUTIES => [AuditPeriod::YEAR],
            default => AuditPeriod::FREQUENCIES,
        };
    }

    /**
     * Whether a job carries it to its end.
     *
     * The tax on sales goes forward with the page that shows it, a few periods at a time. The others read
     * more for each period than somebody waits for.
     */
    public static function isCarried(string $subject): bool
    {
        return $subject !== self::SALES_TAX;
    }

    /** Whether it is read out of the documents in the books, which begin on a day that is on record. */
    public static function readsDocuments(string $subject): bool
    {
        return in_array($subject, [self::SALES_TAX, self::PURCHASE_TAX, self::WITHHOLDING_TAX], true);
    }
}
