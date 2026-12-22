<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Cost;

/**
 * The words a recorded legal cost is described in — V4 §4 (R4.18) and §24 (R24.25).
 *
 * ## There is no state called "forecast", and that is the requirement
 *
 * R4.18 asks that the legal cost forecast be *"returned separately from committed or
 * already-incurred legal costs, so the forecast and the commitment are never a single number"*.
 * {@see self::STATES} has two words, both of them about money that is real: one spent, one owed.
 * A projection is derived from these rows at read time and published under its own key with its
 * own state and its own named basis. It is never stored here, because a table that could hold a
 * projection beside a payment is a table somebody eventually writes `SUM(amount)` over.
 *
 * ## Why `committed` is not folded into `incurred`
 *
 * They answer different questions. "What has this cost so far" and "what is already owed" are both
 * facts, and an owner planning a quarter needs them apart — a renewal fee falling due in March is
 * not money gone, and a figure that merged the two would make the year look more spent than it is
 * in January and less in December. The same distinction the cash-flow module's `Stratum` draws
 * between a confirmed liability and an actual one, kept here in this module's own words because
 * §2 gives Legal no dependency on Intelligence.
 */
final class LegalCostVocabulary
{
    /*
     * ── What the money is ─────────────────────────────────────────────────────────────────────
     */

    /** Already spent: an advisor's invoice settled, a filing fee paid. */
    public const INCURRED = 'incurred';

    /** Contracted or scheduled and not yet spent: a renewal falling due, an engagement signed. */
    public const COMMITTED = 'committed';

    /** @var list<string> */
    public const STATES = [self::INCURRED, self::COMMITTED];

    /*
     * ── What kind of legal spend ──────────────────────────────────────────────────────────────
     *
     * Closed, because the forecast reports its composition by category and free text would make
     * that report unreadable. `penalty` is here as a *paid* penalty — an amount an authority
     * imposed and the business settled. A potential penalty is the risk register's exposure
     * figure and never a cost, which is §35's line and the reason the two live in different tables.
     */
    public const ADVISOR_FEE = 'advisor_fee';

    public const FILING_FEE = 'filing_fee';

    public const RENEWAL_FEE = 'renewal_fee';

    public const COURT_FEE = 'court_fee';

    /** A penalty an authority imposed and the business paid. Never a modelled exposure. */
    public const PENALTY_PAID = 'penalty_paid';

    public const TRANSLATION = 'translation';

    public const NOTARISATION = 'notarisation';

    public const OTHER = 'other';

    /** @var list<string> */
    public const CATEGORIES = [
        self::ADVISOR_FEE,
        self::FILING_FEE,
        self::RENEWAL_FEE,
        self::COURT_FEE,
        self::PENALTY_PAID,
        self::TRANSLATION,
        self::NOTARISATION,
        self::OTHER,
    ];

    /**
     * The grain the forecast's history is bucketed at.
     *
     * Monthly. Legal spend is lumpy — a filing fee one quarter and nothing the next — and a weekly
     * grain over that history produces a series that is mostly empty buckets, which the forecast
     * engine would read as measured zeroes if they were filled and as gaps if they were not.
     * Monthly is the coarsest grain at which a quarter's shape is still visible.
     */
    public const GRAIN = 'month';

    /**
     * How many months of history the forecast reports its basis over.
     *
     * Twelve, which is also what makes a year-on-year pattern visible at a monthly grain. The
     * engine's own floor decides whether a projection is published at all; this is the window the
     * series is read from, stated so the basis sentence can name it.
     */
    public const HISTORY_MONTHS = 12;

    /**
     * What each category is called.
     *
     * @return list<array{value: string, label: string, label_ar: string}>
     */
    public static function categoryLabels(): array
    {
        $words = [
            self::ADVISOR_FEE => ['Adviser fee', 'أتعاب مستشار'],
            self::FILING_FEE => ['Filing fee', 'رسم تقديم'],
            self::RENEWAL_FEE => ['Renewal fee', 'رسم تجديد'],
            self::COURT_FEE => ['Court fee', 'رسم قضائي'],
            self::PENALTY_PAID => ['Penalty paid', 'غرامة مدفوعة'],
            self::TRANSLATION => ['Translation', 'ترجمة'],
            self::NOTARISATION => ['Notarisation', 'توثيق'],
            self::OTHER => ['Other', 'أخرى'],
        ];

        return array_map(static fn (string $key): array => ['value' => $key, 'label' => $words[$key][0], 'label_ar' => $words[$key][1]], self::CATEGORIES);
    }

    /** @return list<array{value: string, label: string, label_ar: string}> */
    public static function stateLabels(): array
    {
        return [
            ['value' => self::INCURRED, 'label' => 'Spent', 'label_ar' => 'أُنفقت'],
            ['value' => self::COMMITTED, 'label' => 'Owed, not paid yet', 'label_ar' => 'مستحقة ولم تُدفع بعد'],
        ];
    }

    /** Whether a state is money already gone rather than money owed. */
    public static function isSpent(string $state): bool
    {
        return $state === self::INCURRED;
    }
}
