<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge\Sources;

use App\Domain\Access\Permissions;
use App\Domain\Strategy\Board\BoardPages;
use App\Domain\Strategy\Center\CompaniesInReach;
use App\Domain\Strategy\Standing;
use App\Domain\Workforce\Knowledge\AtSource;
use App\Domain\Workforce\Knowledge\Known;
use App\Domain\Workforce\Knowledge\Source;
use App\Domain\Workforce\Knowledge\SourceAsk;
use App\Models\StrategyDecisionVersion;
use Illuminate\Support\Collection;

/** What a company decided and why. One that somebody has yet to decide is not known. */
final readonly class DecisionsTaken implements Source
{
    private const LATELY = 400;

    public function key(): string
    {
        return 'decision';
    }

    public function find(SourceAsk $ask): array
    {
        return $this->versions($ask)->map(static fn (StrategyDecisionVersion $one): array => [$ask->meets($one->question, $one->because, self::chosen($one)), $one])
            ->filter(static fn (array $its): bool => $its[0] > 0)->sortBy([static fn (array $a, array $b): int => $b[0] <=> $a[0], static fn (array $a, array $b): int => $b[1]->id <=> $a[1]->id])->take($ask->atMost)
            ->map(fn (array $its): Known => new Known('company', implode('. ', array_filter([self::chosen($its[1]), $its[1]->because])) ?: $its[1]->question, ['kind' => $this->key(), 'id' => (int) $its[1]->decision_id, 'title' => $its[1]->question],
                Standing::OWNER_STATED, $its[1]->decided_at?->toDateString(), self::needs($its[1]), key: 'decision:'.$its[1]->decision_id, about: $its[1]->question, companyId: (int) $its[1]->legal_entity_id,
                link: BoardPages::decision((int) $its[1]->decision_id, (int) $its[1]->legal_entity_id)))->values()->all();
    }

    public function stands(SourceAsk $ask, array $ids): array
    {
        return $this->versions($ask, $ids)->mapWithKeys(static fn (StrategyDecisionVersion $one): array => [(string) $one->decision_id => new AtSource(
            AtSource::markOf((int) $one->id), $one->question, (string) $one->version, $one->decided_at?->toDateString(), self::needs($one), BoardPages::decision((int) $one->decision_id, (int) $one->legal_entity_id))])->all();
    }

    /**
     * @param  list<string>|null  $ids
     * @return Collection<int, StrategyDecisionVersion> the last one agreed to of each
     */
    private function versions(SourceAsk $ask, ?array $ids = null): Collection
    {
        return StrategyDecisionVersion::query()->whereIn('legal_entity_id', array_intersect(array_map(static fn ($one): int => (int) $one->id, $ask->companies), CompaniesInReach::of($ask->acting->user)))
            ->whereHas('decision')->where('state', StrategyDecisionVersion::APPROVED)->when($ids !== null, static fn ($its) => $its->whereIn('decision_id', array_map(intval(...), $ids ?? [])))
            ->orderByDesc('id')->limit(self::LATELY)->get()->unique('decision_id')->values();
    }

    private static function chosen(StrategyDecisionVersion $one): ?string
    {
        return array_find($one->options ?? [], static fn (array $option): bool => ($option['key'] ?? null) === $one->chosen)['name'] ?? null;
    }

    /** @return list<string> */
    private static function needs(StrategyDecisionVersion $one): array
    {
        return array_values(array_unique([Permissions::STRATEGY_VIEW, ...$one->needs]));
    }
}
