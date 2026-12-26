<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Metrics;

use App\Domain\Fabric\Reconcile\SameSale;
use App\Domain\Intelligence\Told\CountsASaleOnce;
use App\Domain\Intelligence\Told\OnlyWhatOneSideNames;
use Illuminate\Database\Query\Builder;

/**
 * Orders of two sources that were found to be one, by a rule or a person, are one sale. The one that is named as the
 * number of the other steps back, as a marketplace does behind the shop that carries its orders; otherwise the source
 * that was there first is counted. So there is always exactly one that stays.
 *
 * Whatever is only asked about, and not decided, stays two. The rule is {@see SameSale}, so that the answer about one sale
 * and every figure count the same order.
 */
final readonly class OneSaleIsLinked implements CountsASaleOnce
{
    public function __construct(private OnlyWhatOneSideNames $named) {}

    public function leaveOutTheSame(Builder $query, string $order, array $sources): void
    {
        if (count($sources) < 2) {
            return;
        }

        $this->named->leaveOutTheSame($query, $order, $sources);
        SameSale::leaveOut($query, $order, $sources);
    }
}
