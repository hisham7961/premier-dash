<?php

declare(strict_types=1);

namespace App\Domain\Legal\Work;

use App\Domain\Access\CompanyContext;
use App\Domain\Approvals\DecisionRules;
use App\Domain\Approvals\LooksAhead;
use App\Domain\Legal\Documents\CorrespondenceThread;
use App\Domain\Legal\Outward\OutwardRequests;
use App\Domain\Legal\Products\ProductRequests;
use App\Models\Approval;
use Illuminate\Support\Collection;

/**
 * Which requests are about what a company keeps that this reader does not reach, or are told only to
 * some by the rule of their operation.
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
        private readonly CompanyContext $companies,
        private readonly DecisionRules $rules,
    ) {}

    /**
     * @param  iterable<Approval>  $requests
     * @return list<int> their numbers
     */
    public function among(iterable $requests): array
    {
        $all = collect($requests);
        $reader = $this->companies->user();
        $all->groupBy('operation')->each(function (Collection $of, string $operation): void {
            $rule = $this->rules->for($operation);
            $rule instanceof LooksAhead && $rule->lookAhead($of);
        });
        $kept = $reader === null ? collect() : $all->filter(fn (Approval $one): bool => $this->rules->toldOnlyToSome((string) $one->operation)?->isKeptFrom($one, $reader) === true);

        return array_values(array_unique([
            ...$kept->map(static fn (Approval $one): int => (int) $one->id)->values()->all(),
            ...$this->letters->withheldAmong($all), ...$this->products->withheldAmong($all), ...$this->outside->withheldAmong($all),
        ]));
    }
}
