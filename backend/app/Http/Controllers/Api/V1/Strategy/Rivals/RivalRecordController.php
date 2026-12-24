<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Rivals;

use App\Domain\Access\AuditLogger;
use App\Domain\Money\Money;
use App\Domain\Research\Observation;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Parties\PartyBook;
use App\Domain\Strategy\Rivals\Comparison;
use App\Domain\Strategy\Rivals\ItemDraft;
use App\Domain\Strategy\Rivals\ItemMatches;
use App\Domain\Strategy\Rivals\PriceDraft;
use App\Domain\Strategy\Rivals\Recorder;
use App\Domain\Strategy\Rivals\RivalNews;
use App\Domain\Strategy\Rivals\RivalReading;
use App\Domain\Strategy\Rivals\SightingDraft;
use App\Domain\Strategy\Rivals\SightingKinds;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Rivals\EnterItemRequest;
use App\Http\Requests\Strategy\Rivals\EnterPriceRequest;
use App\Http\Requests\Strategy\Rivals\EnterSightingRequest;
use App\Http\Resources\Strategy\EvidenceAnswer;
use App\Http\Resources\Strategy\RivalAnswer;
use App\Http\Support\Refusal;
use App\Http\Support\RivalDesk;
use App\Models\LegalEntity;
use App\Models\ResearchPageVersion;
use App\Models\StrategyItemMatch;
use App\Models\StrategyParty;
use App\Models\StrategyRivalChange;
use App\Models\StrategyRivalItem;
use App\Models\StrategyRivalPrice;
use App\Models\StrategyRivalSighting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** What was seen of one competitor, each thing with its day and what it rests on, and what a person adds by hand. */
final class RivalRecordController extends Controller
{
    private const EVIDENCE_OF = ['item' => StrategyRivalItem::class, 'price' => StrategyRivalPrice::class, 'sighting' => StrategyRivalSighting::class, 'change' => StrategyRivalChange::class];

    public function __construct(private readonly RivalDesk $desk, private readonly RivalReading $reading, private readonly ItemMatches $matches, private readonly RivalNews $news, private readonly AuditLogger $audit) {}

    public function items(Request $request, LegalEntity $entity, int $party): JsonResponse
    {
        $asked = $request->validate([
            'kind' => ['sometimes', Rule::in(StrategyRivalItem::KINDS)], 'words' => ['sometimes', 'string', 'max:100'], 'gone' => ['sometimes', 'boolean'], 'offers' => ['sometimes', 'boolean'], 'beside_ours' => ['sometimes', 'boolean'],
        ]);
        $today = $this->desk->today($entity);
        $page = StrategyRivalItem::query()->where('strategy_party_id', $this->desk->party($party)->id)
            ->when(isset($asked['kind']), static fn (Builder $some): Builder => $some->where('kind', $asked['kind']))
            ->when(isset($asked['words']), static fn (Builder $some): Builder => $some->where('name', 'ilike', '%'.addcslashes($asked['words'], '%_\\').'%'))
            ->when(! $request->boolean('gone'), static fn (Builder $some): Builder => $some->whereNull('gone_since'))
            // What they have and we do not, or the other way round.
            ->when(isset($asked['beside_ours']), static fn (Builder $some): Builder => $some->has('matches', $request->boolean('beside_ours') ? '>=' : '<', 1, 'and', static fn (Builder $match): Builder => $match->where('verdict', '!=', StrategyItemMatch::REFUSED)))
            // What is on offer today: it was so on the last look, and it still holds.
            ->when($request->boolean('offers'), static fn (Builder $some): Builder => $some->whereNull('gone_since')->whereHas('prices', static fn (Builder $price): Builder => $price->where('kind', StrategyRivalPrice::OFFER)
                ->ofTheLastDay()->holdingOn($today)))
            ->orderBy('name')->orderBy('id')->paginate(RivalDesk::size($request, 50));
        $ids = array_map(static fn (StrategyRivalItem $one): int => (int) $one->id, $page->items());
        $latest = Comparison::latest($ids, $today);
        $beside = ItemMatches::besideOurs($ids);

        return response()->json([
            'data' => array_map(static fn (StrategyRivalItem $one): array => [...RivalAnswer::item($one, $latest[(int) $one->id] ?? []), 'is_beside_ours' => isset($beside[(int) $one->id])], $page->items()),
            'meta' => RivalDesk::pages($page),
        ]);
    }

    /** One of them with its prices over time, the oldest first. */
    public function item(Request $request, LegalEntity $entity, int $party, int $item): JsonResponse
    {
        $months = (int) ($request->validate(['months' => ['sometimes', 'integer', 'min:1', 'max:60']])['months'] ?? 24);
        $found = $this->desk->item($this->desk->party($party)->id, $item);
        [$told, $withheld] = $this->matches->toldTo(RivalDesk::reader($request), $this->desk->knows($entity));
        $prices = StrategyRivalPrice::query()->where('strategy_rival_item_id', $found->id)->where('seen_on', '>=', now()->subMonths($months)->toDateString())->orderBy('seen_on')->orderBy('id')->limit(2000)->get();

        return response()->json(['data' => [
            ...RivalAnswer::item($found, Comparison::latest([(int) $found->id], $this->desk->today($entity))[(int) $found->id] ?? []), 'history' => $prices->map(RivalAnswer::price(...))->all(),
            'matches' => $found->matches()->with(['item.party', 'decidedBy', 'thoseThatWent.decidedBy'])->whereNotIn('offer_key', $withheld)->orderBy('id')->get()->map(static fn (StrategyItemMatch $one): array => RivalAnswer::match($one, $told[$one->offer_key] ?? null))->all(),
        ]]);
    }

    public function sightings(Request $request, LegalEntity $entity, int $party): JsonResponse
    {
        $asked = $request->validate(['dimension' => ['sometimes', Rule::in(SightingKinds::DIMENSIONS)], 'gone' => ['sometimes', 'boolean']]);
        $page = StrategyRivalSighting::query()->with('item')->where('strategy_party_id', $this->desk->party($party)->id)
            ->when(isset($asked['dimension']), static fn (Builder $some): Builder => $some->where('dimension', $asked['dimension']))
            ->when(! $request->boolean('gone'), static fn (Builder $some): Builder => $some->whereNull('gone_since'))
            ->orderByDesc('last_seen_on')->orderByDesc('id')->paginate(RivalDesk::size($request, 50));

        return response()->json(['data' => array_map(RivalAnswer::sighting(...), $page->items()), 'meta' => RivalDesk::pages($page)]);
    }

    public function evidence(Request $request, LegalEntity $entity, int $party, EvidenceDesk $evidence): JsonResponse
    {
        $asked = $request->validate(['of' => ['required', Rule::in(array_keys(self::EVIDENCE_OF))], 'id' => ['required', 'integer', 'min:1']]);
        $party = (int) $this->desk->party($party)->id;
        $of = self::EVIDENCE_OF[$asked['of']];
        $record = $of::query()->when($of === StrategyRivalPrice::class,
            static fn (Builder $one): Builder => $one->whereHas('item', static fn (Builder $item): Builder => $item->where('strategy_party_id', $party)),
            static fn (Builder $one): Builder => $one->where('strategy_party_id', $party))->findOrFail($of === StrategyRivalPrice::class ? (int) $asked['id'] : $of::whichCountsFor((int) $asked['id']));
        $read = $evidence->of($record, RivalDesk::reader($request));
        $versions = $read->rows->where('kind', EvidenceKind::PUBLIC_OBSERVATION)->map(static fn ($one): mixed => $one->source['version_id'] ?? null)->filter()->unique()->all();
        $addresses = ResearchPageVersion::query()->with('page')->whereKey($versions)->get()->mapWithKeys(static fn (ResearchPageVersion $one): array => [(int) $one->id => $one->page->canonical_address ?? $one->page->address])->all();

        return response()->json(['data' => EvidenceAnswer::of($read, $addresses)]);
    }

    public function storeItem(EnterItemRequest $request, LegalEntity $entity, int $party): JsonResponse
    {
        $says = $request->validated();

        return $this->entered($request, $entity, $party, static fn (Recorder $recorder): StrategyRivalItem => $recorder->item(new ItemDraft(
            $says['kind'], $says['name'], $says['name_ar'] ?? null, $says['brand'] ?? null, $says['category'] ?? null, $says['identifiers'] ?? [], $says['size'] ?? null, $says['period'] ?? null, $says['features'] ?? [], $says['limits'] ?? [], $says['address'] ?? null,
        )), RivalAnswer::item(...));
    }

    public function storePrice(EnterPriceRequest $request, LegalEntity $entity, int $party, int $item): JsonResponse
    {
        $says = $request->validated();
        $found = $this->desk->item($this->desk->party($party)->id, $item);

        return $this->entered($request, $entity, $party, static fn (Recorder $recorder): StrategyRivalPrice => $recorder->price(self::thatCounts($found), new PriceDraft(
            $says['kind'], Money::of($says['amount'], $says['currency']), $says['place'] ?? null, $says['seller'] ?? null, $says['valid_from'] ?? null, $says['valid_until'] ?? null, $says['tax'] ?? null, $says['shipping'] ?? null,
            isset($says['shipping_amount']) ? Money::of($says['shipping_amount'], $says['currency']) : null,
        )), RivalAnswer::price(...));
    }

    public function storeSighting(EnterSightingRequest $request, LegalEntity $entity, int $party): JsonResponse
    {
        $says = $request->validated();
        $item = isset($says['item']) ? $this->desk->item($this->desk->party($party)->id, (int) $says['item']) : null;

        return $this->entered($request, $entity, $party, static fn (Recorder $recorder): StrategyRivalSighting => $recorder->sighting(new SightingDraft(
            $says['kind'], $says['value'], $says['topic'] ?? null, $says['number'] ?? null, $says['unit'] ?? null, isset($says['sample']) ? (int) $says['sample'] : null, $says['place'] ?? null,
            $says['kind'] === 'claim' ? Observation::CLAIM : Observation::STATEMENT, $says['address'] ?? null, $says['happened_on'] ?? null, $says['published_on'] ?? null, $says['valid_until'] ?? null,
        ), $item === null ? null : self::thatCounts($item)), RivalAnswer::sighting(...));
    }

    /** It was looked up before its turn came, and may have gone into another since. */
    private static function thatCounts(StrategyRivalItem $item): StrategyRivalItem
    {
        return StrategyRivalItem::query()->findOrFail(StrategyRivalItem::whichCountsFor((int) $item->id));
    }

    /**
     * @param  \Closure(Recorder): Model  $write
     * @param  \Closure(Model): array<string, mixed>  $answer
     */
    private function entered(Request $request, LegalEntity $entity, int $partyId, \Closure $write, \Closure $answer): JsonResponse
    {
        $party = $this->desk->party($partyId);
        $by = RivalDesk::reader($request);
        $day = (string) $request->input('seen_on');
        $problems = array_values(array_filter([
            $day > $this->desk->today($entity) ? 'day_to_come' : null,
            in_array($party->state, [StrategyParty::SUGGESTED, StrategyParty::CONFIRMED], true) ? null : 'nobody_follows_them',
        ]));

        if ($problems !== []) {
            return Refusal::because($problems, 'strategy_rivals');
        }

        $who = $this->desk->knows($entity);
        $record = DB::transaction(function () use ($who, $party, $day, $by, $request, $write): Model {
            $party = PartyBook::asItIsNow($party);
            RivalReading::alone((int) $party->id);
            $recorder = $this->reading->recorder($who, $party, $day, true, by: $by, address: $request->input('address'));
            $record = $write($recorder);
            $this->matches->look($who, $recorder->touched());
            $recorder->finish();
            $this->audit->log('strategy.rival.entered', $record, ['record' => ['from' => null, 'to' => $record->getTable()], 'seen_on' => ['from' => null, 'to' => $day]], actor: $by);

            return $record;
        });
        $this->news->tell($who);

        return response()->json(['data' => $answer($record->refresh())], 201);
    }
}
