<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Fabric\Authority\NotSettled;
use App\Models\EnterpriseCostRule;
use App\Models\EnterpriseProjectPlan;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Whose a cost is. A mark or a service stands for a project; what several share is divided by a measure two people agreed on.
 *
 * @extends SaidByTwo<EnterpriseCostRule>
 */
final readonly class CostRules extends SaidByTwo
{
    /** @param  array{kind: string, project: ?int, tag: ?string, value: ?string, service: ?string, category: ?string, grows: ?string, divided_by: ?string, measure: ?string, shares: ?array<int, string>, from_day: string, why: string}  $said */
    public function propose(int $company, array $said, User $by): EnterpriseCostRule
    {
        foreach (array_keys($said['shares'] ?? []) as $project) {
            self::isAProject($company, (int) $project) || throw new NotSettled(['no_such_project']);
        }

        return $this->ask(new EnterpriseCostRule(['legal_entity_id' => $company, 'fabric_entity_id' => $said['project'], 'why' => trim($said['why'])] + array_diff_key($said, ['project' => 0, 'why' => 0])), $by);
    }

    /** @return list<EnterpriseCostRule> what marks and services stand for on any of these days */
    public static function labels(int $company, DateRange $days): array
    {
        return self::on($company, EnterpriseCostRule::LABEL, $days->startDate(), $days->endDate())->orderByRaw('service is null, id desc')->get()->all();
    }

    /** @return list<EnterpriseCostRule> by what shared costs are divided on a day, those about one service or category before the one for all */
    public static function drivers(int $company, string $on): array
    {
        return self::on($company, EnterpriseCostRule::DRIVER, $on, $on)->orderByRaw('service is null, category is null, id')->get()->all();
    }

    /** @return Builder<EnterpriseCostRule> */
    private static function on(int $company, string $kind, string $from, string $to): Builder
    {
        // One that was ended or replaced holds for the days before that too: what was told of them stays as it was. An end before its first day leaves it none.
        return EnterpriseCostRule::query()->withoutGlobalScopes()->where('legal_entity_id', $company)->where('kind', $kind)->whereIn('state', [EnterpriseCostRule::HOLDS, EnterpriseCostRule::REPLACED, EnterpriseCostRule::ENDED])
            ->where('from_day', '<=', $to)->where(static fn (Builder $its): Builder => $its->whereNull('until_day')->orWhereRaw('until_day >= greatest(from_day, ?::date)', [$from]));
    }

    protected static function operation(): string
    {
        return ApprovalOperation::ENTERPRISE_COST_RULE_CHANGE;
    }

    protected static function act(): string
    {
        return 'enterprise.cost_rule';
    }

    protected static function model(): string
    {
        return EnterpriseCostRule::class;
    }

    public static function asked(EnterpriseCostRule|EnterpriseProjectPlan $said): array
    {
        return [
            'rule' => (int) $said->id, 'version' => $said->version, 'kind' => $said->kind, 'project' => $said->fabric_entity_id, 'project_name' => $said->project?->name, 'tag' => $said->tag, 'value' => $said->value, 'service' => $said->service, 'category' => $said->category,
            'grows' => $said->grows, 'divided_by' => $said->divided_by, 'measure' => $said->measure, 'shares' => $said->shares,
            'shares_named' => $said->shares === null ? null : array_map(static fn (int $project, int|string $weight): string => (Projects::of((int) $said->legal_entity_id)->names[$project] ?? '#'.$project).': '.$weight, array_keys($said->shares), $said->shares), 'from_day' => $said->from_day->toDateString(), 'why' => $said->why,
        ];
    }

    protected static function same(EnterpriseCostRule|EnterpriseProjectPlan $said): Builder
    {
        $same = EnterpriseCostRule::query()->withoutGlobalScopes()->where('legal_entity_id', $said->legal_entity_id)->where('kind', $said->kind);

        foreach (['tag', 'value', 'service', 'category'] as $column) {
            $said->{$column} === null ? $same->whereNull($column) : $same->where($column, $said->{$column});
        }

        return $same;
    }

    protected function begins(EnterpriseCostRule|EnterpriseProjectPlan $said): void
    {
        // Every day from its first one on is told by it, whichever version told of that day before.
        self::same($said)->whereIn('state', [EnterpriseCostRule::REPLACED, EnterpriseCostRule::ENDED])->where(static fn (Builder $its): Builder => $its->whereNull('until_day')->orWhere('until_day', '>=', $said->from_day->toDateString()))
            ->update(['until_day' => $said->from_day->subDay()->toDateString()]);
    }
}
