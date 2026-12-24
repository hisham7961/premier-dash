<?php

declare(strict_types=1);

namespace App\Http\Resources\Strategy;

use App\Domain\Intelligence\Comparable\PricePair;
use App\Domain\Intelligence\Comparable\StatedPrice;
use App\Domain\Money\Money;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Rivals\Comparison;
use App\Domain\Strategy\Rivals\ItemMatches;
use App\Domain\Strategy\Rivals\OurOffer;
use App\Domain\Strategy\Rivals\SightingKinds;
use App\Domain\Strategy\Said;
use App\Models\StrategyItemMatch;
use App\Models\StrategyParty;
use App\Models\StrategyRival;
use App\Models\StrategyRivalChange;
use App\Models\StrategyRivalItem;
use App\Models\StrategyRivalOutlook;
use App\Models\StrategyRivalPage;
use App\Models\StrategyRivalPrice;
use App\Models\StrategyRivalResponse;
use App\Models\StrategyRivalSighting;

/** How each record of a competitor is answered: the same everywhere it is shown. */
final class RivalAnswer
{
    /** @return array<string, mixed> */
    public static function party(StrategyParty $party, ?StrategyRival $rival): array
    {
        return [
            'id' => (int) $party->id, 'name' => $party->name, 'name_ar' => $party->name_ar, 'address' => $party->address, 'domain' => $party->domain, 'markets' => $party->markets,
            'state' => ['value' => $party->state, 'label' => Said::of('strategy_rivals.states.'.($party->left_out_from === null ? $party->state : 'left_out_by_the_profile'))],
            'kind' => self::kind($rival), 'scope' => $rival?->scope, 'tax' => $rival->tax ?? 'unknown', 'shipping' => $rival->shipping ?? 'unknown', 'terms' => self::terms($rival),
        ];
    }

    /** Who said on what terms their prices are shown, and what was said of one who turned out to be the same. @return array<string, mixed> */
    private static function terms(?StrategyRival $rival): array
    {
        return [
            'said_by' => $rival?->termsBy?->name, 'said_at' => $rival?->terms_at?->toIso8601String(), 'disputed' => $rival->terms_disputed ?? [],
            'also_said' => $rival?->relationLoaded('thoseThatWent') !== true ? [] : $rival->thoseThatWent->filter(static fn (StrategyRival $one): bool => $one->scope !== null || $one->tax !== 'unknown' || $one->shipping !== 'unknown')->map(static fn (StrategyRival $one): array => [
                'tax' => $one->tax, 'shipping' => $one->shipping, 'scope' => $one->scope, 'by' => $one->termsBy?->name, 'at' => ($one->terms_at ?? $one->updated_at)->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /** What a person said goes before what was worked out, and the other is still told. @return array<string, mixed> */
    public static function kind(?StrategyRival $rival): array
    {
        $kind = $rival->said_kind ?? $rival?->worked_kind;

        return [
            'value' => $kind, 'label' => Said::of('strategy_rivals.kinds.'.($kind ?? 'open')), 'is_said_by_a_person' => $rival?->said_kind !== null,
            'because' => $rival?->said_kind !== null ? [] : Said::allFromKept($rival->worked_because ?? []), 'said_because' => $rival?->said_because, 'said_by' => $rival?->saidBy?->name, 'said_at' => $rival?->said_at?->toIso8601String(),
            'worked_out' => $rival?->worked_kind, 'worked_out_because' => Said::allFromKept($rival->worked_because ?? []), 'out_of_date' => self::outOfDate($rival),
            // What people said of one who turned out to be the same.
            'also_said' => $rival?->relationLoaded('thoseThatWent') !== true ? [] : $rival->thoseThatWent->whereNotNull('said_kind')->map(static fn (StrategyRival $one): array => [
                'value' => $one->said_kind, 'label' => Said::of('strategy_rivals.kinds.'.$one->said_kind), 'because' => $one->said_because, 'by' => $one->saidBy?->name, 'at' => $one->said_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /** Whether a conclusion is of before two became one, and has not been worked again since. */
    public static function outOfDate(StrategyRival|StrategyRivalOutlook|null $one): ?Said
    {
        return $one?->out_of_date_since === null ? null : Said::of('strategy_rivals.out_of_date');
    }

    /**
     * @param  array<string, StrategyRivalPrice>  $prices  by their kind
     * @return array<string, mixed>
     */
    public static function item(StrategyRivalItem $item, array $prices = []): array
    {
        return [
            'id' => (int) $item->id, 'party_id' => (int) $item->strategy_party_id, 'kind' => $item->kind, 'kind_label' => Said::of('strategy_rivals.item_kinds.'.$item->kind), 'name' => $item->name, 'name_ar' => $item->name_ar,
            'brand' => $item->brand, 'category' => $item->category, 'identifiers' => (object) $item->identifiers,
            'size' => $item->measure_kind === null ? null : ['kind' => $item->measure_kind, 'amount' => (string) $item->measure_amount, 'said' => Said::of('strategy_rivals.measures.'.$item->measure_kind.($item->pack > 1 ? '_pack' : ''), ['amount' => self::plain((string) $item->measure_amount), 'pack' => (int) $item->pack])],
            'pack' => $item->pack, 'period' => $item->period === null ? null : ['value' => $item->period, 'label' => Said::of('strategy_rivals.periods.'.$item->period)],
            'features' => $item->features, 'limits' => $item->limits, 'address' => $item->address,
            'first_seen_on' => $item->first_seen_on->toDateString(), 'last_seen_on' => $item->last_seen_on->toDateString(), 'gone_since' => $item->gone_since?->toDateString(), 'is_by_hand' => $item->entered_by !== null,
            'prices' => (object) array_map(self::price(...), $prices),
        ];
    }

    /** @return array<string, mixed> */
    public static function price(StrategyRivalPrice $price): array
    {
        return [
            'id' => (int) $price->id, 'kind' => $price->kind, 'kind_label' => Said::of('strategy_rivals.price_kinds.'.$price->kind), 'amount' => Money::of((string) $price->amount, $price->currency),
            'base' => $price->base_amount === null ? null : Money::of((string) $price->base_amount, $price->base_currency), 'rate_age_days' => $price->rate_age,
            'seen_on' => $price->seen_on->toDateString(), 'valid_from' => $price->valid_from?->toDateString(), 'valid_until' => $price->valid_until?->toDateString(),
            'place' => $price->place, 'seller' => $price->seller, 'tax' => ['value' => $price->tax, 'label' => Said::of('strategy_rivals.tax.'.$price->tax)], 'shipping' => ['value' => $price->shipping, 'label' => Said::of('strategy_rivals.shipping.'.$price->shipping)],
            'shipping_amount' => $price->shipping_amount === null ? null : Money::of((string) $price->shipping_amount, $price->currency),
            'doubts' => self::doubts($price->doubts), 'is_by_hand' => $price->entered_by !== null, 'evidence_from_page' => $price->research_observation_id !== null,
        ];
    }

    /** @return array<string, mixed> */
    public static function sighting(StrategyRivalSighting $one): array
    {
        return [
            'id' => (int) $one->id, 'dimension' => $one->dimension, 'kind' => $one->kind, 'kind_label' => Said::of('strategy_rivals.sightings.'.$one->kind), 'value' => $one->value, 'value_label' => ($label = SightingKinds::said($one->kind, $one->value)) instanceof Said ? $label : null,
            'topic' => $one->topic === null ? null : ['value' => $one->topic, 'label' => Said::of('strategy_rivals.topics.'.$one->topic)], 'number' => $one->number === null ? null : self::plain((string) $one->number), 'unit' => $one->unit, 'sample' => $one->sample,
            // Never a fact about them: what they, or somebody else, say of themselves in public.
            'is_a_claim' => $one->nature === 'claim', 'claim_note' => $one->nature === 'claim' ? Said::of('strategy_rivals.their_claim') : null,
            'place' => $one->place, 'address' => $one->address, 'item' => $one->item === null ? null : ['id' => (int) $one->item->id, 'name' => $one->item->name],
            'happened_on' => $one->happened_on?->toDateString(), 'published_on' => $one->published_on?->toDateString(), 'valid_until' => $one->valid_until?->toDateString(),
            'seen_on' => $one->seen_on->toDateString(), 'last_seen_on' => $one->last_seen_on->toDateString(), 'gone_since' => $one->gone_since?->toDateString(), 'doubts' => self::doubts($one->doubts), 'is_by_hand' => $one->entered_by !== null,
        ];
    }

    /** @return array<string, mixed> */
    public static function page(StrategyRivalPage $page): array
    {
        return [
            'id' => (int) $page->id, 'address' => $page->address, 'kind' => ['value' => $page->kind, 'label' => Said::of('strategy_rivals.page_kinds.'.$page->kind)], 'found_by' => ['value' => $page->found_by, 'label' => Said::of('strategy_rivals.found_by.'.$page->found_by)],
            'is_followed' => $page->is_followed, 'state' => $page->state === null ? null : ['value' => $page->state, 'label' => Said::of('strategy_fetch.states.'.$page->state)], 'reason' => $page->reason === null ? null : Said::of('strategy_fetch.why.'.$page->reason),
            'tried_at' => $page->tried_at?->toIso8601String(), 'read_at' => $page->read_at?->toIso8601String(),
        ];
    }

    /** @param  OurOffer|null  $offer  ours as the profile has it now, or null where it is no longer in it @return array<string, mixed> */
    public static function match(StrategyItemMatch $match, ?OurOffer $offer = null): array
    {
        return [
            'id' => (int) $match->id, 'offer_key' => $match->offer_key, 'offer_name' => $offer->name ?? $match->offer_name, 'item' => ['id' => (int) $match->item->id, 'name' => $match->item->name, 'party_id' => (int) $match->item->strategy_party_id, 'party' => $match->item->party?->name],
            ...self::verdict($match), 'look_again' => $offer !== null && ItemMatches::isToBeLookedAtAgain($match, $offer) ? Said::of('strategy_rivals.match.look_again') : null, 'decided_by' => $match->decidedBy?->name, 'decided_at' => $match->decided_at?->toIso8601String(), 'decided_because' => $match->decided_because,
            'is_disputed' => $match->is_disputed, 'also_said' => ! $match->relationLoaded('thoseThatWent') ? [] : $match->thoseThatWent->whereNotNull('decided_by')->map(static fn (StrategyItemMatch $one): array => [
                'value' => $one->verdict, 'label' => Said::of('strategy_rivals.verdicts.'.$one->verdict), 'because' => $one->decided_because, 'by' => $one->decidedBy?->name, 'at' => $one->decided_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private static function verdict(StrategyItemMatch $match): array
    {
        return [
            'verdict' => ['value' => $match->verdict, 'label' => Said::of('strategy_rivals.verdicts.'.$match->verdict)], 'state' => ['value' => $match->state, 'label' => Said::of('strategy_rivals.match_states.'.$match->state)],
            'basis' => Said::allFromKept($match->basis), 'against' => Said::allFromKept($match->against), 'confidence' => Confidence::fromKept($match->confidence),
        ];
    }

    /** @return array<string, mixed> */
    public static function offer(OurOffer $offer): array
    {
        return ['key' => $offer->key, 'name' => $offer->name, 'name_ar' => $offer->nameAr, 'kind' => $offer->kind, 'brand' => $offer->brand, 'category' => $offer->category, 'size' => $offer->measure === null ? null : ['kind' => $offer->measure->kind, 'amount' => $offer->measure->amount, 'said' => Comparison::sized($offer->measure)],
            'period' => $offer->period, 'features' => $offer->features, 'limits' => $offer->limits, 'price' => self::stated($offer->price)];
    }

    /** @return array<string, mixed>|null */
    public static function stated(?StatedPrice $price): ?array
    {
        return $price === null ? null : ['amount' => $price->amount, 'on' => $price->on, 'place' => $price->place, 'period' => $price->period, 'tax' => $price->tax, 'shipping' => $price->shipping];
    }

    /** @return array<string, mixed>|null */
    public static function pair(?PricePair $pair): ?array
    {
        return $pair === null ? null : ['basis' => self::basis($pair->basis), 'ours' => $pair->ours, 'theirs' => $pair->theirs, 'percent' => $pair->percent];
    }

    /** For how much, and where something is paid again and again also for how long. @return array{value: string, label: Said} */
    private static function basis(string $basis): array
    {
        [$size, $over] = [...explode('.', $basis), null];
        $label = Said::of('strategy_rivals.bases.'.$size);

        return ['value' => $basis, 'label' => $over === null ? $label : Said::of('strategy_rivals.bases_over.both', ['size' => $label, 'over' => Said::of('strategy_rivals.bases_over.'.$over)])];
    }

    /**
     * @param  array<string, mixed>  $row  of the comparison
     * @return array<string, mixed>
     */
    public static function row(array $row): array
    {
        $among = $row['among'];

        return [
            'offer' => self::offer($row['offer']), 'why_no_price' => $row['why_no_price'], 'realized' => $row['realized'], 'realized_days' => $row['realized_days'],
            'cells' => array_map(static fn (array $cell): array => ! isset($cell['item']) ? $cell : [
                'party_id' => $cell['party_id'], 'state' => $cell['state'], 'match' => ['id' => (int) $cell['match']->id, ...self::verdict($cell['match'])], 'item' => self::item($cell['item'], $cell['prices']),
                'pair' => self::pair($cell['pair']), 'why' => $cell['why'], 'limits' => $cell['limits'], 'differences' => $cell['differences'], 'is_far_off' => $cell['is_far_off'] ?? false,
            ], $row['cells']),
            'among' => [...$among, 'basis' => $among['basis'] === null ? null : self::basis($among['basis'])],
        ];
    }

    /** @return array<string, mixed> */
    public static function change(StrategyRivalChange $one): array
    {
        return [
            'id' => (int) $one->id, 'party' => ['id' => (int) $one->strategy_party_id, 'name' => $one->party?->name, 'name_ar' => $one->party?->name_ar], 'item' => $one->item === null ? null : ['id' => (int) $one->item->id, 'name' => $one->item->name],
            'dimension' => ['value' => $one->dimension, 'label' => Said::of('strategy_rivals.dimensions.'.$one->dimension)], 'kind' => $one->kind, 'nature' => ['value' => $one->nature, 'label' => Said::of('strategy_rivals.natures.'.$one->nature)],
            'said' => Said::fromKept($one->said), 'was' => $one->was, 'is' => $one->is, 'percent' => $one->percent === null ? null : bcadd((string) $one->percent, '0', 1),
            'weight' => ['value' => $one->weight, 'label' => Said::of('strategy_rivals.weights.'.$one->weight)], 'because' => Said::allFromKept($one->because), 'was_seen_on' => $one->was_seen_on?->toDateString(), 'seen_on' => $one->seen_on->toDateString(),
        ];
    }

    /** @return array<string, mixed> */
    public static function outlook(StrategyRivalOutlook $one): array
    {
        return [
            'id' => (int) $one->id, 'party' => ['id' => (int) $one->strategy_party_id, 'name' => $one->party?->name, 'name_ar' => $one->party?->name_ar], 'item' => $one->item === null ? null : ['id' => (int) $one->item->id, 'name' => $one->item->name],
            'kind' => ['value' => $one->kind, 'label' => Said::of('strategy_rivals.natures.'.$one->kind)], 'subject' => $one->subject, 'said' => Said::fromKept($one->said), 'basis' => $one->basis, 'forecast' => $one->forecast,
            'limits' => Said::allFromKept($one->limits), 'instead' => Said::allFromKept($one->instead), 'confidence' => Confidence::fromKept($one->confidence), 'expected_from' => $one->expected_from?->toDateString(), 'expected_to' => $one->expected_to?->toDateString(),
            'worked_on' => $one->worked_on->toDateString(), 'state' => ['value' => $one->state, 'label' => Said::of('strategy_rivals.outlook_states.'.$one->state)], 'came_to' => $one->came_to, 'settled_on' => $one->settled_on?->toDateString(), 'out_of_date' => self::outOfDate($one),
        ];
    }

    /**
     * What it would come to for us, each offer as a page shows it.
     *
     * @param  array<string, mixed>  $effect
     * @return array<string, mixed>
     */
    public static function effect(array $effect): array
    {
        $position = $effect['position'];

        return [...$effect, 'position' => $position === null ? null : ['now' => self::pair($position['now']), 'after' => self::pair($position['after']), 'why_none' => $position['why_none']]];
    }

    /** The effect as it was worked out on that day, in the shape of one of today. @param  array<string, mixed>|null  $effect @return array<string, mixed>|null */
    private static function keptEffect(?array $effect): ?array
    {
        foreach (['now', 'after'] as $when) {
            if (is_string($basis = $effect['position'][$when]['basis'] ?? null)) {
                $effect['position'][$when]['basis'] = self::basis($basis);
            }
        }

        return $effect;
    }

    /** @return array<string, mixed> */
    public static function response(StrategyRivalResponse $one, bool $isWhole = false): array
    {
        return [
            'id' => (int) $one->id, 'party' => ['id' => (int) $one->strategy_party_id, 'name' => $one->party?->name, 'name_ar' => $one->party?->name_ar], 'change_id' => $one->strategy_rival_change_id, 'outlook_id' => $one->strategy_rival_outlook_id,
            'about' => ($about = $one->change ?? $one->outlook) === null ? null : Said::fromKept($about->said),
            'chosen' => ['value' => $one->chosen, 'label' => Said::of("strategy_rivals.responses.{$one->chosen}.title")], 'because' => $one->because, 'success' => $one->success, 'metric' => $one->metric, 'review_on' => $one->review_on->toDateString(),
            'state' => ['value' => $one->state, 'label' => Said::of('strategy_rivals.response_states.'.$one->state)], 'chosen_by' => $one->chosenBy?->name, 'chosen_at' => $one->created_at->toIso8601String(),
            'carried_out_on' => $one->carried_out_on?->toDateString(), 'carried_out_by' => $one->carriedOutBy?->name, 'carried_out_note' => $one->carried_out_note, 'looked_at_on' => $one->looked_at_on?->toDateString(), 'looked_at_by' => $one->lookedAtBy?->name,
            'outcome' => $one->outcome, 'lesson' => $one->lesson, ...$isWhole ? ['effect' => self::keptEffect($one->effect)] : [],
        ];
    }

    /** @param  list<string>|null  $doubts @return list<Said> */
    private static function doubts(?array $doubts): array
    {
        return array_map(static fn (string $one): Said => Said::of('strategy_fetch.doubts.'.$one), $doubts ?? []);
    }

    private static function plain(string $number): string
    {
        return str_contains($number, '.') ? rtrim(rtrim($number, '0'), '.') : $number;
    }
}
