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
use App\Models\StrategyLesson;
use Illuminate\Support\Collection;

/** What a company learned from its decisions, once somebody read it and agreed. */
final readonly class LessonsOfDecisions implements Source
{
    private const LATELY = 400;

    public function key(): string
    {
        return 'lesson';
    }

    public function find(SourceAsk $ask): array
    {
        return $this->lessons($ask)->map(static fn (StrategyLesson $one): array => [$ask->meets($one->text, $one->decision?->question), $one])
            ->filter(static fn (array $its): bool => $its[0] > 0)->sortBy([static fn (array $a, array $b): int => $b[0] <=> $a[0], static fn (array $a, array $b): int => $b[1]->id <=> $a[1]->id])->take($ask->atMost)
            ->map(fn (array $its): Known => new Known('company', $its[1]->text, ['kind' => $this->key(), 'id' => (int) $its[1]->id, 'title' => $its[1]->decision?->question], Standing::OWNER_STATED, $its[1]->reviewed_at?->toDateString(),
                self::needs($its[1]), key: 'lesson:'.$its[1]->id, about: (string) $its[1]->decision?->question, kind: 'lesson', companyId: (int) $its[1]->legal_entity_id,
                link: BoardPages::decision((int) $its[1]->decision_id, (int) $its[1]->legal_entity_id)))->values()->all();
    }

    public function stands(SourceAsk $ask, array $ids): array
    {
        return $this->lessons($ask, $ids)->mapWithKeys(static fn (StrategyLesson $one): array => [(string) $one->id => new AtSource(
            AtSource::markOf($one->text), $one->decision?->question, null, $one->reviewed_at?->toDateString(), self::needs($one), BoardPages::decision((int) $one->decision_id, (int) $one->legal_entity_id))])->all();
    }

    /**
     * @param  list<string>|null  $ids
     * @return Collection<int, StrategyLesson>
     */
    private function lessons(SourceAsk $ask, ?array $ids = null): Collection
    {
        return StrategyLesson::query()->with('decision')->whereIn('legal_entity_id', array_intersect(array_map(static fn ($one): int => (int) $one->id, $ask->companies), CompaniesInReach::of($ask->acting->user)))
            ->where('state', StrategyLesson::APPROVED)->when($ids !== null, static fn ($its) => $its->whereKey(array_map(intval(...), $ids ?? [])))->orderByDesc('id')->limit(self::LATELY)->get();
    }

    /** @return list<string> */
    private static function needs(StrategyLesson $one): array
    {
        return array_values(array_unique([Permissions::STRATEGY_VIEW, ...$one->needs]));
    }
}
