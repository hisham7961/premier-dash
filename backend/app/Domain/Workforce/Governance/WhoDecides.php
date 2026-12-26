<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Access\TwoPeople;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\DecisionRules;
use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\Approval;
use App\Models\User;
use App\Models\WorkforceOffice;

/**
 * Who could say yes to a request of the workforce now, and what a yes of one of them would be refused with. It asks what
 * the gate asks when the button is pressed, and the gate asks it again then.
 */
final readonly class WhoDecides
{
    public function __construct(private ApprovalGate $gate, private DecisionRules $rules) {}

    /** @return list<string> the keys of what a yes of this person would be refused with. Empty where nothing is known to be */
    public function against(Approval $request, User $by): array
    {
        return $this->rules->for($request->operation)?->objections($request, $by, Approval::APPROVED) ?? [];
    }

    /** @return list<User> in the order of their names */
    public function mayApprove(Approval $request, WorkforceOffice $office): array
    {
        return ReadOnce::during(fn (): array => User::query()->where('is_active', true)->orderBy('name')->orderBy('id')->get()
            ->tap(OfficesInReach::ahead(...))->tap(TwoPeople::ahead(...))
            ->filter(fn (User $one): bool => OfficesInReach::reaches($one, $office) && $this->gate->mayAnswer($one, $request) && $this->against($request, $one) === [])->values()->all());
    }
}
