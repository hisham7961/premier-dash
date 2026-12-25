<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\HearsWhenDropped;
use App\Domain\Approvals\HoldsItsRecord;
use App\Domain\Workforce\Offices\OfficeTrail;
use App\Models\Approval;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceGrant;
use App\Models\WorkforceOffice;

/** Whoever gives a permission for a time holds it themselves, in every company of the office, today. */
final readonly class GrantDecision implements DecisionRule, HearsWhenDropped, HoldsItsRecord
{
    public function __construct(private GrantDesk $desk, private GrantsInForce $grants, private AtTheGate $gate, private InItsOffice $inside, private OfficeTrail $trail) {}

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $grant = $this->grant($request);

        return match (true) {
            $grant === null => ['unknown:record'],
            $grant->state !== WorkforceGrant::ASKED => ['state_moved'],
            $decision !== Approval::APPROVED => [],
            default => $this->inside->whyNot($request, $by, fn (WorkforceOffice $office): array => array_keys(array_filter([
                'grant_ran_out' => $grant->ends_at->isPast(),
                'employee_not_at_work' => ! WorkforceDeployment::query()->findOrFail($grant->deployment_id)->isSetToWork(),
                'you_do_not_hold_it' => ! array_all($grant->permissions, fn (string $one): bool => $this->grants->mayLend($by, $one, $office)),
            ]))),
        };
    }

    public function hold(Approval $request): void
    {
        WorkforceGrant::query()->whateverTheOffice()->whereKey($request->subject_id)->lockForUpdate()->first();
    }

    public function changedSince(Approval $request, User $by, string $act): array
    {
        return $this->grant($request)?->state === WorkforceGrant::ASKED ? [] : ['state_moved'];
    }

    public function decided(Approval $decided, User $by): void
    {
        $yes = $decided->status === Approval::APPROVED;

        $this->inside->do($decided, $by, function (WorkforceOffice $office) use ($decided, $by, $yes): void {
            $grant = WorkforceGrant::query()->findOrFail($decided->subject_id);
            $yes ? $grant->fill(['state' => WorkforceGrant::IN_FORCE, 'given_by' => $by->id, 'given_at' => now(), 'lock_version' => $grant->lock_version + 1])->save()
                : $this->desk->end($grant, WorkforceGrant::REFUSED, $by, $decided->decision_note);
            $this->trail->write($yes ? 'workforce.grant.given' : 'workforce.grant.refused', $office, $grant, $by, ['permissions' => $grant->permissions, 'ends_at' => $grant->ends_at->toIso8601String()]);
            $this->gate->answered($office, $decided, $by, ['deployment' => (int) $grant->deployment_id, 'order' => $grant->order_id]);
        });
    }

    public function dropped(Approval $request, ?User $by): void
    {
        $grant = $this->grant($request);

        if ($grant?->state === WorkforceGrant::ASKED) {
            $this->desk->end($grant, WorkforceGrant::WITHDRAWN, $by, $request->decision_note);
        }
    }

    private function grant(Approval $request): ?WorkforceGrant
    {
        return WorkforceGrant::query()->whateverTheOffice()->where('office_id', $request->payload['office'] ?? 0)->find($request->subject_id);
    }
}
