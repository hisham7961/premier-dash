<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

use App\Domain\Analytics\Support\Metric;

/**
 * One legal cost or fine that is still to pay, as a cash statement needs to know it.
 *
 * An adviser's fee, a renewal or a court fee somebody wrote on the legal register with the day it
 * falls due, or what is left of a fine an authority decided. Handed in already settled: whose it is
 * and whether this reader may see it are not questions this module can answer.
 */
final readonly class LegalPayment
{
    public const OWED = 'owed';

    /** It fell due before the statement begins and nobody recorded whether it was paid. */
    public const PAYMENT_NOT_RECORDED = 'payment_not_recorded';

    /** The company keeps books the statement does not cover, so it is not known which of them pay it. */
    public const NOT_ALL_BOOKS_HERE = 'not_all_books_here';

    /** It is owed, and by which day is not on record. */
    public const NO_DAY_KNOWN = 'no_day_known';

    /**
     * @param  int|null  $companyId  whose exchange rates apply
     * @param  string|null  $page  where it is written down, for a reader who may open it
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $labelAr,
        public string $entity,
        public string $entityAr,
        public ?int $companyId,
        public Metric $amount,
        public ?string $on,
        public string $standing,
        public ?string $page = null,
    ) {}
}
