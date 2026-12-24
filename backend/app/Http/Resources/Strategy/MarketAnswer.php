<?php

declare(strict_types=1);

namespace App\Http\Resources\Strategy;

use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Markets\MarketBook;
use App\Domain\Strategy\Markets\MarketFacts;
use App\Domain\Strategy\Markets\PlaceBook;
use App\Domain\Strategy\Markets\WithReasons;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyMarket;
use App\Models\StrategyMarketEntry;
use App\Models\StrategyMarketEntryVersion;
use App\Models\StrategyMarketFact;
use App\Models\StrategyMarketGap;
use App\Models\StrategyPartner;
use App\Models\StrategyPartnerCheck;
use App\Models\StrategyParty;
use App\Models\StrategyPartyRole;
use App\Models\User;

/** How each record about a market is answered: the same everywhere it is shown. */
final readonly class MarketAnswer
{
    public function __construct(private MarketBook $book, private PlaceBook $places) {}

    /** @return array<string, mixed> */
    public function market(StrategyMarket $market, Knowledge $who, User $reader): array
    {
        $relation = $this->book->relation($who, $market);
        $leftOut = $this->book->leftOut($who, $market);

        return [
            ...$this->short($market),
            'relation' => self::coded('relations', $relation), 'state' => self::coded('states', $market->state), 'about' => $market->about,
            'place' => $market->country === null ? null : $this->places->told($market->country), 'countries' => array_map($this->places->told(...), $market->countries),
            'parent' => $market->parent === null ? null : $this->short($market->parent), 'buyers' => $market->buyers === null ? null : self::coded('buyers', $market->buyers),
            'models' => array_map(static fn (string $one): array => self::coded('models', $one), $market->models), 'offer_keys' => $market->offer_keys,
            'found_by' => self::coded('found_by', $market->found_by), 'because' => WithReasons::for($market->because, $reader, (int) $market->legal_entity_id),
            'is_left_out_by_the_profile' => $leftOut !== [] && $leftOut === $this->book->placesOf($market), 'left_out' => array_map($this->places->told(...), $leftOut),
            'official' => [
                'state' => $market->look_state === null ? null : self::coded('look_states', $market->look_state), 'at' => $market->looked_at?->toIso8601String(),
                'reason' => $market->look_reason === null ? null : self::whyNotRead($market->look_reason),
            ],
            ...self::decided($market), 'answered_before' => FormerAnswers::of($market, 'strategy_markets.states'),
        ];
    }

    /** @return array{id: int, kind: array<string, mixed>, name: string, name_ar: string, country: string|null} */
    public function short(StrategyMarket $market): array
    {
        $name = $this->book->nameOf($market);

        return ['id' => (int) $market->id, 'kind' => self::coded('kinds', $market->kind), 'name' => $name['en'], 'name_ar' => $name['ar'], 'country' => $market->country];
    }

    /** @return array<string, mixed> */
    public static function fact(StrategyMarketFact $fact): array
    {
        return [
            'id' => (int) $fact->id, 'topic' => self::coded('topics', $fact->topic), 'measure' => $fact->measure === null ? null : self::coded('measures', $fact->measure), 'offer_key' => $fact->offer_key,
            'definition' => $fact->definition, 'text' => $fact->text, 'language' => $fact->language, 'names' => $fact->names,
            'value' => MarketFacts::plain($fact->value), 'value_to' => MarketFacts::plain($fact->value_to), 'unit' => $fact->unit, 'currency' => $fact->currency,
            'basis' => self::coded('bases', $fact->basis), 'nature' => self::coded('natures', $fact->nature), 'about_from' => $fact->about_from?->toDateString(), 'about_to' => $fact->about_to?->toDateString(),
            'published_on' => $fact->published_on?->toDateString(), 'seen_on' => $fact->seen_on->toDateString(), 'source_name' => $fact->source_name, 'is_official' => $fact->source_kind === 'official_statistics',
            'address' => $fact->address, 'entered_by' => $fact->entered_by === null ? null : $fact->enteredBy?->name, 'instead_of' => $fact->supersedes_id === null ? null : (int) $fact->supersedes_id,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $inTheWay  what keeps a paper that was called ready from being decided on now
     * @return array<string, mixed>
     */
    public function entry(StrategyMarketEntry $entry, array $inTheWay = []): array
    {
        $newest = $entry->newest;
        $base = $newest->figures['cases']['base']['figures'];

        return [
            'id' => (int) $entry->id, 'name' => $entry->name, 'state' => self::coded('entry_states', $entry->state), 'market' => $this->short($entry->market), 'version' => $newest->version,
            'currency' => $newest->figures['currency'], 'months' => $newest->figures['months'], 'starts_on' => $newest->figures['starts_on'],
            'told' => array_map(static fn (string $one): mixed => $base[$one] ?? null, array_combine($of = ['lowest_cash', 'net_cash', 'break_even_month', 'payback_months', 'npv'], $of)),
            'asks_open' => count(array_filter($newest->asks, static fn (array $one): bool => $one['state'] === 'open')),
            'in_the_way' => $entry->state === StrategyMarketEntry::READY ? $inTheWay : [], 'started_by' => $entry->startedBy?->name, 'changed_at' => $newest->created_at->toIso8601String(), ...self::decided($entry), 'answered_before' => FormerAnswers::of($entry, 'strategy_markets.entry_states'),
        ];
    }

    /** @return array<string, mixed> */
    public static function version(StrategyMarketEntryVersion $one): array
    {
        return [
            'version' => $one->version, 'activity' => $one->activity, 'offer_keys' => $one->offer_keys, 'plan' => $one->plan, 'figures' => $one->figures,
            'what_for' => (object) array_map(static fn (string $what): array => self::coded('what_for', $what), $one->what_for),
            'asks' => array_map(static fn (array $ask): array => [...self::coded('asks', $ask['key'], 'key'), 'state' => self::coded('ask_states', $ask['state']), 'note' => $ask['note']], $one->asks),
            'stops' => $one->stops, 'note' => $one->note, 'made_by' => $one->madeBy?->name, 'made_at' => $one->created_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function gap(StrategyMarketGap $gap): array
    {
        return [
            'id' => (int) $gap->id, 'kind' => self::coded('gap_kinds', $gap->kind), 'state' => self::coded('gap_states', $gap->state), 'subject' => $gap->subject, 'subject_ar' => $gap->subject_ar, 'language' => $gap->language,
            'market' => $gap->market === null ? null : $this->short($gap->market), 'offer' => $gap->offer_key === null ? null : ['key' => $gap->offer_key, 'name' => $gap->offer_name],
            'asked' => Said::allFromKept($gap->asked), 'offered' => Said::allFromKept($gap->offered), 'could' => Said::allFromKept($gap->could), 'against' => Said::allFromKept($gap->against),
            'note' => $gap->note, 'confidence' => Confidence::fromKept($gap->confidence), 'found_by' => self::coded('found_by', $gap->found_by),
            'first_seen_on' => $gap->first_seen_on->toDateString(), 'last_seen_on' => $gap->last_seen_on->toDateString(), ...self::decided($gap), 'answered_before' => FormerAnswers::of($gap, 'strategy_markets.gap_states'),
        ];
    }

    /** @return array<string, mixed> */
    public function partner(StrategyParty $party): array
    {
        return [
            'id' => (int) $party->id, 'name' => $party->name, 'name_ar' => $party->name_ar, 'address' => $party->address, 'state' => ['value' => $party->state] + self::coded('partner_states', $party->left_out_from === null ? $party->state : 'left_out_by_the_profile'),
            'markets' => array_map($this->places->told(...), $party->markets),
            'roles' => $party->roles->unique('role')->map(static fn (StrategyPartyRole $one): array => [...self::coded('roles', $one->role), 'why' => Said::allFromKept($one->why ?? [])])->values()->all(),
            'is_a_competitor_too' => $party->roles->contains('role', 'competitor'), 'confidence' => $party->confidence === null ? null : Confidence::fromKept($party->confidence), ...self::decided($party),
        ];
    }

    /** @return array<string, mixed> */
    public static function sheet(?StrategyPartner $sheet): array
    {
        return [
            'handles' => $sheet->handles ?? [], 'channels' => $sheet->channels ?? [], 'capacity' => $sheet?->capacity, 'risks' => $sheet->risks ?? [], 'note' => $sheet?->note,
            'contact' => $sheet?->contact_kind === null ? null : ['kind' => self::coded('contacts', $sheet->contact_kind), 'value' => $sheet->contact, 'page' => $sheet->contact_page, 'seen_on' => $sheet->contact_seen_on->toDateString()],
            // What was written about one who turned out to be the same, where both had a sheet.
            'also_said' => ($sheet?->thoseThatWent ?? collect())->map(static fn (StrategyPartner $one): array => [
                'capacity' => $one->capacity, 'note' => $one->note, 'contact' => $one->contact_kind === null ? null : ['kind' => self::coded('contacts', $one->contact_kind), 'value' => $one->contact, 'page' => $one->contact_page, 'seen_on' => $one->contact_seen_on->toDateString()],
                'by' => $one->changedBy?->name, 'at' => $one->updated_at->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function check(string $point, ?StrategyPartnerCheck $one, bool $isInForce): array
    {
        return [
            ...self::coded('checks', $point, 'point'), 'needs_a_paper' => in_array($point, StrategyPartnerCheck::PROVEN, true), 'answer' => self::coded('answers', $one->answer ?? 'unknown'), 'note' => $one?->note,
            'valid_until' => $one?->valid_until?->toDateString(), 'has_run_out' => $one !== null && ! $isInForce, 'answered_by' => $one?->answeredBy?->name, 'answered_at' => $one?->updated_at->toIso8601String(),
            'paper' => $one?->evidence === null ? null : ['id' => (int) $one->evidence->id, 'kind' => $one->evidence->kind, 'said' => $one->evidence->said === null ? null : Said::fromKept($one->evidence->said)],
            // What was answered of one who turned out to be the same, where both had an answer.
            'also_said' => ($one?->thoseThatWent ?? collect())->map(static fn (StrategyPartnerCheck $went): array => ['answer' => self::coded('answers', $went->answer), 'note' => $went->note, 'by' => $went->answeredBy?->name, 'at' => $went->updated_at->toIso8601String()])->values()->all(),
        ];
    }

    public static function whyNotRead(string $why): Said
    {
        $in = array_find(['search', 'why', 'used_up'], static fn (string $list): bool => trans()->has("strategy_fetch.{$list}.{$why}", 'en'));

        return Said::of($in === null ? 'strategy_markets.look_states.not_read' : "strategy_fetch.{$in}.{$why}");
    }

    /** @return array<string, mixed> */
    public static function coded(string $of, string $value, string $as = 'value'): array
    {
        return [$as => $value, 'label' => Said::of('strategy_markets.'.$of.'.'.$value)];
    }

    /** @return array{decided_by: string|null, decided_at: string|null, decided_because: string|null} */
    private static function decided(StrategyMarket|StrategyMarketEntry|StrategyMarketGap|StrategyParty $one): array
    {
        return ['decided_by' => $one->decidedBy?->name, 'decided_at' => $one->decided_at?->toIso8601String(), 'decided_because' => $one->decided_because];
    }
}
