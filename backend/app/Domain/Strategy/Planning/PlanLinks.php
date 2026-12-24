<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Planning;

use App\Domain\Access\AuditLogger;
use App\Domain\Strategy\Contracts\Found;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyInitiative;
use App\Models\StrategyObjective;
use App\Models\StrategyPlan;
use App\Models\StrategyPlanLink;
use App\Models\StrategyPlanStep;
use App\Models\StrategyPlanVersion;
use App\Models\User;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Model;

/**
 * What other pieces hang on a plan. It hangs on the lasting key of a theme, an objective or a piece of work, so it
 * stays there when a new version is approved, and changes nothing of what was approved.
 */
final readonly class PlanLinks
{
    private const MOST_PLANS = 50;

    public function __construct(private Container $app, private AuditLogger $audit) {}

    /**
     * @param  string  $item  one of {@see StrategyPlanLink::ITEMS}
     * @param  string  $role  one of {@see StrategyPlanLink::ROLES}
     * @return array{0: StrategyPlanLink|null, 1: list<string>}
     */
    public function hang(Knowledge $who, Model $record, StrategyPlan $plan, string $item, string $key, string $role, ?string $because, User $by): array
    {
        $kind = array_find($this->kinds(), static fn (HangsOnAPlan $one): bool => is_a($record, $one->model()));
        $problems = array_values(array_filter([
            $kind === null || (int) $record->getAttribute('legal_entity_id') !== (int) $who->company->id || (int) $plan->legal_entity_id !== (int) $who->company->id ? 'cannot_hang_there' : null,
            in_array($plan->state, [StrategyPlan::ENDED, StrategyPlan::REPLACED], true) ? 'plan_is_over' : null,
            array_any(self::itemsOf($plan), static fn (array $one): bool => $one['item'] === $item && $one['key'] === $key) ? null : 'item_not_there',
            $kind !== null && ! isset($kind->tell($who, [(int) $record->getKey()], $by)[(int) $record->getKey()]) ? 'part_not_shown' : null,
        ]));

        if ($problems !== []) {
            return [null, $problems];
        }

        $its = ['legal_entity_id' => $plan->legal_entity_id, 'strategy_plan_id' => $plan->id, 'item' => $item, 'item_key' => $key, 'record_type' => $record->getTable(), 'record_id' => $record->getKey()];
        $link = StrategyPlanLink::query()->where($its)->whereNull('ended_at')->first()
            ?? StrategyPlanLink::query()->create([...$its, 'role' => $role, 'kind' => $kind->kind(), 'because' => $because, 'added_by' => $by->id]);
        $link->wasRecentlyCreated && $this->audit->log('strategy.plan.linked', $plan, ['item' => $item, 'kind' => $link->kind, 'record' => (int) $link->record_id], actor: $by);

        return [$link, []];
    }

    /**
     * The same by the name of its kind and its number, for an address.
     *
     * @return array{0: StrategyPlanLink|null, 1: list<string>}
     */
    public function hangById(Knowledge $who, string $kind, int $id, StrategyPlan $plan, string $item, string $key, string $role, ?string $because, User $by): array
    {
        $model = array_find($this->kinds(), static fn (HangsOnAPlan $one): bool => $one->kind() === $kind)?->model();
        $record = $model === null ? null : $model::query()->find($id);

        return $record === null ? [null, ['cannot_hang_there']] : $this->hang($who, $record, $plan, $item, $key, $role, $because, $by);
    }

    public function takeOff(StrategyPlanLink $link, User $by): void
    {
        if ($link->ended_at === null) {
            $link->update(['ended_at' => now(), 'ended_by' => $by->id]);
            $this->audit->log('strategy.plan.unlinked', $link->plan, ['item' => $link->item, 'kind' => $link->kind, 'record' => (int) $link->record_id], actor: $by);
        }
    }

    /** @return list<array{id: int, item: string, item_key: string, kind: string, role: array{value: string, label: Said}, because: string|null, record: Found|null, withheld: bool}> */
    public function on(Knowledge $who, StrategyPlan $plan, User $reader): array
    {
        $links = StrategyPlanLink::query()->where('strategy_plan_id', $plan->id)->whereNull('ended_at')->orderBy('id')->get();
        $told = [];

        foreach ($this->kinds() as $kind) {
            $told[$kind->kind()] = $kind->tell($who, $links->where('kind', $kind->kind())->pluck('record_id')->map(intval(...))->unique()->values()->all(), $reader);
        }

        return $links->map(static function (StrategyPlanLink $one) use ($told): array {
            $record = $told[$one->kind][(int) $one->record_id] ?? null;

            return [
                'id' => (int) $one->id, 'item' => $one->item, 'item_key' => $one->item_key, 'kind' => $one->kind, 'role' => ['value' => $one->role, 'label' => Said::of('strategy_plans.link_roles.'.$one->role)],
                'because' => $record === null ? null : $one->because, 'record' => $record, 'withheld' => $record === null,
            ];
        })->values()->all();
    }

    /**
     * Where a record hangs and how far that is, for the page of that record. That a piece of work is done says nothing
     * about the record: whether an incident is over is found out by whoever looks.
     *
     * @return list<array{link_id: int, plan_id: int, plan: string, plan_state: array{value: string, label: Said}, item: string, item_key: string, name: string|null, stands: array{value: string, label: Said, on: string|null, due_on: string|null}|null, role: string, link: string}>
     */
    public function of(Model $record): array
    {
        return StrategyPlanLink::query()->with('plan')->whereHas('plan')->where('record_type', $record->getTable())->where('record_id', $record->getKey())->whereNull('ended_at')->orderBy('id')->get()
            ->map(static fn (StrategyPlanLink $one): array => [
                'link_id' => (int) $one->id, 'plan_id' => (int) $one->strategy_plan_id, 'plan' => $one->plan->name, 'plan_state' => ['value' => $one->plan->state, 'label' => Said::of('strategy_plans.states.'.$one->plan->state)],
                'item' => $one->item, 'item_key' => $one->item_key, 'stands' => $one->item === StrategyPlanLink::INITIATIVE ? self::stands($one->plan, $one->item_key) : null,
                'name' => array_find(self::itemsOf($one->plan), static fn (array $its): bool => $its['item'] === $one->item && $its['key'] === $one->item_key)['name'] ?? null, 'role' => $one->role, 'link' => PlanPages::plan((int) $one->strategy_plan_id),
            ])->all();
    }

    /** @return list<array{item: string, key: string, name: string}> what something can hang on: of the version in force, or of the newest where none is */
    public static function itemsOf(StrategyPlan $plan): array
    {
        $version = $plan->inForce ?? $plan->versions()->whereNot('state', StrategyPlanVersion::LEFT)->orderByDesc('version')->first();

        return $version === null ? [] : [
            ...array_map(static fn (array $one): array => ['item' => StrategyPlanLink::THEME, 'key' => $one['key'], 'name' => $one['name']], $version->themes),
            ...$version->objectives()->orderBy('position')->get()->map(static fn (StrategyObjective $one): array => ['item' => StrategyPlanLink::OBJECTIVE, 'key' => $one->key, 'name' => $one->name])->all(),
            ...$version->initiatives()->orderBy('position')->get()->map(static fn (StrategyInitiative $one): array => ['item' => StrategyPlanLink::INITIATIVE, 'key' => $one->key, 'name' => $one->name])->all(),
        ];
    }

    /** On how many plans it hangs that this reader may not see. */
    public function withheld(Model $record): int
    {
        return StrategyPlanLink::query()->whereDoesntHave('plan')->where('record_type', $record->getTable())->where('record_id', $record->getKey())->whereNull('ended_at')->count();
    }

    /** @return list<array{plan_id: int, plan: string, item: string, key: string, name: string}> every place of a plan that goes on, as this reader may see them */
    public static function places(Knowledge $who): array
    {
        return StrategyPlan::query()->where('legal_entity_id', $who->company->id)->whereNotIn('state', [StrategyPlan::ENDED, StrategyPlan::REPLACED])->with('inForce')->orderByDesc('id')->limit(self::MOST_PLANS)->get()
            ->flatMap(static fn (StrategyPlan $plan): array => array_map(static fn (array $one): array => ['plan_id' => (int) $plan->id, 'plan' => $plan->name, ...$one], self::itemsOf($plan)))->values()->all();
    }

    /** @return array{value: string, label: Said, on: string|null, due_on: string|null} how far a piece of work is, by the last that was said of it */
    private static function stands(StrategyPlan $plan, string $key): array
    {
        $newest = PlanProgress::newest($plan)[$key] ?? null;
        $state = $newest['state'] ?? StrategyPlanStep::NOT_BEGUN;

        return [
            'value' => $state, 'label' => Said::of('strategy_plans.steps_of_work.'.$state), 'on' => $newest['on'] ?? null,
            'due_on' => $plan->inForce?->initiatives()->where('key', $key)->first()?->due_on?->toDateString(),
        ];
    }

    /** @return list<string> the kinds of record that can hang on a plan */
    public function kindNames(): array
    {
        return array_map(static fn (HangsOnAPlan $one): string => $one->kind(), $this->kinds());
    }

    /** @return list<HangsOnAPlan> */
    private function kinds(): array
    {
        return array_values([...$this->app->tagged(HangsOnAPlan::class)]);
    }
}
