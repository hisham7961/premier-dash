<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Know;

use App\Domain\Research\Way\Address;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Profile\Books\RealizedPrices;
use App\Domain\Strategy\Profile\Facts\CountryCodes;
use App\Domain\Strategy\Profile\Facts\FactBook;
use App\Domain\Strategy\Profile\Facts\Origin;
use App\Domain\Strategy\Profile\Registers\BrandBook;
use App\Domain\Strategy\Profile\Registers\Gtin;
use App\Domain\Strategy\Profile\Registers\OfferBook;
use App\Domain\Strategy\Profile\Section;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Know\DecideRowsRequest;
use App\Http\Requests\Strategy\Know\OfferPriceRequest;
use App\Http\Requests\Strategy\Know\OfferRequest;
use App\Http\Resources\Strategy\EvidenceAnswer;
use App\Http\Resources\Strategy\KnowAnswer;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyOffer;
use App\Models\StrategyProfileFact;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What a company offers: products, services, plans, families, packages and apps, and what it asks for them. */
final class OfferController extends Controller
{
    use DecidesRows;

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate(['kind' => ['sometimes', Rule::in(StrategyOffer::KINDS)], 'brand_id' => ['sometimes', 'integer']]);
        $page = $this->listed($request, $entity, StrategyOffer::class, ['name', 'name_ar', 'sku', 'gtin'])
            ->when(isset($asked['kind']), static fn (Builder $some): Builder => $some->where('kind', $asked['kind']))
            ->when(isset($asked['brand_id']), static fn (Builder $some): Builder => $some->where('strategy_brand_id', $asked['brand_id']))
            ->orderBy('name')->orderBy('id')->paginate(50);

        return response()->json(['data' => array_map(KnowAnswer::offer(...), $page->items()), 'meta' => KnowAnswer::pages($page)]);
    }

    public function show(Request $request, LegalEntity $entity, StrategyOffer $offer, EvidenceDesk $evidence, RealizedPrices $realized): JsonResponse
    {
        $prices = StrategyProfileFact::query()->with(['statedBy', 'decidedBy'])->where('legal_entity_id', $entity->id)->where('section', Section::OFFERS)->where('key', 'price:'.$offer->id)->orderByDesc('id')->limit(100)->get();
        $disputed = array_merge(...array_values(FactBook::conflicts($prices)));

        return response()->json(['data' => [
            ...KnowAnswer::offer($offer->load(['statedBy', 'decidedBy'])),
            // What the company asks, and beside it what it was paid on average. The two are never made one.
            'published' => $prices->map(static fn (StrategyProfileFact $one): array => [...KnowAnswer::fact($one), 'is_disputed' => in_array((int) $one->id, $disputed, true)])->all(),
            'realized' => $realized->of($entity, $offer),
            'evidence' => EvidenceAnswer::of($evidence->of($offer, $request->user())), 'history' => self::history($offer),
        ]]);
    }

    public function store(OfferRequest $request, LegalEntity $entity, OfferBook $offers): JsonResponse
    {
        $said = $request->validated();

        if (isset($said['gtin']) && Gtin::of($said['gtin']) === null) {
            return Refusal::because(['barcode_not_right'], 'strategy_know');
        }

        [$offer, $isNew] = $offers->enter($entity, $said, Origin::PERSON, $request->user(), [self::theirWord($request->user(), $said['name'])], isPublic: (bool) ($said['is_public'] ?? false));

        if (! $isNew) {
            return Refusal::because([$offer->mayBeReadBy($request->user()) ? 'said_already' : 'holds_out_of_sight'], 'strategy_know');
        }

        $this->audit->log('strategy.offer.entered', $offer, context: ['legal_entity_id' => (int) $entity->id, 'kind' => $offer->kind], actor: $request->user());

        return response()->json(['data' => KnowAnswer::offer($offer->load(['statedBy', 'decidedBy']))], 201);
    }

    public function update(OfferRequest $request, LegalEntity $entity, StrategyOffer $offer): JsonResponse
    {
        $said = $request->validated();

        if (isset($said['gtin'])) {
            $said['gtin'] = Gtin::of($said['gtin']);

            if ($said['gtin'] === null) {
                return Refusal::because(['barcode_not_right'], 'strategy_know');
            }
        }

        if (isset($said['name'])) {
            $said['folded'] = BrandBook::folded($said['name']);
        }

        $problems = $this->desk->change($offer, $said, $request->user());

        if ($problems !== []) {
            return Refusal::because($problems, 'strategy_know');
        }

        $this->audit->log('strategy.offer.changed', $offer, context: ['legal_entity_id' => (int) $entity->id, 'columns' => array_keys($request->validated())], actor: $request->user());

        return response()->json(['data' => KnowAnswer::offer(StrategyOffer::query()->with(['statedBy', 'decidedBy'])->findOrFail($offer->id))]);
    }

    public function decide(DecideRowsRequest $request, LegalEntity $entity): JsonResponse
    {
        return $this->decided($request, $entity, StrategyOffer::class, 'offer');
    }

    /** What the company asks for it from today on. */
    public function price(OfferPriceRequest $request, LegalEntity $entity, StrategyOffer $offer, FactBook $facts): JsonResponse
    {
        $said = $request->validated();
        $problems = array_keys(array_filter([
            'confirm_it_first' => $offer->state !== StrategyOffer::CONFIRMED,
            'country_unknown' => isset($said['country']) && ! CountryCodes::known($said['country']),
            'address_not_read' => isset($said['address']) && Address::of($said['address']) === null,
        ]));

        if ($problems !== []) {
            return Refusal::because($problems, 'strategy_know');
        }

        [$fact, $problems] = $facts->state($entity, OfferBook::price(
            $offer, [...$said, 'address' => isset($said['address']) ? Address::of($said['address'])?->url : null], Origin::PERSON, 'person:'.$request->user()->id.':'.now()->format('Uu'), $this->clock->today($entity)->toDateString(),
            [self::theirWord($request->user(), $offer->name.': '.$said['price'].' '.$said['currency'])], $said['country'] ?? null,
        ), $request->user(), isset($said['instead_of']) ? (int) $said['instead_of'] : null);

        if ($problems !== [] || $fact === null) {
            return Refusal::because($problems, 'strategy_know');
        }

        $this->audit->log('strategy.profile.fact_stated', $fact, context: ['legal_entity_id' => (int) $entity->id, 'section' => $fact->section], actor: $request->user());

        return response()->json(['data' => KnowAnswer::fact($fact->load(['statedBy', 'decidedBy']))], $fact->wasRecentlyCreated ? 201 : 200);
    }
}
