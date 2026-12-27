<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Fabric\Authority\NotSettled;
use App\Domain\Support\ReadOnce;
use App\Models\EnterpriseCostRule;
use App\Models\EnterpriseProjectPlan;
use App\Models\EnterpriseProjectPlanItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What a project is measured against. A plan is written item by item, each with what would show it, and approved by
 * somebody else. The next version takes its place; what was seen of an item stays seen as long as its code, its words and the
 * step it needs are the same.
 *
 * @extends SaidByTwo<EnterpriseProjectPlan>
 */
final readonly class ProjectPlans extends SaidByTwo
{
    /** @param  array{project: int, name: string, why: string, items: non-empty-list<array{code: string, title: string, weight: int, needs: string, shown_by: list<string>}>}  $said */
    public function propose(int $company, array $said, User $by): EnterpriseProjectPlan
    {
        $plan = new EnterpriseProjectPlan(['legal_entity_id' => $company, 'fabric_entity_id' => $said['project'], 'name' => trim($said['name']), 'why' => trim($said['why'])]);

        return $this->ask($plan, $by, static function (EnterpriseProjectPlan $plan) use ($said): void {
            foreach ($said['items'] as $one) {
                $plan->items()->create(['legal_entity_id' => $plan->legal_entity_id, 'code' => $one['code'], 'title' => trim($one['title']), 'weight' => $one['weight'], 'needs' => $one['needs'], 'shown_by' => $one['shown_by']]);
            }
        });
    }

    /** Somebody saw an item work in production, and says how. It is the one step no repository can show. */
    public function seen(EnterpriseProjectPlan $plan, int $item, string $how, User $by): EnterpriseProjectPlanItem
    {
        return DB::transaction(function () use ($plan, $item, $how, $by): EnterpriseProjectPlanItem {
            $held = $plan->items()->lockForUpdate()->findOrFail($item);
            $plan->state === EnterpriseProjectPlan::HOLDS && $held->seen_at === null || throw new NotSettled(['answered_already']);
            $held->update(['seen_by' => $by->id, 'seen_at' => now(), 'seen_how' => trim($how)]);
            $this->trail->log('enterprise.project_plan.seen', $plan, [], self::named($plan) + ['item' => $held->code], $by);

            return $held;
        });
    }

    /**
     * The plan each project of a company is measured against now. One with several has none of them here.
     *
     * @return array<int, EnterpriseProjectPlan> by the number of the project, with their items
     */
    public static function holding(int $company): array
    {
        return array_map(static fn (array $its): EnterpriseProjectPlan => $its[0], array_filter(self::held($company), static fn (array $its): bool => count($its) === 1));
    }

    /**
     * Projects that were joined, each with a plan of its own that holds. Which of them counts is for people to say: they end
     * all but one, or approve one for both, which takes the place of all.
     *
     * @return array<int, non-empty-list<EnterpriseProjectPlan>> by the number of the project
     */
    public static function several(int $company): array
    {
        return array_filter(self::held($company), static fn (array $its): bool => count($its) > 1);
    }

    /** @return array<int, non-empty-list<EnterpriseProjectPlan>> */
    private static function held(int $company): array
    {
        return ReadOnce::of('plans that hold in company '.$company, static function () use ($company): array {
            $projects = Projects::of($company);
            $found = [];

            foreach (EnterpriseProjectPlan::query()->withoutGlobalScopes()->where('legal_entity_id', $company)->where('state', EnterpriseProjectPlan::HOLDS)->with(['items' => static fn ($its) => $its->withoutGlobalScopes()])->orderBy('id')->get() as $one) {
                $found[$projects->now((int) $one->fabric_entity_id)][] = $one;
            }

            return $found;
        });
    }

    protected static function operation(): string
    {
        return ApprovalOperation::ENTERPRISE_PROJECT_PLAN_APPROVE;
    }

    protected static function act(): string
    {
        return 'enterprise.project_plan';
    }

    protected static function model(): string
    {
        return EnterpriseProjectPlan::class;
    }

    public static function asked(EnterpriseCostRule|EnterpriseProjectPlan $said): array
    {
        return [
            'plan' => (int) $said->id, 'version' => $said->version, 'project' => $said->fabric_entity_id, 'project_name' => $said->project?->name, 'name' => $said->name, 'why' => $said->why,
            'items' => EnterpriseProjectPlanItem::query()->withoutGlobalScopes()->where('legal_entity_id', $said->legal_entity_id)->where('enterprise_project_plan_id', $said->id)->orderBy('id')->get()
                ->map(static fn (EnterpriseProjectPlanItem $one): array => ['code' => $one->code, 'title' => $one->title, 'weight' => $one->weight, 'needs' => $one->needs, 'shown_by' => $one->shown_by])->all(),
        ];
    }

    protected static function same(EnterpriseCostRule|EnterpriseProjectPlan $said): Builder
    {
        return EnterpriseProjectPlan::query()->withoutGlobalScopes()->where('legal_entity_id', $said->legal_entity_id)->whereIn('fabric_entity_id', Projects::of((int) $said->legal_entity_id)->sameAs((int) $said->fabric_entity_id));
    }

    protected function begins(EnterpriseCostRule|EnterpriseProjectPlan $said): void
    {
        self::same($said)->whereNotNull('since')->whereNull('until')->update(['until' => now()]);
        $said->since = now();
        $seen = EnterpriseProjectPlanItem::query()->withoutGlobalScopes()->where('legal_entity_id', $said->legal_entity_id)->whereNotNull('seen_at')
            ->whereIn('enterprise_project_plan_id', self::same($said)->select('id'))->orderByDesc('seen_at')->get()->unique(static fn (EnterpriseProjectPlanItem $one): string => json_encode([$one->code, $one->title, $one->needs], JSON_THROW_ON_ERROR));

        foreach ($seen as $one) {
            EnterpriseProjectPlanItem::query()->withoutGlobalScopes()->where('legal_entity_id', $said->legal_entity_id)->where('enterprise_project_plan_id', $said->id)->where('code', $one->code)->where('title', $one->title)->where('needs', $one->needs)
                ->update(['seen_by' => $one->seen_by, 'seen_at' => $one->seen_at, 'seen_how' => $one->seen_how]);
        }
    }
}
