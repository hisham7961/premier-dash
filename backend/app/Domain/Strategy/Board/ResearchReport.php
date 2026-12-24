<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Board;

use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Discovery\WhatWasRead;
use App\Domain\Strategy\Markets\MarketBook;
use App\Domain\Strategy\Markets\MarketFacts;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Watching\ChangeInASentence;
use App\Models\LegalEntity;
use App\Models\StrategyEvidence;
use App\Models\StrategyEvidenceLink;
use App\Models\StrategyFind;
use App\Models\StrategyMarketFact;
use App\Models\StrategyMarketGap;
use App\Models\StrategyMention;
use App\Models\StrategyParty;
use App\Models\StrategyResearchRun;
use App\Models\StrategyRivalChange;
use App\Models\StrategyWatchChange;
use App\Models\User;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * What research found and what changed between two days, as a file: what was looked for, who was found, what moved
 * on followed pages, at competitors and in markets, where our name was found, and where and on which day each was
 * read. It holds what its reader may see and says where that is not all of it.
 */
final readonly class ResearchReport
{
    public const VIEW = 'strategy_research';

    /** One file of a year of everything would be read by nobody. */
    public const MOST_DAYS = 366;

    /** Past this it says that there is more. */
    private const MOST_ROWS = 5000;

    private const COLUMNS = ['part' => 'text', 'on' => 'date', 'what' => 'text', 'where' => 'text', 'state' => 'text', 'said' => 'text', 'sources' => 'text', 'read_on' => 'text'];

    /** A line of a file names the first pages it rests on. The rest stand with the record. */
    private const MOST_SOURCES = 5;

    public function __construct(private EntityClock $clock, private MarketBook $markets) {}

    /** @return array{runs: Collection<int, StrategyResearchRun>, finds: Collection<int, StrategyFind>, changes: Collection<int, StrategyWatchChange>, rivals: Collection<int, StrategyRivalChange>, facts: Collection<int, StrategyMarketFact>, gaps: Collection<int, StrategyMarketGap>, mentions: Collection<int, StrategyMention>, needs: list<string>, withheld: bool, more: bool} */
    public function read(Knowledge $who, string $from, string $to, User $reader): array
    {
        $company = $who->company;
        $zone = $this->clock->zoneOf($company)['zone'];
        $between = [CarbonImmutable::parse($from, $zone)->startOfDay()->utc(), CarbonImmutable::parse($to, $zone)->endOfDay()->utc()];
        $asks = [
            'runs' => StrategyResearchRun::query()->where('legal_entity_id', $company->id)->whereBetween('created_at', $between)->orderBy('id'),
            'finds' => StrategyFind::query()->with('party.mergedInto')->where('legal_entity_id', $company->id)->whereBetween('found_on', [$from, $to])->orderBy('found_on')->orderBy('id'),
            'changes' => StrategyWatchChange::query()->with('item')->where('legal_entity_id', $company->id)->whereBetween('observed_at', $between)->orderBy('observed_at')->orderBy('id'),
            // Somebody who was said to be no competitor is none, whatever was read of them before.
            'rivals' => StrategyRivalChange::query()->with('party')->where('legal_entity_id', $company->id)->where('nature', StrategyRivalChange::OBSERVED)->whereBetween('seen_on', [$from, $to])
                ->whereHas('party', static fn (Builder $party): Builder => $party->whateverItNeeds()->whereIn('state', [StrategyParty::SUGGESTED, StrategyParty::CONFIRMED]))->orderBy('seen_on')->orderBy('id'),
            'facts' => StrategyMarketFact::query()->with('market.place')->where('legal_entity_id', $company->id)->whereBetween('seen_on', [$from, $to])->orderBy('seen_on')->orderBy('id'),
            'gaps' => StrategyMarketGap::query()->where('legal_entity_id', $company->id)->whereIn('state', [StrategyMarketGap::SUGGESTED, StrategyMarketGap::CONFIRMED])->whereBetween('first_seen_on', [$from, $to])->orderBy('first_seen_on')->orderBy('id'),
            'mentions' => StrategyMention::query()->where('legal_entity_id', $company->id)->where('state', '!=', StrategyMention::SET_ASIDE)->whereBetween('first_seen_on', [$from, $to])->orderBy('first_seen_on')->orderBy('id'),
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
     * @param  array{runs: Collection<int, StrategyResearchRun>, finds: Collection<int, StrategyFind>, changes: Collection<int, StrategyWatchChange>, rivals: Collection<int, StrategyRivalChange>, facts: Collection<int, StrategyMarketFact>, gaps: Collection<int, StrategyMarketGap>, mentions: Collection<int, StrategyMention>, needs: list<string>, withheld: bool, more: bool}  $read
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
            yield [$say('parts.run'), $one->created_at->setTimezone($zone)->toDateString(), self::word('strategy_look.kinds', $one->kind, $locale), null, $say('runs.'.$one->state), $one->gaps === null || $one->gaps === [] ? null : $say('gaps', ['count' => (string) count($one->gaps)]), null, null];
        }

        $sources = $this->sources($read['finds'], $zone);

        foreach ($read['finds'] as $one) {
            yield [
                $say('parts.find'), $one->found_on->toDateString(), $one->name, implode(', ', array_map(static fn (mixed $place): string => is_array($place) ? (string) ($place['name'] ?? $place['code'] ?? $place['country'] ?? '') : (string) $place, $one->places ?? [])),
                $say('finds.'.$one->decision()), implode(' ', array_map(static fn (Said $why): string => $why->in($locale), self::said($one->why))), ...self::readAt($sources, $one, $one->address, $one->found_on->toDateString()),
            ];
        }

        $sources = $this->sources($read['changes'], $zone);

        foreach ($read['changes'] as $one) {
            $day = $one->observed_at->setTimezone($zone)->toDateString();

            yield [$say('parts.change'), $day, $one->item?->name, $one->place, $say('weights.'.$one->weight), ChangeInASentence::of($one)->in($locale), ...self::readAt($sources, $one, $one->item?->address, $day)];
        }

        $sources = $this->sources($read['rivals'], $zone);

        foreach ($read['rivals'] as $one) {
            // A party its reader may not see is not named by what changed there.
            $name = $one->party === null ? null : ($locale === 'ar' ? ($one->party->name_ar ?? $one->party->name) : $one->party->name);

            yield [$say('parts.rival'), $one->seen_on->toDateString(), $name, null, $say('weights.'.$one->weight), Said::fromKept($one->said)->in($locale), ...self::readAt($sources, $one)];
        }

        $sources = $this->sources($read['facts'], $zone);

        foreach ($read['facts'] as $one) {
            yield [
                $say('parts.market'), $one->seen_on->toDateString(), $one->market === null ? null : $this->markets->nameOf($one->market)[$locale === 'ar' ? 'ar' : 'en'], $one->market?->country, null,
                self::inWords($one, $locale), ...self::readAt($sources, $one, $one->address, $one->seen_on->toDateString()),
            ];
        }

        $sources = $this->sources($read['gaps'], $zone);

        foreach ($read['gaps'] as $one) {
            yield [$say('parts.gap'), $one->first_seen_on->toDateString(), $locale === 'ar' ? ($one->subject_ar ?? $one->subject) : $one->subject, null, $say('finds.'.$one->state), null, ...self::readAt($sources, $one)];
        }

        $sources = $this->sources($read['mentions'], $zone);

        foreach ($read['mentions'] as $one) {
            yield [
                $say('parts.mention'), $one->first_seen_on->toDateString(), $one->host, null, null, $one->issue === null ? null : self::word('strategy_presence.issues', $one->issue, $locale),
                ...self::readAt($sources, $one, $one->address, $one->first_seen_on->toDateString()),
            ];
        }
    }

    /**
     * Where it was read and when: what its evidence says, or else the address on the record itself.
     *
     * @param  array<int, array{0: string, 1: string}>  $sources
     * @return array{0: string|null, 1: string|null}
     */
    private static function readAt(array $sources, Model $one, ?string $address = null, ?string $day = null): array
    {
        return $sources[(int) $one->getKey()] ?? [$address, $address === null ? null : $day];
    }

    /** What was seen of a market: what it is about, how much, and what was said of it. */
    private static function inWords(StrategyMarketFact $one, string $locale): string
    {
        $about = $one->measure === null ? (string) __('strategy_markets.topics.'.$one->topic, [], $locale) : (string) __('strategy_markets.measures.'.$one->measure, [], $locale);
        $much = $one->value === null ? null : implode(' ', array_filter([implode(' - ', array_filter([MarketFacts::plain($one->value), MarketFacts::plain($one->value_to)])), $one->currency ?? (in_array($one->unit, ['percent', 'days', 'index'], true) ? (string) __('strategy_board.report.units.'.$one->unit, [], $locale) : null)]));

        return implode('. ', array_filter([$much === null ? $about : $about.': '.$much, $one->text, implode(', ', $one->names)]));
    }

    /** @return list<Said> */
    private static function said(mixed $kept): array
    {
        return array_map(Said::fromKept(...), array_values(array_filter((array) $kept, static fn (mixed $one): bool => is_array($one) && isset($one['key']))));
    }

    /**
     * The addresses each was read from and the day of each reading, of the evidence this reader may open.
     *
     * @param  Collection<int, covariant Model>  $records  of one table
     * @return array<int, array{0: string, 1: string}> by the number of the record
     */
    private function sources(Collection $records, string $zone): array
    {
        if ($records->isEmpty()) {
            return [];
        }

        $links = StrategyEvidenceLink::query()->where('legal_entity_id', $records->first()->getAttribute('legal_entity_id'))->where('record_type', $records->first()->getTable())
            ->whereIntegerInRaw('record_id', $records->modelKeys())->orderBy('id')->get(['record_id', 'strategy_evidence_id'])->groupBy('record_id');
        $evidence = StrategyEvidence::query()->whereIntegerInRaw('id', $links->flatten()->pluck('strategy_evidence_id')->unique()->values()->all())->get()->keyBy('id');
        $pages = WhatWasRead::addresses($evidence->map(static fn (StrategyEvidence $one): int => (int) ($one->source['version_id'] ?? 0))->filter()->values()->all());
        $told = [];

        foreach ($links as $id => $its) {
            $read = [];

            foreach ($its as $link) {
                $one = $evidence->get($link->strategy_evidence_id);
                $address = $one === null ? null : ($pages[(int) ($one->source['version_id'] ?? 0)] ?? $one->source['address'] ?? null);

                if (is_string($address) && $address !== '') {
                    $read[$address] ??= $one->observed_at?->setTimezone($zone)->toDateString();
                }
            }

            $read = array_slice($read, 0, self::MOST_SOURCES, true);
            $read === [] || $told[(int) $id] = [implode("\n", array_keys($read)), implode("\n", array_map(strval(...), array_values($read)))];
        }

        return $told;
    }

    private static function word(string $group, string $key, string $locale): string
    {
        return trans()->has($group.'.'.$key, $locale, false) && is_string($said = __($group.'.'.$key, [], $locale)) ? $said : (string) __('strategy_board.report.looked', [], $locale);
    }
}
