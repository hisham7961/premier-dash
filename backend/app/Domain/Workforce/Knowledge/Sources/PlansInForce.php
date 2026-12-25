<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge\Sources;

use App\Domain\Access\Permissions;
use App\Domain\Strategy\Center\CompaniesInReach;
use App\Domain\Strategy\Planning\PlanPages;
use App\Domain\Strategy\Standing;
use App\Domain\Workforce\Knowledge\AtSource;
use App\Domain\Workforce\Knowledge\Known;
use App\Domain\Workforce\Knowledge\Source;
use App\Domain\Workforce\Knowledge\SourceAsk;
use App\Models\StrategyPlanVersion;
use Illuminate\Support\Collection;

/** The plans a company decided to follow, by the version in force. */
final readonly class PlansInForce implements Source
{
    public function key(): string
    {
        return 'plan';
    }

    public function find(SourceAsk $ask): array
    {
        return $this->versions($ask)->map(static fn (StrategyPlanVersion $one): array => [$ask->meets($one->name, $one->summary, $one->because, ...$one->objectives->pluck('name')->all()), $one])
            ->filter(static fn (array $its): bool => $its[0] > 0)->sortBy([static fn (array $a, array $b): int => $b[0] <=> $a[0], static fn (array $a, array $b): int => $b[1]->id <=> $a[1]->id])->take($ask->atMost)
            ->map(fn (array $its): Known => new Known('company', self::text($its[1]), ['kind' => $this->key(), 'id' => (int) $its[1]->strategy_plan_id, 'title' => $its[1]->name], Standing::OWNER_STATED, $its[1]->decided_at?->toDateString(),
                self::needs($its[1]), key: 'plan:'.$its[1]->strategy_plan_id, about: $its[1]->name, companyId: (int) $its[1]->legal_entity_id, link: PlanPages::plan((int) $its[1]->strategy_plan_id)))->values()->all();
    }

    public function stands(SourceAsk $ask, array $ids): array
    {
        return $this->versions($ask, $ids)->mapWithKeys(static fn (StrategyPlanVersion $one): array => [(string) $one->strategy_plan_id => new AtSource(
            AtSource::markOf((int) $one->id), $one->name, (string) $one->version, $one->decided_at?->toDateString(), self::needs($one), PlanPages::plan((int) $one->strategy_plan_id))])->all();
    }

    /**
     * @param  list<string>|null  $ids
     * @return Collection<int, StrategyPlanVersion>
     */
    private function versions(SourceAsk $ask, ?array $ids = null): Collection
    {
        return StrategyPlanVersion::query()->with('objectives')->whereIn('legal_entity_id', array_intersect(array_map(static fn ($one): int => (int) $one->id, $ask->companies), CompaniesInReach::of($ask->acting->user)))
            ->where('state', StrategyPlanVersion::IN_FORCE)->when($ids !== null, static fn ($its) => $its->whereIn('strategy_plan_id', array_map(intval(...), $ids ?? [])))->get();
    }

    private static function text(StrategyPlanVersion $one): string
    {
        return implode(' ', array_filter([$one->summary ?? $one->name, $one->objectives->pluck('name')->implode('; ')]));
    }

    /** @return list<string> */
    private static function needs(StrategyPlanVersion $one): array
    {
        return array_values(array_unique([Permissions::STRATEGY_VIEW, ...$one->needs, ...$one->objectives->pluck('needs')->flatten()->filter()->all()]));
    }
}
