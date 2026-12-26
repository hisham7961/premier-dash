<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Access\Permissions;
use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\OfficeTrail;
use App\Models\StrategyBrand;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePolicy;
use Illuminate\Support\Facades\DB;

/**
 * What an office forbids its employees, or wants an approval for. A policy is a wall: it takes away from what the
 * level and the terms allow and never adds. Another rule for the same thing is another policy, and the one before
 * ends with it, so that what held at any moment can be read.
 */
final readonly class PolicyDesk
{
    public function __construct(private OfficeTrail $trail) {}

    /**
     * @param  array{act: string, rule: string, because: string, data?: string|null, department?: int|null, brand?: int|null, activity?: string|null}  $says
     * @return array{0: WorkforcePolicy|null, 1: list<string>}
     */
    public function set(WorkforceOffice $office, array $says, User $by): array
    {
        return DB::transaction(function () use ($office, $says, $by): array {
            WorkforceOffice::query()->whateverTheOffice()->whereKey($office->id)->lockForUpdate()->first();
            $department = $says['department'] ?? null;
            $data = $says['data'] ?? null;
            [$brand, $activity] = [$says['brand'] ?? null, $says['activity'] ?? null];
            $problems = array_keys(array_filter([
                'not_permitted' => ! OfficesInReach::holdsFor($by, Permissions::WORKFORCE_GOVERN, $office),
                'never_done_here' => in_array($says['act'], Acts::NEVER, true),
                'act_not_known' => $says['act'] !== Acts::SPEND && ! Acts::isKnown($says['act']) && ! in_array($says['act'], Acts::NEVER, true),
                'money_is_only_forbidden' => $says['act'] === Acts::SPEND && ($says['rule'] !== WorkforcePolicy::FORBID || $data !== null),
                'department_is_not_here' => $department !== null && WorkforceDepartment::query()->whereKey($department)->whereNull('archived_at')->doesntExist(),
                'brand_is_not_here' => $brand !== null && StrategyBrand::query()->whereIn('legal_entity_id', $office->companyIds())->whereKey($brand)->doesntExist(),
                'activity_not_known' => $activity !== null && ! ActivityRegistry::has($activity),
                'say_why' => trim($says['because']) === '',
            ]));

            if ($problems !== []) {
                return [null, $problems];
            }

            $about = ['office_id' => $office->id, 'act' => $says['act'], 'data' => $data, 'department_id' => $department, 'brand_id' => $brand, 'activity' => $activity];
            $before = WorkforcePolicy::query()->inForce()->where($about)->first();

            if ($before !== null && $before->rule === $says['rule'] && $before->because === trim($says['because'])) {
                return [$before, []];
            }

            $before?->fill(['ended_by' => $by->id, 'ended_at' => now(), 'ended_because' => trim($says['because'])])->save();
            $policy = WorkforcePolicy::query()->create($about + ['rule' => $says['rule'], 'because' => trim($says['because']), 'set_by' => $by->id, 'set_at' => now()]);
            $this->trail->write('workforce.policy.set', $office, $policy, $by, ['act' => $policy->act, 'rule' => ['from' => $before?->rule, 'to' => $policy->rule], 'data' => $data, 'department' => $department, 'brand' => $brand, 'activity' => $activity]);

            return [$policy, []];
        });
    }

    /** @return list<string> */
    public function end(WorkforceOffice $office, WorkforcePolicy $policy, User $by, string $why): array
    {
        return DB::transaction(function () use ($office, $policy, $by, $why): array {
            $row = WorkforcePolicy::query()->lockForUpdate()->findOrFail($policy->id);
            $problems = array_keys(array_filter([
                'not_permitted' => ! OfficesInReach::holdsFor($by, Permissions::WORKFORCE_GOVERN, $office),
                'policy_has_ended' => $row->ended_at !== null,
                'say_why' => trim($why) === '',
            ]));

            if ($problems === []) {
                $row->fill(['ended_by' => $by->id, 'ended_at' => now(), 'ended_because' => trim($why)])->save();
                $this->trail->write('workforce.policy.ended', $office, $row, $by, ['act' => $row->act, 'rule' => ['from' => $row->rule, 'to' => null]]);
            }

            return $problems;
        });
    }
}
