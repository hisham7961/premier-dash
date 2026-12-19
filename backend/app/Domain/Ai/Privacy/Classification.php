<?php

declare(strict_types=1);

namespace App\Domain\Ai\Privacy;

/**
 * How sensitive the data in a request is — the one scale every privacy decision is made on.
 *
 * Four levels, ordered, each a genuine step rather than a shade of the one before:
 *
 * - **public** — a figure that identifies nothing. "Revenue rose 12%." Nobody is named and no
 *   single record can be read out of it.
 * - **internal** — the owner's own business figures. Revenue by month, margin by category,
 *   counts of orders. Commercially sensitive, but naming nobody.
 * - **confidential** — named business entities. A customer's trading name, a supplier, a
 *   product, a salesperson. This is where most useful questions live, and it is the level a
 *   protected-mode default refuses to send without explicit approval.
 * - **restricted** — personal data about a person. A phone number, an email address, a home
 *   address, an individual's name as a person rather than as a company.
 *
 * Two rules in the brief shape this scale and neither is negotiable.
 *
 * *"Do not send customer personal information merely because the user has permission to view
 * it."* Permission to see a thing on a screen is not permission to send it to a third party.
 * The two decisions are separate and this scale is the second one.
 *
 * *"Masking personal identifiers does not make confidential business information public or
 * risk-free."* Pseudonymising a customer's name takes a request from `confidential` to
 * `internal` — not to `public`. The figures are still the owner's business, and a competitor
 * reading "customer 7 owes 412,000 KWD" has learned something real.
 */
final class Classification
{
    public const PUBLIC = 'public';

    public const INTERNAL = 'internal';

    public const CONFIDENTIAL = 'confidential';

    public const RESTRICTED = 'restricted';

    /** A provider approved for nothing. The default, and not a level data can have. */
    public const NONE = 'none';

    /** Lowest first. `none` sits below everything, so no comparison ever lets it through. */
    private const ORDER = [
        self::NONE => 0,
        self::PUBLIC => 1,
        self::INTERNAL => 2,
        self::CONFIDENTIAL => 3,
        self::RESTRICTED => 4,
    ];

    /** @return list<string> The levels data can actually be, in order. */
    public static function levels(): array
    {
        return [self::PUBLIC, self::INTERNAL, self::CONFIDENTIAL, self::RESTRICTED];
    }

    /** @return list<string> Everything an approval ceiling may be set to. */
    public static function ceilings(): array
    {
        return [self::NONE, self::PUBLIC, self::INTERNAL, self::CONFIDENTIAL, self::RESTRICTED];
    }

    /**
     * Where a value sits on the scale.
     *
     * An unrecognised value ranks **above** `restricted`, not below `public`. A typo in a
     * stored ceiling must fail closed: a classification nobody can place is treated as the
     * most sensitive thing there is, so nothing is sent on the strength of it.
     */
    public static function rank(string $level): int
    {
        return self::ORDER[$level] ?? PHP_INT_MAX;
    }

    /** Is `$level` sensitive enough to exceed `$ceiling`? */
    public static function exceeds(string $level, string $ceiling): bool
    {
        // An unknown ceiling ranks at PHP_INT_MAX too, so the comparison would wrongly allow
        // anything through it. Named explicitly instead.
        if (! array_key_exists($ceiling, self::ORDER)) {
            return true;
        }

        return self::rank($level) > self::rank($ceiling);
    }

    /** The more sensitive of two levels. */
    public static function higher(string $a, string $b): string
    {
        return self::rank($a) >= self::rank($b) ? $a : $b;
    }

    /**
     * The most sensitive level in a set — what a whole request is classified as.
     *
     * A request is as sensitive as its most sensitive part. One customer name in a page of
     * aggregates makes the page confidential, which is the only safe way to read it.
     *
     * @param  list<string>  $levels
     */
    public static function highest(array $levels): string
    {
        $highest = self::PUBLIC;

        foreach ($levels as $level) {
            $highest = self::higher($highest, $level);
        }

        return $highest;
    }

    /** @return array{en: string, ar: string} */
    public static function describe(string $level): array
    {
        return match ($level) {
            self::PUBLIC => [
                'en' => 'Figures that identify nobody.',
                'ar' => 'أرقام لا تُعرِّف أحداً.',
            ],
            self::INTERNAL => [
                'en' => 'The company’s own figures, naming nobody.',
                'ar' => 'أرقام الشركة نفسها، دون تسمية أحد.',
            ],
            self::CONFIDENTIAL => [
                'en' => 'Named customers, suppliers, products or staff.',
                'ar' => 'عملاء أو موردون أو منتجات أو موظفون بأسمائهم.',
            ],
            self::RESTRICTED => [
                'en' => 'Personal details of an individual.',
                'ar' => 'بيانات شخصية تخص فرداً.',
            ],
            self::NONE => [
                'en' => 'Approved for nothing.',
                'ar' => 'غير مخوَّل لأي شيء.',
            ],
            default => [
                'en' => 'An unrecognised classification, treated as the most sensitive.',
                'ar' => 'تصنيف غير معروف، يُعامَل معاملة الأشدّ حساسية.',
            ],
        };
    }
}
