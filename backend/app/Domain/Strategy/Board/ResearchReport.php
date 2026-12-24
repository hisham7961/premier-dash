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

    /** @return array{runs: Collection<int, StrategyResearchRun>, finds: Collection<int, StrategyFind>, changes: Collection<int, StrategyWatchChange>, rivals: Collection<int, StrategyRivalChange>, facts: Collection<int, StrategyMarketFact>, gaps: Collection<int, StrategyMarketGap>, mentions: Collection<int, StrategyMention>, sources: array<string, array<int, array{0: string|null, 1: string|null}>>, needs: list<string>, withheld: bool, more: bool} */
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
            'facts' => StrategyMarketFact::query()->with('market.place')->withExists(['replacedBy' => static fn (Builder $later): Builder => $later->whateverItNeeds()])->where('legal_entity_id', $company->id)->whereBetween('seen_on', [$from, $to])->orderBy('seen_on')->orderBy('id'),
            'gaps' => StrategyMarketGap::query()->where('legal_entity_id', $company->id)->whereIn('state', [StrategyMarketGap::SUGGESTED, StrategyMarketGap::CONFIRMED])->whereBetween('first_seen_on', [$from, $to])->orderBy('first_seen_on')->orderBy('id'),
            'mentions' => StrategyMention::query()->where('legal_entity_id', $company->id)->where('state', '!=', StrategyMention::SET_ASIDE)->whereBetween('first_seen_on', [$from, $to])->orderBy('first_seen_on')->orderBy('id'),
        ];
        $rows = array_map(static fn (Builder $one): Collection => $one->limit(self::MOST_ROWS + 1)->get(), $asks);
        $hidden = array_any($asks, static fn (Builder $one): bool => (clone $one)->reorder()->count() !== (clone $one)->reorder()->whateverItNeeds()->count());

        $shown = array_map(static fn (Collection $one): Collection => $one->take(self::MOST_ROWS), $rows);
        [$shown, $needs, $isLess] = self::beside($shown);
        $sources = [];

        foreach (array_diff_key($shown, ['runs' => true]) as $of => $records) {
            [$sources[$of], $takes, $isHidden] = $this->sources($records, $zone);
            [$needs, $isLess] = [[...$needs, ...$takes], $isLess || $isHidden];
        }

        return [
            ...$shown, 'sources' => $sources,
            'needs' => Packet::together([$needs, ...array_merge(...array_values(array_map(static fn (Collection $one): array => $one->map(static fn (Model $row): array => $row->getAttribute('needs') ?? [])->all(), $shown)))]),
            'withheld' => $hidden || $isLess, 'more' => array_any($rows, static fn (Collection $one): bool => $one->count() > self::MOST_ROWS),
        ];
    }

    /**
     * @param  array{runs: Collection<int, StrategyResearchRun>, finds: Collection<int, StrategyFind>, changes: Collection<int, StrategyWatchChange>, rivals: Collection<int, StrategyRivalChange>, facts: Collection<int, StrategyMarketFact>, gaps: Collection<int, StrategyMarketGap>, mentions: Collection<int, StrategyMention>, sources: array<string, array<int, array{0: string|null, 1: string|null}>>, needs: list<string>, withheld: bool, more: bool}  $read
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

        foreach ($read['finds'] as $one) {
            yield [
                $say('parts.find'), $one->found_on->toDateString(), $one->name, implode(', ', array_map(static fn (mixed $place): string => is_array($place) ? (string) ($place['name'] ?? $place['code'] ?? $place['country'] ?? '') : (string) $place, $one->places ?? [])),
                $say('finds.'.$one->decision()), implode(' ', array_map(static fn (Said $why): string => $why->in($locale), self::said($one->why))), ...self::readAt($read['sources']['finds'], $say, $one, $one->address, $one->found_on->toDateString()),
            ];
        }

        foreach ($read['changes'] as $one) {
            $day = $one->observed_at->setTimezone($zone)->toDateString();

            yield [$say('parts.change'), $day, $one->item?->name, $one->place, $say('weights.'.$one->weight), ChangeInASentence::of($one)->in($locale), ...self::readAt($read['sources']['changes'], $say, $one, $one->item?->address, $day)];
        }

        foreach ($read['rivals'] as $one) {
            $name = $one->party === null ? null : ($locale === 'ar' ? ($one->party->name_ar ?? $one->party->name) : $one->party->name);

            yield [$say('parts.rival'), $one->seen_on->toDateString(), $name, null, implode('. ', array_filter([$say('weights.'.$one->weight), $one->party?->state === StrategyParty::SUGGESTED ? $say('finds.suggested') : null])), Said::fromKept($one->said)->in($locale), ...self::readAt($read['sources']['rivals'], $say, $one)];
        }

        foreach ($read['facts'] as $one) {
            yield [
                $say('parts.market'), $one->seen_on->toDateString(), $one->market === null ? null : $this->markets->nameOf($one->market)[$locale === 'ar' ? 'ar' : 'en'], $one->market?->country, self::howSure($one, $say, $locale),
                self::inWords($one, $say, $locale), ...self::readAt($read['sources']['facts'], $say, $one, $one->address, $one->seen_on->toDateString()),
            ];
        }

        foreach ($read['gaps'] as $one) {
            yield [$say('parts.gap'), $one->first_seen_on->toDateString(), $locale === 'ar' ? ($one->subject_ar ?? $one->subject) : $one->subject, null, $say('finds.'.$one->state), null, ...self::readAt($read['sources']['gaps'], $say, $one)];
        }

        foreach ($read['mentions'] as $one) {
            yield [
                $say('parts.mention'), $one->first_seen_on->toDateString(), $one->host, null, null, $one->issue === null ? null : self::word('strategy_presence.issues', $one->issue, $locale),
                ...self::readAt($read['sources']['mentions'], $say, $one, $one->address, $one->first_seen_on->toDateString()),
            ];
        }
    }

    /**
     * Where it was read and when: what its evidence says, or else the address on the record itself.
     *
     * @param  array<int, array{0: string|null, 1: string|null}>  $sources
     * @param  callable(string, array<string, string>=): string  $say
     * @return array{0: string|null, 1: string|null}
     */
    private static function readAt(array $sources, callable $say, Model $one, ?string $address = null, ?string $day = null): array
    {
        $read = $sources[(int) $one->getKey()] ?? null;

        return match (true) {
            isset($read[0]) => $read,
            $address !== null => [$address, $day],
            // What its reader may not open is not said to be missing: the notes say that something is left out.
            default => [$read === null ? $say('no_page') : null, null],
        };
    }

    /**
     * What a line says out of another record, such as the name of a competitor, takes the rights of that one as well.
     * Whoever may not read the other gets no such line: its words and its address would tell whom it is about.
     *
     * @param  array<string, Collection<int, covariant Model>>  $rows
     * @return array{array<string, Collection<int, covariant Model>>, list<string>, bool} what is left, the rights that takes, and whether something was left out
     */
    private static function beside(array $rows): array
    {
        [$needs, $isLess] = [[], false];

        foreach (['finds' => ['party', 'strategy_party_id'], 'changes' => ['item', 'strategy_watch_item_id'], 'rivals' => ['party', 'strategy_party_id'], 'facts' => ['market', 'strategy_market_id']] as $of => [$relation, $key]) {
            $left = $rows[$of]->reject(static fn (Model $row): bool => $row->getRelation($relation) === null && $row->getAttribute($key) !== null)->values();
            $isLess = $isLess || $left->count() !== $rows[$of]->count();
            $rows[$of] = $left;

            foreach ($left as $row) {
                $other = $row->getRelation($relation);
                $into = $other instanceof StrategyParty && $other->relationLoaded('mergedInto') ? $other->mergedInto : null;
                $needs = [...$needs, ...array_diff([...$other?->getAttribute('needs') ?? [], ...$into->needs ?? []], $needs)];
            }
        }

        return [$rows, $needs, $isLess];
    }

    /**
     * On what a number of a market rests, and whether another one stands in its place by now.
     *
     * @param  callable(string, array<string, string>=): string  $say
     */
    private static function howSure(StrategyMarketFact $one, callable $say, string $locale): string
    {
        return implode('. ', array_filter([
            ...array_map(static fn (string $group, ?string $key): ?string => $key === null ? null : self::word($group, $key, $locale), ['strategy_markets.bases', 'strategy_markets.natures'], [$one->basis, $one->nature]),
            $one->getAttribute('replaced_by_exists') ? $say('replaced') : null,
        ]));
    }

    /** Which days or years it is about, where that is said. */
    private static function about(StrategyMarketFact $one): ?string
    {
        [$from, $to] = [$one->about_from ?? $one->about_to, $one->about_to ?? $one->about_from];

        return match (true) {
            $from === null || $to === null => null,
            $from->isStartOfYear() && $to->format('m-d') === '12-31' => $from->year === $to->year ? (string) $from->year : $from->year.' - '.$to->year,
            default => $from->equalTo($to) ? $from->toDateString() : $from->toDateString().' - '.$to->toDateString(),
        };
    }

    /**
     * What was seen of a market: what it is about, how much, for when, and what was said of it.
     *
     * @param  callable(string, array<string, string>=): string  $say
     */
    private static function inWords(StrategyMarketFact $one, callable $say, string $locale): string
    {
        $about = $one->measure === null ? (string) __('strategy_markets.topics.'.$one->topic, [], $locale) : (string) __('strategy_markets.measures.'.$one->measure, [], $locale);
        $much = $one->value === null ? null : implode(' ', array_filter([implode(' - ', array_filter([MarketFacts::plain($one->value), MarketFacts::plain($one->value_to)])), $one->currency ?? (in_array($one->unit, ['percent', 'days', 'index'], true) ? (string) __('strategy_board.report.units.'.$one->unit, [], $locale) : null)]));

        $when = self::about($one);

        return implode('. ', array_filter([$much === null ? $about : $about.': '.$much, $when === null ? null : $say('about', ['when' => $when]), $one->text, implode(', ', $one->names)]));
    }

    /** @return list<Said> */
    private static function said(mixed $kept): array
    {
        return array_map(Said::fromKept(...), array_values(array_filter((array) $kept, static fn (mixed $one): bool => is_array($one) && isset($one['key']))));
    }

    /**
     * The addresses each was read from and the day each was last read, of the evidence this reader may open.
     *
     * @param  Collection<int, covariant Model>  $records  of one table
     * @return array{array<int, array{0: string|null, 1: string|null}>, list<string>, bool} by the number of the record, the rights that takes, and whether some of it is kept from this reader
     */
    private function sources(Collection $records, string $zone): array
    {
        if ($records->isEmpty()) {
            return [[], [], false];
        }

        $links = StrategyEvidenceLink::query()->where('legal_entity_id', $records->first()->getAttribute('legal_entity_id'))->where('record_type', $records->first()->getTable())
            ->whereIntegerInRaw('record_id', $records->modelKeys())->orderBy('id')->get(['record_id', 'strategy_evidence_id'])->groupBy('record_id');
        $ids = $links->flatten()->pluck('strategy_evidence_id')->unique()->values()->all();
        $evidence = StrategyEvidence::query()->whereIntegerInRaw('id', $ids)->get()->keyBy('id');
        $hidden = array_flip(array_diff(StrategyEvidence::query()->whateverItNeeds()->whereIntegerInRaw('id', $ids)->pluck('id')->map(intval(...))->all(), $evidence->modelKeys()));
        $pages = WhatWasRead::addresses($evidence->map(static fn (StrategyEvidence $one): int => (int) ($one->source['version_id'] ?? 0))->filter()->values()->all());
        $told = [];

        foreach ($links as $id => $its) {
            $read = [];

            foreach ($its as $link) {
                $one = $evidence->get($link->strategy_evidence_id);
                $address = $one === null ? null : ($pages[(int) ($one->source['version_id'] ?? 0)] ?? $one->source['address'] ?? null);

                if (is_string($address) && $address !== '') {
                    // A page that was read again is told with its last reading: the change was seen in that one.
                    $read[$address] = max($read[$address] ?? '', $one->observed_at?->setTimezone($zone)->toDateString() ?? '');
                }
            }

            $read = array_slice($read, 0, self::MOST_SOURCES, true);

            if ($read !== []) {
                $told[(int) $id] = [implode("\n", array_keys($read)), implode("\n", array_values($read))];
            } elseif ($its->contains(static fn (StrategyEvidenceLink $link): bool => isset($hidden[(int) $link->strategy_evidence_id]))) {
                $told[(int) $id] = [null, null];
            }
        }

        return [$told, array_values(array_unique(array_merge(...$evidence->map(static fn (StrategyEvidence $one): array => $one->needs)->values()->all()))), $hidden !== []];
    }

    private static function word(string $group, string $key, string $locale): string
    {
        return trans()->has($group.'.'.$key, $locale, false) && is_string($said = __($group.'.'.$key, [], $locale)) ? $said : (string) __('strategy_board.report.looked', [], $locale);
    }
}
