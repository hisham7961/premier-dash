<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

use App\Domain\Analytics\Support\Metric;

/** Money that is on its way to a company and stands on no open invoice: a payout, cash a carrier took, payments nobody paid out yet, a subscription that renews. */
final readonly class ToldReceipt
{
    public const PAYOUT = 'payout';

    public const PAYMENTS = 'payments';

    public const CASH_OF_A_CARRIER = 'cash_of_a_carrier';

    public const SUBSCRIPTIONS = 'subscriptions';

    /** It is expected on its day, and the sales behind it are on no invoice in the books. */
    public const EXPECTED = 'expected';

    /** The sales behind it are invoiced in the books, which count them already, as owed or as paid. */
    public const IN_THE_BOOKS = 'in_the_books';

    /** Nothing says whether the books count it already. */
    public const NOT_TOLD_APART = 'not_told_apart';

    /** Its day has passed and no bank showed it. */
    public const LATE = 'late';

    public const NO_DAY_KNOWN = 'no_day_known';

    /** The company keeps books the statement does not cover. */
    public const NOT_ALL_BOOKS_HERE = 'not_all_books_here';

    /**
     * @param  int  $count  how many payments, parcels or renewals it stands for
     * @param  int|null  $companyId  whose exchange rates apply
     */
    public function __construct(
        public string $key, public string $kind, public string $from, public int $count, public string $entity, public string $entityAr, public ?int $companyId, public Metric $amount, public ?string $on, public string $standing, public ?string $page = null,
    ) {}
}
