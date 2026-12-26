<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\OfficeTrail;
use App\Domain\Workforce\Staff\RightsOfEmployees;
use App\Domain\Workforce\Staff\Terms;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceGrant;
use App\Models\WorkforceOffice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * How an employee is lent permissions beside its terms: somebody asks, somebody else who holds each of them says yes
 * to exactly that, and it ends by itself. It is taken back at once, and asked for anew at each use
 * ({@see GrantsInForce}). An employee may ask through whoever it works for, and never gives or passes on.
 */
final readonly class GrantDesk
{
    public function __construct(private AtTheGate $gate, private ApprovalGate $approvals, private OfficeTrail $trail, private OfficeClock $clock) {}

    /**
     * @param  array{permissions: list<string>, acts?: list<string>, fields?: list<string>, purpose: string, because: string, days: int, order?: int|null}  $says
     * @param  WorkforceDeployment|null  $asks  the employee that asks for itself, on behalf of this person
     * @return array{0: WorkforceGrant|null, 1: list<string>}
     */
    public function ask(WorkforceDeployment $to, array $says, User $by, ?WorkforceDeployment $asks = null): array
    {
        return DB::transaction(function () use ($to, $says, $by, $asks): array {
            $office = $to->office()->with('members')->firstOrFail();
            $employee = WorkforceDeployment::query()->with('version')->lockForUpdate()->findOrFail($to->id);
            $order = ($says['order'] ?? null) === null ? null : $employee->orders()->find($says['order']);
            $permissions = array_values(array_unique($says['permissions']));
            $acts = array_values(array_unique($says['acts'] ?? []));
            // Every kind by its name is all of them.
            $fields = array_values(array_intersect(FieldsLent::ALL, $says['fields'] ?? []));
            $fields = $fields === FieldsLent::ALL ? [] : $fields;
            sort($permissions);
            sort($acts);

            $problems = array_keys(array_filter([
                'not_permitted' => ! ($asks !== null && (int) $asks->id === (int) $employee->id)
                    && ! array_any([Permissions::WORKFORCE_STAFF, Permissions::WORKFORCE_APPOINT, Permissions::WORKFORCE_GOVERN], static fn (string $one): bool => OfficesInReach::holdsFor($by, $one, $office)),
                'employee_not_at_work' => ! $employee->isSetToWork() || $employee->version === null,
                'name_what_is_lent' => $permissions === [],
                'not_for_an_employee' => array_diff($permissions, RightsOfEmployees::MAY_HOLD) !== [],
                'in_its_terms_already' => $permissions !== [] && $employee->version !== null && array_diff($permissions, Terms::read($employee->version->terms)->permissions) === [],
                'act_not_known' => array_diff($acts, Acts::all()) !== [],
                'field_not_known' => array_diff($says['fields'] ?? [], FieldsLent::ALL) !== [],
                'say_what_for' => trim($says['purpose']) === '' || trim($says['because']) === '',
                'too_many_days' => $says['days'] < 1 || $says['days'] > self::mostDays(),
                'work_is_not_there' => ($says['order'] ?? null) !== null && ($order === null || $order->stage->isSettled()),
            ]));

            if ($problems !== []) {
                return [null, $problems];
            }

            $grant = WorkforceGrant::query()->create([
                'office_id' => $office->id, 'deployment_id' => $employee->id, 'order_id' => $order?->id, 'permissions' => $permissions, 'acts' => $acts, 'fields' => $fields,
                'purpose' => trim($says['purpose']), 'because' => trim($says['because']), 'ends_at' => $this->endOf($office, $says['days']),
                'asked_by' => $by->id, 'asked_by_deployment_id' => $asks?->id, 'asked_at' => now(),
            ])->refresh();
            [$asked, $problems] = $this->gate->ask($office, ApprovalOperation::WORKFORCE_GRANT_GIVE, $grant, '1', self::payload($grant), $by, $grant->because, ['deployment' => (int) $employee->id, 'order' => $order?->id]);

            if ($asked === null) {
                $grant->delete();

                return [null, $problems];
            }

            $grant->forceFill(['approval_id' => $asked->id])->save();
            $this->trail->write('workforce.grant.asked', $office, $grant, $by, ['permissions' => $permissions, 'acts' => $acts, 'fields' => $fields, 'order' => $order?->id, 'ends_at' => $grant->ends_at->toIso8601String()]);

            return [$grant, []];
        });
    }

    /** It ends at this moment, whatever runs with it: the next step asks for it and does not find it. @return list<string> */
    public function takeBack(WorkforceGrant $grant, User $by, string $why): array
    {
        return DB::transaction(function () use ($grant, $by, $why): array {
            $row = WorkforceGrant::query()->lockForUpdate()->findOrFail($grant->id);
            $office = $row->office()->with('members')->firstOrFail();
            $problems = array_keys(array_filter([
                'not_permitted' => ! array_any([Permissions::WORKFORCE_GOVERN, Permissions::WORKFORCE_STOP], static fn (string $one): bool => OfficesInReach::holdsFor($by, $one, $office)),
                'grant_is_not_in_force' => $row->state !== WorkforceGrant::IN_FORCE,
                'say_why' => trim($why) === '',
            ]));

            if ($problems === []) {
                $this->end($row, WorkforceGrant::TAKEN_BACK, $by, trim($why));
                $this->trail->write('workforce.grant.taken_back', $office, $row, $by, ['permissions' => $row->permissions]);
            }

            return $problems;
        });
    }

    /** Whoever asked does not ask any more. @return list<string> */
    public function withdraw(WorkforceGrant $grant, User $by): array
    {
        return $grant->state !== WorkforceGrant::ASKED ? ['not_pending'] : $this->approvals->withdraw((int) $grant->approval_id, $by)[1];
    }

    /**
     * With somebody who leaves goes what was lent to them, and what was asked for and waits: who comes back later has the
     * terms that are approved then, and nothing beside them. Called where the employee is retired, in the same transaction.
     */
    public function leaves(WorkforceOffice $office, WorkforceDeployment $employee, User $by, string $why): void
    {
        $theirs = WorkforceGrant::query()->where('office_id', $office->id)->where('deployment_id', $employee->id)
            ->whereIn('state', [WorkforceGrant::ASKED, WorkforceGrant::IN_FORCE])->orderBy('id')->lockForUpdate()->get();

        foreach ($theirs as $one) {
            $wasLent = $one->state === WorkforceGrant::IN_FORCE;
            $this->end($one, $wasLent ? WorkforceGrant::TAKEN_BACK : WorkforceGrant::WITHDRAWN, $by, $why);
            $wasLent ? $this->trail->write('workforce.grant.taken_back', $office, $one, $by, ['permissions' => $one->permissions])
                : $this->gate->drop(ApprovalOperation::WORKFORCE_GRANT_GIVE, $one, $by);
        }
    }

    /**
     * A right is asked for until a day. Once that is over nobody can say yes to it, so nobody is asked for it any more.
     *
     * @return int how many
     */
    public function tidy(WorkforceOffice $office): int
    {
        return DB::transaction(function () use ($office): int {
            $over = WorkforceGrant::query()->where('office_id', $office->id)->where('state', WorkforceGrant::ASKED)->where('ends_at', '<', now())->orderBy('id')->lockForUpdate()->get();

            foreach ($over as $one) {
                $this->end($one, WorkforceGrant::WITHDRAWN, null, 'grant_ran_out');
                $this->gate->drop(ApprovalOperation::WORKFORCE_GRANT_GIVE, $one, null);
            }

            return $over->count();
        });
    }

    public function end(WorkforceGrant $row, string $state, ?User $by, ?string $why): void
    {
        $row->fill(['state' => $state, 'ended_by' => $by?->id, 'ended_at' => now(), 'ended_because' => $why, 'lock_version' => $row->lock_version + 1])->save();
    }

    /** @return array<string, mixed> what a yes is given to */
    public static function payload(WorkforceGrant $grant): array
    {
        return [
            'deployment' => $grant->deployment_id, 'order' => $grant->order_id, 'permissions' => $grant->permissions, 'acts' => $grant->acts, 'fields' => $grant->fields,
            'purpose' => $grant->purpose, 'because' => $grant->because, 'ends_at' => $grant->ends_at->utc()->toIso8601String(),
        ];
    }

    public static function mostDays(): int
    {
        return (int) config('premier.workforce.governance.grant_days', 30);
    }

    /** The last day counts whole, on the clock of the office. */
    private function endOf(WorkforceOffice $office, int $days): CarbonImmutable
    {
        return $this->clock->today($office)->startOfDay()->addDays($days)->utc();
    }
}
