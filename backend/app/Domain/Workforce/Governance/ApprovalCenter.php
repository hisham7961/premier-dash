<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions as P;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation as O;
use App\Domain\Approvals\DecisionRules;
use App\Models\Approval;
use App\Models\Scopes\ConsolidationScope;
use App\Models\User;
use App\Models\WorkforceOffice;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every request of an office and of its companies in one view over the one table, never copied. What the workforce
 * asks is answered here. What law and strategy ask is answered on their pages, by their rules; here it is told that it
 * waits, and where.
 */
final readonly class ApprovalCenter
{
    /** So many that wait are looked at for whoever asks what waits for them. */
    private const LOOKED_AT = 300;

    public function __construct(private ApprovalGate $gate, private DecisionRules $rules) {}

    /**
     * Those this reader may read: their own, and those whose permission they hold in every company of the office.
     *
     * @return Builder<Approval>
     */
    public function of(WorkforceOffice $office, User $reader): Builder
    {
        $companies = $office->companyIds();
        // Some requests are about the books of a company, and some about a group whose companies are all of this office.
        $books = array_values(array_unique(array_merge([], ...array_map(CompanyAuthority::companiesBehind(...), $companies))));
        $ofItsGroups = $books !== [] && $office->isOfAGroup() && $reader->hasPermission(P::FINANCE_VIEW_CONSOLIDATION);
        [$holds, $theirs] = [[], []];

        foreach (O::keys() as $operation) {
            $permission = (string) O::permissionFor($operation);
            $holds[$permission] ??= $permission !== '' && array_all($companies, static fn (int $company): bool => CompanyAuthority::holdsForEntity($reader, $permission, $company));

            if ($holds[$permission] && $reader->firstMissing(O::alsoCosts($operation)) === null) {
                $theirs[] = $operation;
            }
        }

        return Approval::query()
            ->where(static fn (Builder $either): Builder => $either->whereIn('operation', $theirs)->orWhere('requested_by', $reader->id))
            ->where(static fn (Builder $either): Builder => $either
                ->where('workforce_office_id', $office->id)
                ->orWhereIn('company_id', $books)
                ->when($ofItsGroups, static fn (Builder $also): Builder => $also->orWhereIn('consolidation_group_id', ConsolidationScope::whole('consolidation_group_companies', 'consolidation_group_id', $books)))
                ->orWhere(static fn (Builder $of): Builder => $of->whereNull('workforce_office_id')->whereIn('legal_entity_id', $companies)
                    // What an office of one company asks is not told in the office of a group.
                    ->when($office->isOfAGroup(), static fn (Builder $others): Builder => $others->whereNotIn('operation', O::OF_THE_WORKFORCE))));
    }

    /** @return list<Approval> what this reader can answer now, the oldest first */
    public function waitingFor(User $reader, WorkforceOffice $office, bool $ofTheWorkforceAlone = false): array
    {
        return $this->of($office, $reader)->pending()->when($ofTheWorkforceAlone, static fn (Builder $all): Builder => $all->whereIn('operation', O::OF_THE_WORKFORCE))
            ->with(['requester', 'decider'])->orderBy('requested_at')->orderBy('id')->limit(self::LOOKED_AT)->get()
            ->tap(WhatIsAsked::ahead(...))
            ->filter(fn (Approval $one): bool => $this->mayAnswer($reader, $one))->values()->all();
    }

    /** What the gate says beforehand, and of what it is about whether that is open to them. */
    public function mayAnswer(User $reader, Approval $one): bool
    {
        return $this->gate->mayAnswer($reader, $one) && ! $this->isKeptFrom($one, $reader);
    }

    /** Work of an office is told by the office. What another center asks is kept from whoever the rule of that center keeps it from. */
    public function isKeptFrom(Approval $one, User $reader): bool
    {
        return self::isAnsweredHere($one) ? WhatIsAsked::isKeptFrom($one, $reader) : $this->rules->toldOnlyToSome((string) $one->operation)?->isKeptFrom($one, $reader) === true;
    }

    public static function isAnsweredHere(Approval $one): bool
    {
        return in_array($one->operation, O::OF_THE_WORKFORCE, true);
    }
}
