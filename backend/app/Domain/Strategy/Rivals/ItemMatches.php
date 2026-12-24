<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Access\AuditLogger;
use App\Domain\Intelligence\Comparable\Measure;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyItemMatch;
use App\Models\StrategyRivalItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Lays our offers beside theirs and keeps what a person said of it.
 *
 * What is worked out is worked out again whenever the profile or an item changes. What a person decided is
 * never touched by that, neither a match nor a refusal. What it was decided of is kept with it, so that a
 * decision about something else than what stands there now is shown as one to look at again.
 */
final readonly class ItemMatches
{
    /** More likenesses of one item than this are not a match but a category. */
    private const MOST_OF_AN_ITEM = 3;

    public function __construct(private OurOffers $offers, private AuditLogger $audit) {}

    /** @param  list<StrategyRivalItem>  $items */
    public function look(Knowledge $who, array $items): void
    {
        $offers = $this->offers->of($who);

        if ($items === [] || $offers === []) {
            return;
        }

        $byWord = $this->indexed($offers);
        $known = StrategyItemMatch::query()->whateverItNeeds()->whereIn('strategy_rival_item_id', array_map(static fn (StrategyRivalItem $one): int => (int) $one->id, $items))
            ->get()->groupBy('strategy_rival_item_id');

        foreach ($items as $item) {
            $verdicts = [];

            foreach ($this->couldBe($item, $offers, $byWord) as $key => $offer) {
                $verdict = OfferMatcher::judge($offer, $item);
                $verdict === null || $verdicts[$key] = $verdict;
            }

            uasort($verdicts, static fn (Verdict $a, Verdict $b): int => $b->strength <=> $a->strength);
            $this->keep($who, $item, array_slice($verdicts, 0, self::MOST_OF_AN_ITEM, true), $offers, $known->get($item->id)?->keyBy('offer_key')->all() ?? []);
        }
    }

    /**
     * What a person says of two of them, whether it was suggested or not.
     *
     * @param  'exact'|'substitute'|'refused'  $verdict
     */
    public function decide(Knowledge $who, OurOffer $offer, StrategyRivalItem $item, string $verdict, ?string $because, User $by): StrategyItemMatch
    {
        return DB::transaction(function () use ($who, $offer, $item, $verdict, $because, $by): StrategyItemMatch {
            $match = StrategyItemMatch::query()->whateverItNeeds()->lockForUpdate()->firstOrNew([
                'legal_entity_id' => $who->company->id, 'offer_key' => $offer->key, 'strategy_rival_item_id' => $item->id,
            ]);
            $was = $match->exists ? $match->only(['verdict', 'state']) : ['verdict' => null, 'state' => null];
            $said = Said::of('strategy_rivals.match.a_person_said');
            $match->fill([
                'offer_name' => $offer->name, 'verdict' => $verdict,
                'state' => $verdict === StrategyItemMatch::REFUSED ? StrategyItemMatch::REFUSED : StrategyItemMatch::CONFIRMED, 'is_disputed' => false,
                'basis' => $match->basis ?? [], 'against' => array_values(array_filter($match->against ?? [], static fn (array $one): bool => $one['key'] !== RivalsGoOver::DISPUTED)), 'confidence' => Confidence::of(Confidence::HIGH, $said)->toKept(),
                'compared' => self::compared($offer, $item), 'decided_by' => $by->id, 'decided_at' => now(), 'decided_because' => $because, 'profile_version_id' => $who->versionId, 'needs' => $offer->needs,
            ])->save();
            $this->audit->log('strategy.rival.match_decided', $match, [
                'verdict' => ['from' => $was['verdict'], 'to' => $match->verdict], 'state' => ['from' => $was['state'], 'to' => $match->state],
            ], actor: $by);

            return $match;
        });
    }

    /** Both sides as a person sees them who decides: what they are called, how much of it, for how long, and what is in it. */
    public static function compared(OurOffer $offer, StrategyRivalItem $item): string
    {
        $side = static function (string $name, ?Measure $measure, ?string $period, array $features, array $limits): array {
            sort($features);
            ksort($limits);

            return [OfferMatcher::fold($name), $measure, $period, $features, $limits];
        };

        return hash('sha256', json_encode([
            $offer->kind, $side($offer->name, $offer->measure, $offer->period, $offer->features, $offer->limits),
            $side($item->name, Items::measureOf($item), $item->period, $item->features, $item->limits),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /** A person decided it, of something else than what stands there now. */
    public static function isToBeLookedAtAgain(StrategyItemMatch $match, OurOffer $offer): bool
    {
        return $match->state !== StrategyItemMatch::SUGGESTED && $match->compared !== self::compared($offer, $match->item);
    }

    /**
     * Our offers as the profile has them now, those the reader may be told of apart from the others.
     *
     * @return array{array<string, OurOffer>, list<string>} by their key, and the keys that are not told
     */
    public function toldTo(User $reader, Knowledge $who): array
    {
        $offers = $this->offers->of($who);
        $told = array_filter($offers, fn (OurOffer $one): bool => $this->offers->mayRead($reader, $who, $one));

        return [$told, array_map(strval(...), array_keys(array_diff_key($offers, $told)))];
    }

    /**
     * Which of these items stand beside an offer of ours.
     *
     * @param  list<int>  $itemIds
     * @return array<int, true>
     */
    public static function besideOurs(array $itemIds): array
    {
        return StrategyItemMatch::query()->whateverItNeeds()->whereIn('strategy_rival_item_id', array_filter(array_unique($itemIds)))
            ->where('verdict', '!=', StrategyItemMatch::REFUSED)->distinct()->pluck('strategy_rival_item_id')->mapWithKeys(static fn (mixed $id): array => [(int) $id => true])->all();
    }

    /**
     * @param  array<string, Verdict>  $verdicts
     * @param  array<string, OurOffer>  $offers
     * @param  array<string, StrategyItemMatch>  $known
     */
    private function keep(Knowledge $who, StrategyRivalItem $item, array $verdicts, array $offers, array $known): void
    {
        // Whoever decided it: what our offer is called and who may read of it is as the profile has it today.
        foreach (array_intersect_key($known, $offers) as $key => $match) {
            $match->update(['offer_name' => $offers[$key]->name, 'needs' => $offers[$key]->needs]);
        }

        foreach ($verdicts as $key => $verdict) {
            $before = $known[$key] ?? null;

            if ($before !== null && ($before->state !== StrategyItemMatch::SUGGESTED || $before->is_disputed)) {
                continue;
            }

            $says = [
                'offer_name' => $offers[$key]->name, 'verdict' => $verdict->kind, 'basis' => Said::allToKept($verdict->basis), 'against' => Said::allToKept($verdict->against),
                'confidence' => $verdict->confidence->toKept(), 'profile_version_id' => $who->versionId, 'needs' => $offers[$key]->needs,
            ];
            $before === null
                ? StrategyItemMatch::query()->createOrFirst(['legal_entity_id' => $who->company->id, 'offer_key' => $key, 'strategy_rival_item_id' => $item->id], $says)
                : $before->update($says);
        }

        // What nobody has looked at and no longer looks alike was only a thought.
        foreach (array_diff_key($known, $verdicts) as $gone) {
            if ($gone->state === StrategyItemMatch::SUGGESTED && ! $gone->is_disputed) {
                $gone->thoseThatWent()->whateverItNeeds()->delete();
                $gone->delete();
            }
        }
    }

    /**
     * @param  array<string, OurOffer>  $offers
     * @return array<string, array<string, true>> the keys of the offers by the words and numbers they have
     */
    private function indexed(array $offers): array
    {
        $byWord = [];

        foreach ($offers as $key => $offer) {
            foreach ([...OfferMatcher::words($offer->name, $offer->brand), ...OfferMatcher::words($offer->nameAr), ...OfferMatcher::words($offer->category)] as $word) {
                $byWord[$word][$key] = true;
            }

            foreach (array_intersect_key($offer->identifiers, array_flip(OurOffer::PUBLIC_NUMBERS)) as $kind => $number) {
                $byWord[$kind.':'.OfferMatcher::number($kind, $number)][$key] = true;
            }
        }

        return $byWord;
    }

    /**
     * @param  array<string, OurOffer>  $offers
     * @param  array<string, array<string, true>>  $byWord
     * @return array<string, OurOffer> those that have a word or a number in common with it
     */
    private function couldBe(StrategyRivalItem $item, array $offers, array $byWord): array
    {
        $words = [...OfferMatcher::words($item->name), ...OfferMatcher::words($item->name_ar), ...OfferMatcher::words($item->category)];

        foreach (array_intersect_key($item->identifiers, array_flip(OurOffer::PUBLIC_NUMBERS)) as $kind => $number) {
            $words[] = $kind.':'.OfferMatcher::number($kind, $number);
        }

        return array_intersect_key($offers, array_replace([], ...array_map(static fn (string $word): array => $byWord[$word] ?? [], $words)));
    }
}
