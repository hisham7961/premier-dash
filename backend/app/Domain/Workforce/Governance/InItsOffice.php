<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficeIsClosed;
use App\Models\Approval;
use App\Models\User;
use App\Models\WorkforceOffice;
use Closure;

/**
 * Whatever a decision does to a record of an office it does inside that office, with its door asked anew, also where
 * it is taken on a page outside the center.
 */
final readonly class InItsOffice
{
    public function __construct(private OfficeContext $offices) {}

    /**
     * @template T
     *
     * @param  Closure(WorkforceOffice): T  $work
     * @return T
     *
     * @throws OfficeIsClosed
     */
    public function do(Approval $request, User $by, Closure $work): mixed
    {
        return $this->offices->within((int) ($request->payload['office'] ?? 0), $by, $work);
    }

    /**
     * @param  Closure(WorkforceOffice): list<string>  $asks
     * @return list<string>
     */
    public function whyNot(Approval $request, User $by, Closure $asks): array
    {
        try {
            return $this->do($request, $by, $asks);
        } catch (OfficeIsClosed) {
            return ['office_is_closed_to_you'];
        }
    }
}
