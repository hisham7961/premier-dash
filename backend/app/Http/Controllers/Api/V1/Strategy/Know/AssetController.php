<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Know;

use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Parties\WhatIsOurs;
use App\Domain\Strategy\Profile\Facts\CountryCodes;
use App\Domain\Strategy\Profile\Facts\Origin;
use App\Domain\Strategy\Profile\Registers\AssetBook;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Know\AssetRequest;
use App\Http\Requests\Strategy\Know\DecideRowsRequest;
use App\Http\Resources\Strategy\EvidenceAnswer;
use App\Http\Resources\Strategy\KnowAnswer;
use App\Http\Support\Refusal;
use App\Jobs\Strategy\LookAtAnAsset;
use App\Models\LegalEntity;
use App\Models\StrategyAsset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The public addresses of a company and the names and words it is found by. No password and no key is asked for. */
final class AssetController extends Controller
{
    use DecidesRows;

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate([
            'kind' => ['sometimes', Rule::in(StrategyAsset::KINDS)], 'role' => ['sometimes', Rule::in([StrategyAsset::OFFICIAL, StrategyAsset::RESELLER])],
            'brand_id' => ['sometimes', 'integer'], 'country' => ['sometimes', 'string', 'size:2'], 'language' => ['sometimes', 'string', 'size:2'],
            'audience' => ['sometimes', Rule::in(StrategyAsset::AUDIENCES)], 'activity' => ['sometimes', 'string', 'max:64'],
            'by' => ['sometimes', Rule::in(['brand', 'activity', 'role', 'country', 'language', 'audience'])],
        ]);
        // The bar over the page names an activity by its statement, `activity:retail`.
        $asked = isset($asked['activity']) ? ['activity' => (string) preg_replace('/^activity:/', '', $asked['activity'])] + $asked : $asked;
        $by = ($asked['by'] ?? null) === 'brand' ? 'strategy_brand_id' : $asked['by'] ?? null;
        $page = $this->listed($request, $entity, StrategyAsset::class, ['name', 'name_ar', 'address'])
            ->when(isset($asked['brand_id']), static fn (Builder $some): Builder => $some->where('strategy_brand_id', $asked['brand_id']));

        foreach (array_diff_key($asked, ['brand_id' => null, 'by' => null]) as $column => $value) {
            $page->where($column, $value);
        }

        // Side by side what belongs together, over all pages. What waits stays first inside each.
        $page = $page->when($by !== null, static fn (Builder $some): Builder => $some->reorder()->orderByRaw("{$by} asc nulls last")->orderByRaw('case when state = ? then 0 else 1 end', [StrategyAsset::PROPOSED]))->orderBy('kind')->orderBy('host')->orderBy('id')->paginate(50);

        return response()->json(['data' => array_map(KnowAnswer::asset(...), $page->items()), 'meta' => KnowAnswer::pages($page)]);
    }

    public function show(Request $request, LegalEntity $entity, StrategyAsset $asset, EvidenceDesk $evidence): JsonResponse
    {
        return response()->json(['data' => [
            ...KnowAnswer::asset($asset->load(['statedBy', 'decidedBy'])),
            'evidence' => EvidenceAnswer::of($evidence->of($asset, $request->user())), 'history' => self::history($asset),
        ]]);
    }

    public function store(AssetRequest $request, LegalEntity $entity, AssetBook $assets): JsonResponse
    {
        $said = $request->validated();

        if (isset($said['country']) && ! CountryCodes::known($said['country'])) {
            return Refusal::because(['country_unknown'], 'strategy_know');
        }

        [$asset, $isNew, $problems] = $assets->enter(
            $entity, $said, Origin::PERSON, $request->user(), [self::theirWord($request->user(), (string) ($said['address'] ?? $said['name'] ?? $said['name_ar'] ?? '-'))], isPublic: (bool) ($said['is_public'] ?? false),
        );

        if ($asset === null || ! $isNew) {
            return Refusal::because($problems === [] ? ['said_already'] : $problems, 'strategy_know');
        }

        $this->audit->log('strategy.asset.entered', $asset, context: ['legal_entity_id' => (int) $entity->id, 'kind' => $asset->kind], actor: $request->user());

        return response()->json(['data' => KnowAnswer::asset($asset->load(['statedBy', 'decidedBy']))], 201);
    }

    public function update(AssetRequest $request, LegalEntity $entity, StrategyAsset $asset): JsonResponse
    {
        $said = $request->validated();
        $names = WhatIsOurs::folded([array_key_exists('name', $said) ? $said['name'] : $asset->name, array_key_exists('name_ar', $said) ? $said['name_ar'] : $asset->name_ar]);

        $problems = array_keys(array_filter([
            'country_unknown' => isset($said['country']) && ! CountryCodes::known($said['country']),
            'name_missing' => $asset->isAWord() && $names === [],
            // A word is what it says. Another word is another row, and this one is put away.
            'word_is_its_name' => $asset->isAWord() && $names !== WhatIsOurs::folded([$asset->name, $asset->name_ar]),
        ]));
        $problems = $problems === [] ? $this->desk->change($asset, $said, $request->user()) : $problems;

        if ($problems !== []) {
            return Refusal::because($problems, 'strategy_know');
        }

        $this->audit->log('strategy.asset.changed', $asset, context: ['legal_entity_id' => (int) $entity->id, 'columns' => array_keys($said)], actor: $request->user());

        return response()->json(['data' => KnowAnswer::asset(StrategyAsset::query()->with(['statedBy', 'decidedBy'])->findOrFail($asset->id))]);
    }

    public function decide(DecideRowsRequest $request, LegalEntity $entity): JsonResponse
    {
        return $this->decided($request, $entity, StrategyAsset::class, 'asset');
    }

    /** Read it now. What comes of it stands in the row some moments later. */
    public function look(Request $request, LegalEntity $entity, StrategyAsset $asset): JsonResponse
    {
        if ($asset->address === null || $asset->state !== StrategyAsset::CONFIRMED) {
            return Refusal::because([$asset->address === null ? 'has_no_address' : 'confirm_it_first'], 'strategy_know');
        }

        LookAtAnAsset::dispatch((int) $entity->id, (int) $asset->id, (int) $request->user()->id);
        $this->audit->log('strategy.asset.looked_at', $asset, context: ['legal_entity_id' => (int) $entity->id], actor: $request->user());

        return response()->json(['data' => KnowAnswer::asset($asset->load(['statedBy', 'decidedBy']))], 202);
    }
}
