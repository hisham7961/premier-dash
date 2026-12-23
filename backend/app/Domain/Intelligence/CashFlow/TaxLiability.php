<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

use App\Domain\Analytics\Support\Metric;

/**
 * One tax of one place for one period, as a cash statement needs to know it.
 *
 * Handed in already settled: what is due, what was paid of it, what a decision ended and whether the
 * books carry it are questions of law and of the register, and this module reads neither.
 */
final readonly class TaxLiability
{
    /** Still owed, as far as it is known. */
    public const OWED = 'owed';

    /** Somebody said which entry of the books it is, so it is among the payables already. */
    public const IN_THE_BOOKS = 'already_in_the_books';

    /** It is an estimate that fell due before the statement begins, and nobody recorded whether it was paid. */
    public const PAYMENT_NOT_RECORDED = 'payment_not_recorded';

    /** Its period has not begun, and the sales it would be charged on are not in the statement either. */
    public const NOT_BEGUN = 'period_not_begun';

    /** The authority owes it back. It counts once it arrives, because nothing says when that is. */
    public const OWED_BACK = 'owed_back';

    /** This platform has no source it could be worked out from. */
    public const NO_SOURCE = 'no_source';

    /** Shorter periods inside this one come to all of it, and each of them is counted. */
    public const IN_ITS_PARTS = 'counted_in_its_parts';

    /** A longer period that is on record says what is owed for these days too. */
    public const IN_A_LONGER_PERIOD = 'counted_in_a_longer_period';

    /** No record says it is owed, and whoever turned the register off asked for no more estimates of it. */
    public const ESTIMATE_STOPPED = 'estimate_stopped';

    /** Nothing of it is left to pay. It is not listed, and a plan to pay it is not counted. */
    public const SETTLED = 'settled';

    /** Where a plan to pay a tax says no more than the statement already does. */
    public const SPOKEN_FOR = [self::IN_THE_BOOKS, self::IN_ITS_PARTS, self::IN_A_LONGER_PERIOD, self::OWED_BACK, self::SETTLED];

    /**
     * @param  string  $key  how a reader's answer names it: `$ref`, or a number where the tax may not be named
     * @param  string  $ref  company, place, tax and period, which nobody is shown who may not know them
     * @param  Metric  $amount  what is still owed of it
     * @param  string|null  $on  the day it has to be paid, where a rule or a paper gives one
     * @param  string  $stratum  {@see Stratum::CONFIRMED} where a return, an assessment or a charge is on record, else {@see Stratum::ASSUMED}
     * @param  array{key: string, label: string, label_ar: string}  $kind  a recorded liability, an estimate or a settled one, in words
     * @param  Metric|null  $counts  what of it is counted nowhere else, where that is less than all of it
     * @param  array{0: string, 1: string}|null  $why  which record is counted and why, in both languages
     * @param  bool  $overlaps  whether another period of the same tax shares some of its days
     * @param  string|null  $isEntry  the entry of the books it is, where a later period of the same tax is on record as well
     * @param  bool  $isBesideAnEntry  whether the books hold an open entry that may be this tax and nobody said is
     */
    public function __construct(
        public string $key,
        public string $ref,
        public string $label,
        public string $labelAr,
        public string $place,
        public string $placeAr,
        public string $from,
        public string $to,
        public int $companyId,
        public Metric $amount,
        public ?string $on,
        public string $stratum,
        public string $standing,
        public array $kind,
        public ?string $entry = null,
        public ?Metric $counts = null,
        public ?array $why = null,
        public bool $overlaps = false,
        public ?string $isEntry = null,
        public bool $isBesideAnEntry = false,
    ) {}
}
