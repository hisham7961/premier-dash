<?php

declare(strict_types=1);

namespace App\Domain\Legal\Work;

use App\Domain\Legal\Documents\CorrespondenceThread;
use App\Domain\Legal\Outward\OutwardRequests;
use App\Domain\Legal\Products\ProductRequests;
use App\Models\Approval;

/**
 * Which requests are about what a company keeps that this reader does not reach.
 *
 * Every list and page of requests asks this one place, so that none of them has to know which records
 * belong to one company of a legal entity. Such a request stands in the queue without what it asks. It is
 * on nobody's own list, and answering it or taking it back is refused.
 */
final class RequestsOutOfReach
{
    public function __construct(
        private readonly CorrespondenceThread $letters,
        private readonly ProductRequests $products,
        private readonly OutwardRequests $outside,
    ) {}

    /**
     * @param  iterable<Approval>  $requests
     * @return list<int> their numbers
     */
    public function among(iterable $requests): array
    {
        $all = collect($requests);

        return array_values(array_unique([
            ...$this->letters->withheldAmong($all), ...$this->products->withheldAmong($all), ...$this->outside->withheldAmong($all),
        ]));
    }
}
