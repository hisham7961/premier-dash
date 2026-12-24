<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Research\Observation;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Models\StrategyEvidence;
use App\Models\StrategyMarket;
use App\Models\StrategyMarketFact;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What is known about a market, one fact at a time, each with where it comes from, what it counts and its days.
 * Nothing is filled in: a market nobody wrote anything about is a market nobody knows.
 */
final readonly class MarketFacts
{
    public const OBSERVED = 'observed';

    public const STATED = 'stated';

    public const QUOTED = 'quoted';

    public const VERIFIED = 'verified';

    public const ASSUMED = 'assumed';

    public const BASES = [self::VERIFIED, self::QUOTED, self::OBSERVED, self::STATED, self::ASSUMED];

    public const NATURES = ['fact', 'measurement', 'statement', 'claim', 'opinion', 'estimate', 'relative'];

    /** After so many days a number of a year is worth another look. */
    private const FRESH_FOR = 400;

    /** How much a number may be relied on, the surest first. */
    private const COUNTED = 0;

    private const ESTIMATED = 1;

    private const SUPPOSED = 2;

    private const TO_COME = 3;

    public function __construct(private EvidenceDesk $evidence, private EntityClock $clock, private AuditLogger $audit, private MarketBook $book) {}

    /**
     * What a person saw, was told or supposes.
     *
     * @param  array<string, mixed>  $says
     * @return StrategyMarketFact|list<string> the fact, or what stands in the way
     */
    public function enter(Knowledge $who, StrategyMarket $market, array $says, User $by): StrategyMarketFact|array
    {
        $measure = $says['measure'] ?? null;
        [$topic, $unit] = $measure === null ? [$says['topic'] ?? null, $says['unit'] ?? null] : MarketTopic::measure($measure);
        $says = [...$says, 'topic' => $topic, 'unit' => ($says['value'] ?? null) === null ? null : $unit, 'names' => array_values($says['names'] ?? [])];
        $proof = isset($says['evidence_id']) ? StrategyEvidence::query()->find($says['evidence_id']) : null;
        $instead = isset($says['instead_of']) ? StrategyMarketFact::query()->with('replacedBy')->where('strategy_market_id', $market->id)->find($says['instead_of']) : null;
        $problems = $this->problems($who, $says, $proof, $instead);

        if ($problems !== []) {
            return $problems;
        }

        return DB::transaction(function () use ($who, $market, $says, $by, $proof, $instead): StrategyMarketFact {
            $evidence = $proof ?? $this->evidence->keep($who->company, $this->draft($who, $market, $says, $by, $instead));
            $fact = $this->write($market, $says, $evidence, $instead?->id, $by);

            if ($fact->wasRecentlyCreated) {
                $this->evidence->attach($fact, $evidence, EvidenceKind::SUPPORTS);
                $this->audit->log('strategy.market.fact_entered', $fact, ['topic' => $fact->topic, 'measure' => $fact->measure], actor: $by);
            }

            return $fact;
        });
    }

    /**
     * A number of an official series. The same number of the same year is one fact, and one the office has corrected
     * takes the place of the earlier one.
     */
    public function take(Knowledge $who, StrategyMarket $market, string $measure, Observation $seen, string $source, string $address): bool
    {
        [$topic, $unit] = MarketTopic::measure($measure);
        $known = $this->current()->where('strategy_market_id', $market->id)->where('measure', $measure)->whereNull('entered_by')->where('about_to', $seen->happenedOn)->where('source_name', $source)->first();

        if ($seen->value === null || $seen->happenedOn === null || ($known !== null && BigDecimal::of($known->value)->isEqualTo($seen->value))) {
            return false;
        }

        return DB::transaction(function () use ($who, $market, $measure, $seen, $source, $address, $topic, $unit, $known): bool {
            $what = Said::of('strategy_markets.measures.'.$measure);
            $evidence = $this->evidence->keep($who->company, EvidenceDraft::ofObservation(
                $seen, Said::of('strategy_markets.evidence.official', ['what' => $what, 'market' => $this->book->nameOf($market), 'source' => $source]),
                $this->clock->today($who->company)->addDays(self::FRESH_FOR)->toDateString(),
                confidence: Confidence::of(Confidence::HIGH, Said::of('strategy_markets.confidence.official')),
            ));
            $fact = $this->write($market, [
                'topic' => $topic, 'measure' => $measure, 'definition' => $seen->about, 'value' => $seen->value, 'unit' => $unit, 'currency' => $seen->currency, 'basis' => self::OBSERVED,
                'nature' => Observation::MEASUREMENT, 'about_from' => substr($seen->happenedOn, 0, 4).'-01-01', 'about_to' => $seen->happenedOn, 'published_on' => $seen->publishedOn,
                'seen_on' => $seen->observedOn, 'source_name' => $source, 'source_kind' => 'official_statistics', 'address' => $address,
            ], $evidence, $known?->id);
            $this->evidence->attach($fact, $evidence, EvidenceKind::SUPPORTS);

            return $fact->wasRecentlyCreated;
        });
    }

    /** @return Builder<StrategyMarketFact> the ones no later fact took the place of */
    public function current(): Builder
    {
        return StrategyMarketFact::query()->whereDoesntHave('replacedBy', static fn (Builder $later): Builder => $later->whateverItNeeds());
    }

    /**
     * The newest number of each thing that was counted in each market. A guess and a number for a year to come stand
     * only where nobody counted. Where two sources say different things of the same thing in the same year, both come
     * back, and nobody may choose between them but a person. One source that says something new has corrected itself.
     *
     * @param  list<int>  $marketIds
     * @return array<int, array<string, list<Collection<int, StrategyMarketFact>>>> market, measure, and for each thing counted one fact or several that disagree
     */
    public function newest(Knowledge $who, array $marketIds, ?string $offerKey = null): array
    {
        $newest = [];
        $year = $this->clock->today($who->company)->format('Y');
        $all = $this->current()->with('enteredBy')->whereIn('strategy_market_id', $marketIds)->whereNotNull('measure')->whereNotNull('value')
            ->where(static fn (Builder $any): Builder => $any->whereNull('offer_key')->when($offerKey !== null, static fn (Builder $or): Builder => $or->orWhere('offer_key', $offerKey)))
            ->orderBy('id')->get()->groupBy(['strategy_market_id', 'measure']);

        foreach ($all as $market => $measures) {
            foreach ($measures as $measure => $facts) {
                // What was said of the offer itself says more than what was said of the market as a whole.
                $facts = $offerKey !== null && $facts->contains('offer_key', $offerKey) ? $facts->where('offer_key', $offerKey) : $facts;
                $newest[(int) $market][$measure] = $facts->groupBy(self::countedAs(...))->map(static fn (Collection $of): Collection => self::standing($of, $year))->values()->all();
            }
        }

        return $newest;
    }

    /** What a number counts, in one spelling: two numbers are laid beside each other only where this is the same. */
    public static function countedAs(StrategyMarketFact $fact): string
    {
        $names = array_map(SameThing::fold(...), $fact->names);
        sort($names);

        return implode('|', array_filter([SameThing::fold($fact->definition), ...$names, $fact->offer_key]));
    }

    /** Nobody counted it: somebody supposes it, or it is for a year that has not come. */
    public static function isAGuess(StrategyMarketFact $fact, string $year): bool
    {
        return self::sureness($fact, $year) >= self::SUPPOSED;
    }

    /**
     * What there is of each market that this reader may not see: measures and topics by their names, and only where
     * nothing of the same is open to them.
     *
     * @param  list<int>  $marketIds
     * @return array<int, list<string>>
     */
    public function withheld(array $marketIds): array
    {
        $of = static fn (Builder $facts): array => $facts->whereIn('strategy_market_id', $marketIds)->toBase()->selectRaw('distinct strategy_market_id as market, coalesce(measure, topic) as what')->get()
            ->map(static fn (object $one): string => $one->market.'|'.$one->what)->all();
        $told = [];

        foreach (array_diff($of($this->current()->whateverItNeeds()), $of($this->current())) as $one) {
            [$market, $what] = explode('|', $one, 2);
            $told[(int) $market][] = $what;
        }

        return $told;
    }

    /** The year a fact is about, or the one it was seen in where it says no other. */
    public static function yearOf(StrategyMarketFact $fact): string
    {
        return ($fact->about_to ?? $fact->seen_on)->format('Y');
    }

    private static function sureness(StrategyMarketFact $fact, string $year): int
    {
        return match (true) {
            self::yearOf($fact) > $year => self::TO_COME,
            $fact->basis === self::ASSUMED => self::SUPPOSED,
            $fact->nature === 'estimate' => self::ESTIMATED,
            default => self::COUNTED,
        };
    }

    /**
     * @param  Collection<int, StrategyMarketFact>  $facts  of one thing in one market
     * @return Collection<int, StrategyMarketFact>
     */
    private static function standing(Collection $facts, string $year): Collection
    {
        $surest = $facts->min(static fn (StrategyMarketFact $one): int => self::sureness($one, $year));
        $facts = $facts->filter(static fn (StrategyMarketFact $one): bool => self::sureness($one, $year) === $surest);
        $about = $surest === self::TO_COME ? $facts->min(self::yearOf(...)) : $facts->max(self::yearOf(...));

        return $facts->filter(static fn (StrategyMarketFact $one): bool => self::yearOf($one) === $about)
            ->groupBy(static fn (StrategyMarketFact $one): string => SameThing::fold($one->source_name) ?: 'by '.$one->entered_by)
            ->flatMap(static function (Collection $ofOne): Collection {
                $last = $ofOne->max(static fn (StrategyMarketFact $one): string => $one->seen_on->toDateString());

                return $ofOne->filter(static fn (StrategyMarketFact $one): bool => $one->seen_on->toDateString() === $last);
            })->sortBy('id')->unique(static fn (StrategyMarketFact $one): string => self::plain($one->value).'|'.self::plain($one->value_to).'|'.$one->currency)->values();
    }

    /** The digits that were given, without the noughts a column fills up with. */
    public static function plain(?string $number): ?string
    {
        return $number === null ? null : (string) BigDecimal::of($number)->strippedOfTrailingZeros()->toBigDecimal();
    }

    /**
     * @param  array<string, mixed>  $says
     * @return list<string>
     */
    private function problems(Knowledge $who, array $says, ?StrategyEvidence $proof, ?StrategyMarketFact $instead): array
    {
        $today = $this->clock->today($who->company)->toDateString();
        $hasValue = ($says['value'] ?? null) !== null;
        $has = static fn (string $of): bool => trim((string) ($says[$of] ?? '')) !== '';

        return array_keys(array_filter([
            'says_nothing' => ! $hasValue && ! $has('text') && $says['names'] === [],
            'number_needs_a_unit' => $hasValue && ! $has('unit'),
            'amount_needs_a_currency' => $hasValue && $says['unit'] === MarketTopic::MONEY && ! $has('currency'),
            'currency_of_no_amount' => $has('currency') && (! $hasValue || $says['unit'] !== MarketTopic::MONEY),
            'upper_end_is_lower' => $hasValue && ($says['value_to'] ?? null) !== null && BigDecimal::of($says['value_to'])->isLessThan($says['value']),
            'size_needs_a_definition' => $says['topic'] === MarketTopic::SIZE && ! $has('definition'),
            'size_needs_a_year' => $says['topic'] === MarketTopic::SIZE && ! $has('about_to'),
            'count_needs_how_much_was_looked_at' => ($says['measure'] ?? null) === 'competitors_seen' && ! $has('definition'),
            'price_needs_what_was_priced' => ($says['measure'] ?? null) === 'price_level' && ! $has('definition') && ! $has('offer_key') && $says['names'] === [],
            'day_to_come' => $says['seen_on'] > $today || (string) ($says['published_on'] ?? '') > $today,
            'source_not_named' => in_array($says['basis'], [self::OBSERVED, self::QUOTED], true) && ! $has('source_name'),
            'needs_a_paper' => $says['basis'] === self::VERIFIED && ! isset($says['evidence_id']),
            'paper_not_found' => isset($says['evidence_id']) && ! in_array($proof?->kind, [EvidenceKind::DOCUMENT, EvidenceKind::PUBLIC_OBSERVATION, EvidenceKind::INTERNAL_FIGURE], true),
            'fact_not_found' => isset($says['instead_of']) && $instead === null,
            'replaced_already' => $instead?->replacedBy !== null,
        ]));
    }

    /** @param  array<string, mixed>  $says */
    private function draft(Knowledge $who, StrategyMarket $market, array $says, User $by, ?StrategyMarketFact $instead): EvidenceDraft
    {
        $what = isset($says['measure']) ? Said::of('strategy_markets.measures.'.$says['measure']) : Said::of('strategy_markets.topics.'.$says['topic']);

        return new EvidenceDraft(
            EvidenceKind::STATEMENT,
            array_filter([
                'text' => $says['text'] ?? implode(', ', $says['names']), 'by' => (int) $by->id, 'source' => $says['source_name'] ?? null, 'address' => $says['address'] ?? null,
                'definition' => $says['definition'] ?? null, 'basis' => $says['basis'], 'measure' => $says['measure'] ?? $says['topic'], 'market_id' => (int) $market->id, 'to' => $says['value_to'] ?? null,
            ], static fn (mixed $one): bool => $one !== null),
            match ($says['basis']) {
                self::OBSERVED => Standing::OBSERVED_PUBLIC,
                self::ASSUMED => Standing::ESTIMATED,
                default => Standing::OWNER_STATED,
            },
            Said::of('strategy_markets.evidence.'.$says['basis'], ['what' => $what, 'market' => $this->book->nameOf($market)]),
            value: $says['value'] ?? null, unit: $says['unit'], currency: $says['currency'] ?? null, place: $market->country,
            happenedFrom: $says['about_from'] ?? $says['about_to'] ?? null, happenedTo: $says['about_to'] ?? null, publishedOn: $says['published_on'] ?? null,
            observedAt: new \DateTimeImmutable($says['seen_on']),
            confidence: Confidence::of($says['basis'] === self::ASSUMED ? Confidence::LOW : Confidence::MEDIUM, Said::of('strategy_markets.confidence.'.$says['basis'])),
            // What it corrects may rest on a paper that others rest on as well, and that paper is not wrong.
            supersedes: $instead !== null && StrategyEvidence::query()->whateverItNeeds()->whereKey($instead->strategy_evidence_id)->where('kind', EvidenceKind::STATEMENT)->exists() ? (int) $instead->strategy_evidence_id : null,
        );
    }

    /** @param  array<string, mixed>  $says */
    private function write(StrategyMarket $market, array $says, StrategyEvidence $evidence, ?int $instead, ?User $by = null): StrategyMarketFact
    {
        $number = static fn (?string $one): ?string => $one === null ? null : self::plain((string) BigDecimal::of($one)->toScale(6, RoundingMode::HalfUp));
        $row = [
            'topic' => $says['topic'], 'measure' => $says['measure'] ?? null, 'offer_key' => $says['offer_key'] ?? null, 'definition' => $says['definition'] ?? null, 'text' => $says['text'] ?? null,
            'language' => $says['language'] ?? null, 'names' => $says['names'] ?? [], 'value' => $number($says['value'] ?? null), 'value_to' => $number($says['value_to'] ?? null), 'unit' => $says['unit'] ?? null,
            'currency' => $says['currency'] ?? null, 'basis' => $says['basis'], 'nature' => $says['nature'] ?? Observation::STATEMENT, 'about_from' => $says['about_from'] ?? $says['about_to'] ?? null,
            'about_to' => $says['about_to'] ?? null, 'published_on' => $says['published_on'] ?? null, 'seen_on' => $says['seen_on'], 'source_name' => $says['source_name'] ?? null,
            'source_kind' => $says['source_kind'] ?? null, 'address' => $says['address'] ?? null,
        ];

        // Without the day it was looked at: the same thing seen again is one fact.
        return StrategyMarketFact::query()->whateverItNeeds()->createOrFirst([
            'strategy_market_id' => $market->id, 'digest' => hash('sha256', json_encode([...$row, 'seen_on' => $row['about_to'] === null ? $row['seen_on'] : null, 'instead' => $instead], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)),
        ], [...$row, 'legal_entity_id' => $market->legal_entity_id, 'strategy_evidence_id' => $evidence->id, 'supersedes_id' => $instead, 'entered_by' => $by?->id, 'needs' => array_values(array_unique([...$market->needs, ...$evidence->needs]))]);
    }
}
