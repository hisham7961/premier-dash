<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Support\ReadOnce;
use Illuminate\Support\Facades\DB;
use stdClass;

/** The countries these companies sell to, so that the national day of one is not told to a company that never sent anything there. */
final class CountriesSoldTo
{
    /** Out of a hundred orders of the last year. A single parcel abroad is no market. */
    private const LEAST = 2;

    /**
     * @param  list<int>  $companies
     * @return list<string>|null null where no order says a country: then nothing is left out
     */
    public static function in(array $companies): ?array
    {
        return ReadOnce::of('countries sold to by '.implode(',', $companies), static function () use ($companies): ?array {
            $rows = DB::table('fabric_orders')->whereIn('legal_entity_id', $companies)->whereNull('gone_at')->whereNotNull('country')->where('on_day', '>=', BusinessTime::today()->subYear()->toDateString())
                ->groupBy('country')->selectRaw('country, count(*) as orders')->get();
            $all = (int) $rows->sum('orders');

            return $all === 0 ? null : $rows->filter(static fn (stdClass $one): bool => $one->orders * 100 >= $all * self::LEAST)->map(static fn (stdClass $one): string => trim($one->country))->sort()->values()->all();
        });
    }
}
