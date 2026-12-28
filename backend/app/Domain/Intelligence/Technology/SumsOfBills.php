<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Technology;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/** What bills come to by currency, each sum by itself: billed, collected, asked for once, credited and still owed. A bill that was taken back is in none. */
final class SumsOfBills
{
    /** @return Collection<int, \stdClass> with the number of bills that do not say what was paid (`untold`) of `all` */
    public static function of(Builder $bills): Collection
    {
        return $bills->select([])->selectRaw("currency, coalesce(sum(total) filter (where state in ('open', 'paid', 'written_off')), 0) as billed, coalesce(sum(paid) filter (where state in ('open', 'paid', 'written_off')), 0) as collected,
                coalesce(sum(total) filter (where subscription_key is null and state in ('open', 'paid', 'written_off')), 0) as once, coalesce(sum(credit) filter (where state <> 'void'), 0) as credited, coalesce(sum(total - coalesce(paid, 0)) filter (where state in ('open', 'written_off')), 0) as unpaid,
                count(*) filter (where paid is null and state in ('open', 'paid', 'written_off')) as untold, count(*) filter (where state in ('open', 'paid', 'written_off')) as all")
            ->groupBy('currency')->orderBy('currency')->get();
    }
}
