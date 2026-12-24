<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Board;

use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Discovery\WhatWasRead;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Watching\ChangeInASentence;
use App\Models\LegalEntity;
use App\Models\StrategyEvidence;
use App\Models\StrategyEvidenceLink;
use App\Models\StrategyFind;
use App\Models\StrategyResearchRun;
use App\Models\StrategyWatchChange;
use App\Models\User;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * What research found and what changed between two days, as a file: what was looked for, who was found, what
 * moved, and where each was read. It holds what its reader may see and says where that is not all of it.
 */
final readonly class ResearchReport
{
    public const VIEW = 'strategy_research';

    /** One file of a year of everything would be read by nobody. */
    public const MOST_DAYS = 366;

    /** Past this it says that there is more. */
    private const MOST_ROWS = 5000;

    private const COLUMNS = ['part' => 'text', 'on' => 'date', 'what' => 'text', 'where' => 'text', 'state' => 'text', 'said' => 'text', 'sources' => 'text'];

    public function __construct(private EntityClock $clock) {}

    /** @return array{runs: Collection<int, StrategyResearchRun>, finds: Collection<int, StrategyFind>, changes: Collection<int, StrategyWatchChange>, needs: list<string>, withheld: bool, more: bool} */
    public function read(Knowledge $who, string $from, string $to, User $reader): array
    {
        $company = $who->company;
        $zone = $this->clock->zoneOf($company)['zone'];
        $between = [CarbonImmutable::parse($from, $zone)->startOfDay()->utc(), CarbonImmutable::parse($to, $zone)->endOfDay()->utc()];
        $asks = [
            'runs' => StrategyResearchRun::query()->where('legal_entity_id', $company->id)->whereBetween('created_at', $between)->orderBy('id'),
            'finds' => StrategyFind::query()->with('party.mergedInto')->where('legal_entity_id', $company->id)->whereBetween('found_on', [$from, $to])->orderBy('found_on')->orderBy('id'),
            'changes' => StrategyWatchChange::query()->with('item')->where('legal_entity_id', $company->id)->whereBetween('observed_at', $between)->orderBy('observed_at')->orderBy('id'),
        ];
        $rows = array_map(static fn (Builder $one): Collection => $one->limit(self::MOST_ROWS + 1)->get(), $asks);
        $hidden = array_any($asks, static fn (Builder $one): bool => (clone $one)->reorder()->count() !== (clone $one)->reorder()->whateverItNeeds()->count());

        return [
            ...array_map(static fn (Collection $one): Collection => $one->take(self::MOST_ROWS), $rows),
            'needs' => Packet::together(array_merge(...array_values(array_map(static fn (Collection $one): array => $one->map(static fn (Model $row): array => $row->getAttribute('needs') ?? [])->all(), $rows)))),
            'withheld' => $hidden, 'more' => array_any($rows, static fn (Collection $one): bool => $one->count() > self::MOST_ROWS),
        ];
    }

    /**
     * @param  array{runs: Collection<int, StrategyResearchRun>, finds: Collection<int, StrategyFind>, changes: Collection<int, StrategyWatchChange>, needs: list<string>, withheld: bool, more: bool}  $read
     * @return array{title: string, columns: list<string>, types: list<string>, headers: list<string>, rows: Generator, notes: list<string>}
     */
    public function build(array $read, Knowledge $who, User $reader, string $locale): array
    {
        $company = $who->company;
        $say = static fn (string $key, array $with = []): string => (string) __('strategy_board.report.'.$key, $with, $locale);
        $open = $read['runs']->filter(static fn (StrategyResearchRun $one): bool => ($one->gaps ?? []) !== [] || $one->reason !== null)->count();

        return [
            'title' => $say('title', ['company' => $locale === 'ar' ? ($company->name_ar ?? $company->name) : $company->name]),
            'columns' => array_keys(self::COLUMNS), 'types' => array_values(self::COLUMNS), 'headers' => array_map(static fn (string $one): string => $say('columns.'.$one), array_keys(self::COLUMNS)),
            'rows' => $this->rows($read, $company, $reader, $say, $locale),
            'notes' => array_values(array_filter([
                $say('stands_on_public_sources'),
                $read['runs']->isEmpty() ? $say('nothing_was_looked_for') : null,
                $open > 0 ? $say('not_everything_was_reached', ['count' => (string) $open]) : null,
                $read['withheld'] ? $say('rows_left_out') : null,
                $read['more'] ? $say('there_is_more', ['count' => (string) self::MOST_ROWS]) : null,
            ])),
        ];
    }

    /**
     * @param  array<string, mixed>  $read
     * @param  callable(string, array<string, string>=): string  $say
     * @return Generator<int, list<string|null>>
     */
    private function rows(array $read, LegalEntity $company, User $reader, callable $say, string $locale): Generator
    {
        $zone = $this->clock->zoneOf($company)['zone'];

        foreach ($read['runs'] as $one) {
            yield [$say('parts.run'), $one->created_at->setTimezone($zone)->toDateString(), self::word('strategy_look.kinds', $one->kind, $locale), null, $say('runs.'.$one->state), $one->gaps === null || $one->gaps === [] ? null : $say('gaps', ['count' => (string) count($one->gaps)]), null];
        }

        foreach ($read['finds'] as $one) {
            yield [
                $say('parts.find'), $one->found_on->toDateString(), $one->name, implode(', ', array_map(static fn (mixed $place): string => is_array($place) ? (string) ($place['name'] ?? $place['code'] ?? $place['country'] ?? '') : (string) $place, $one->places ?? [])),
                $say('finds.'.$one->decision()), implode(' ', array_map(static fn (Said $why): string => $why->in($locale), self::said($one->why))), self::sources($one, $reader) ?? $one->address,
            ];
        }

        foreach ($read['changes'] as $one) {
            yield [
                $say('parts.change'), $one->observed_at->setTimezone($zone)->toDateString(), $one->item?->name, $one->place, $say('weights.'.$one->weight), ChangeInASentence::of($one)->in($locale), self::sources($one, $reader),
            ];
        }
    }

    /** @return list<Said> */
    private static function said(mixed $kept): array
    {
        return array_map(Said::fromKept(...), array_values(array_filter((array) $kept, static fn (mixed $one): bool => is_array($one) && isset($one['key']))));
    }

    /** The addresses it was read from, of the evidence this reader may open. */
    private static function sources(Model $record, User $reader): ?string
    {
        $ids = StrategyEvidenceLink::query()->where('legal_entity_id', $record->getAttribute('legal_entity_id'))->where('record_type', $record->getTable())->where('record_id', $record->getKey())->pluck('strategy_evidence_id');
        $pages = $ids->isEmpty() ? [] : StrategyEvidence::query()->whereKey($ids)->orderBy('id')->get()->map(static fn (StrategyEvidence $one): int => (int) ($one->source['version_id'] ?? 0))->filter()->unique()->take(5)->values()->all();
        $urls = array_values(array_unique(array_filter(WhatWasRead::addresses($pages))));

        return $urls === [] ? null : implode("\n", $urls);
    }

    private static function word(string $group, string $key, string $locale): string
    {
        return trans()->has($group.'.'.$key, $locale, false) && is_string($said = __($group.'.'.$key, [], $locale)) ? $said : (string) __('strategy_board.report.looked', [], $locale);
    }
}
