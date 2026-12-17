<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

/**
 * V3 §35's optimistic, base and conservative cases — as measurements, not multipliers.
 *
 * The usual way to build three scenarios is to pick a number and move it: revenue up a tenth,
 * revenue down a tenth. That is an assumption wearing the costume of an analysis, and in a cash
 * forecast it is worse than useless, because the amounts are not in question at all. An open
 * invoice is for what it is for. What is in question is **when it arrives**.
 *
 * So the three cases here are three points of one measured distribution: the quartiles of how late
 * this company's own customers have actually settled their invoices. A quarter of them were settled
 * by the optimistic figure, half by the base figure, three quarters by the conservative one. The
 * range is the business's own history, and §35's *"Expose assumptions"* is answered by naming which
 * quartile each case used and how many invoices it was measured over.
 *
 * Where there is no settlement history the three cases do not diverge, and the statement says so
 * rather than inventing a spread. Three identical columns labelled optimistic, base and
 * conservative would be a confident claim about a range nobody measured.
 *
 * The outflow side does not move between cases. This platform measures when customers pay and does
 * not measure when the business pays its own bills, so a bill sits on its due date in all three —
 * which is also the prudent direction for cash, and is stated rather than quietly chosen.
 */
final class Scenario
{
    /** Customers settle at the first quartile of their measured delay. */
    public const OPTIMISTIC = 'optimistic';

    /** The median: half of this company's settled invoices arrived by then. */
    public const BASE = 'base';

    /** The third quartile: a quarter of settled invoices took longer still. */
    public const CONSERVATIVE = 'conservative';

    public const ALL = [self::OPTIMISTIC, self::BASE, self::CONSERVATIVE];

    public static function valid(string $scenario): bool
    {
        return in_array($scenario, self::ALL, true);
    }

    /** Which figure of `PaymentBehaviour::delayByCompany()` a scenario reads. */
    public static function delayKey(string $scenario): string
    {
        return match ($scenario) {
            self::OPTIMISTIC => 'optimistic_days',
            self::CONSERVATIVE => 'conservative_days',
            default => 'median_days',
        };
    }

    /** @return array<string, array{en: string, ar: string}> */
    public static function definitions(): array
    {
        return [
            self::OPTIMISTIC => [
                'en' => 'Customers settle at the first quartile of their measured delay: a quarter '
                    .'of this company\'s settled invoices arrived that quickly or quicker.',
                'ar' => 'يسدّد العملاء عند الربع الأول من تأخّرهم المقاس: ربع فواتير هذه الشركة '
                    .'المسدَّدة وصل بهذه السرعة أو أسرع.',
            ],
            self::BASE => [
                'en' => 'Customers settle at the median of their measured delay: half of this '
                    .'company\'s settled invoices arrived by then.',
                'ar' => 'يسدّد العملاء عند وسيط تأخّرهم المقاس: نصف فواتير هذه الشركة المسدَّدة '
                    .'وصل عندئذٍ.',
            ],
            self::CONSERVATIVE => [
                'en' => 'Customers settle at the third quartile of their measured delay: a quarter '
                    .'of this company\'s settled invoices took longer than that.',
                'ar' => 'يسدّد العملاء عند الربع الثالث من تأخّرهم المقاس: ربع فواتير هذه الشركة '
                    .'المسدَّدة استغرق أطول من ذلك.',
            ],
        ];
    }

    /** @return array<string, array{en: string, ar: string}> */
    public static function labels(): array
    {
        return [
            self::OPTIMISTIC => ['en' => 'Optimistic', 'ar' => 'متفائل'],
            self::BASE => ['en' => 'Base', 'ar' => 'أساسي'],
            self::CONSERVATIVE => ['en' => 'Conservative', 'ar' => 'متحفّظ'],
        ];
    }
}
