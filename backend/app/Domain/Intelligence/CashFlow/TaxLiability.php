<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

use App\Domain\Analytics\Support\Metric;

/**
 * One tax of one place for one period, as a cash statement needs to know it.
 *
 * Handed in already settled: what is due, what was paid of it and whether the books carry it are
 * questions of law and of the register, and this module reads neither.
 */
final readonly class TaxLiability
{
    /** Still owed, as far as it is known. */
    public const OWED = 'owed';

    /** Somebody said which entry of the books it is, so it is among the payables already. */
    public const IN_THE_BOOKS = 'already_in_the_books';

    /** It fell due before the statement begins and nobody recorded whether it was paid. */
    public const PAYMENT_NOT_RECORDED = 'payment_not_recorded';

    /** Its period has not begun, and the sales it would be charged on are not in the statement either. */
    public const NOT_BEGUN = 'period_not_begun';

    /** The authority owes it back. It counts once it arrives, because nothing says when that is. */
    public const OWED_BACK = 'owed_back';

    /** This platform has no source it could be worked out from. */
    public const NO_SOURCE = 'no_source';

    /**
     * @param  Metric  $amount  what is still owed of it
     * @param  string|null  $on  the day it falls due, where a rule gives one
     * @param  string  $stratum  {@see Stratum::CONFIRMED} where a return was handed in, else {@see Stratum::ASSUMED}
     */
    public function __construct(
        public string $key,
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
        public ?string $entry = null,
    ) {}
}
