<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Know;

use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Ports\KnowsTheRegister;
use App\Domain\Strategy\Profile\Facts\Origin;
use App\Domain\Strategy\Profile\Registers\BrandBook;
use App\Domain\Strategy\Profile\WorkingProfile;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Know\BecauseRequest;
use App\Http\Requests\Strategy\Know\BrandRequest;
use App\Http\Requests\Strategy\Know\BrandRoleRequest;
use App\Http\Requests\Strategy\Know\DecideRowsRequest;
use App\Http\Resources\Strategy\EvidenceAnswer;
use App\Http\Resources\Strategy\KnowAnswer;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyAsset;
use App\Models\StrategyBrand;
use App\Models\StrategyBrandRole;
use App\Models\StrategyOffer;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The brands of a company, and what it is to each: said by a person, shown by a paper where there is one. */
final class BrandController extends Controller
{
    use DecidesRows;

    public function index(Request $request, LegalEntity $entity, WorkingProfile $working): JsonResponse
    {
        $page = $this->listed($request, $entity, StrategyBrand::class, ['name', 'name_ar'])->orderBy('name')->paginate(50);
        $roles = $working->rolesOf($entity);
        $of = static fn (string $model): array => $model::query()->where('legal_entity_id', $entity->id)->whereIn('strategy_brand_id', collect($page->items())->pluck('id'))
            ->whereIn('state', [StrategyBrand::PROPOSED, StrategyBrand::CONFIRMED])->toBase()->selectRaw('strategy_brand_id, count(*) as total')->groupBy('strategy_brand_id')->pluck('total', 'strategy_brand_id')->all();
        [$offers, $assets] = [$of(StrategyOffer::class), $of(StrategyAsset::class)];

        return response()->json(['data' => array_map(static fn (StrategyBrand $one): array => [
            ...KnowAnswer::brand($one, $roles[(int) $one->id] ?? []), 'offers' => (int) ($offers[$one->id] ?? 0), 'assets' => (int) ($assets[$one->id] ?? 0),
        ], $page->items()), 'meta' => KnowAnswer::pages($page)]);
    }

    public function show(Request $request, LegalEntity $entity, StrategyBrand $brand, WorkingProfile $working, EvidenceDesk $evidence, KnowsTheRegister $register): JsonResponse
    {
        $reader = $request->user();
        $alive = [StrategyBrand::PROPOSED, StrategyBrand::CONFIRMED];
        $of = static fn (string $model) => $model::query()->with(['statedBy', 'decidedBy', 'brand'])->where('legal_entity_id', $entity->id)->where('strategy_brand_id', $brand->id)->whereIn('state', $alive)->orderBy('id')->limit(100)->get();
        $roles = StrategyBrandRole::query()->with(['statedBy', 'withdrawnBy'])->where('strategy_brand_id', $brand->id)->orderByDesc('id')->get();
        $proofs = $working->proofsOf($entity, $roles);

        return response()->json(['data' => [
            ...KnowAnswer::brand($brand->load(['statedBy', 'decidedBy']), $working->rolesOf($entity)[(int) $brand->id] ?? []),
            'rights' => $roles->map(fn (StrategyBrandRole $one): array => self::right($one, $proofs[(int) $one->id], $register, $entity, $reader))->all(),
            'offers' => $of(StrategyOffer::class)->map(KnowAnswer::offer(...))->all(), 'assets' => $of(StrategyAsset::class)->map(KnowAnswer::asset(...))->all(),
            'evidence' => EvidenceAnswer::of($evidence->of($brand, $reader)), 'history' => self::history($brand),
        ]]);
    }

    public function store(BrandRequest $request, LegalEntity $entity, BrandBook $brands): JsonResponse
    {
        $said = $request->validated();
        [$brand, $isNew] = $brands->enter($entity, $said, Origin::PERSON, $request->user(), [self::theirWord($request->user(), $said['name'])], isPublic: (bool) ($said['is_public'] ?? false));

        if (! $isNew) {
            return Refusal::because([$brand->mayBeReadBy($request->user()) ? 'said_already' : 'holds_out_of_sight'], 'strategy_know');
        }

        $this->audit->log('strategy.brand.entered', $brand, context: ['legal_entity_id' => (int) $entity->id], actor: $request->user());

        return response()->json(['data' => KnowAnswer::brand($brand->load(['statedBy', 'decidedBy']))], 201);
    }

    public function update(BrandRequest $request, LegalEntity $entity, StrategyBrand $brand, BrandBook $brands): JsonResponse
    {
        $said = $request->validated();

        if (isset($said['name'])) {
            $said['folded'] = BrandBook::folded($said['name']);
            $other = $brands->known($entity, null, $said['folded']);

            if ($other !== null && $other->id !== $brand->id) {
                return Refusal::because([$other->mayBeReadBy($request->user()) ? 'said_already' : 'holds_out_of_sight'], 'strategy_know');
            }
        }

        return $this->afterwards($this->desk->change($brand, $said, $request->user()), 'changed', $brand, $entity, $request->user());
    }

    public function decide(DecideRowsRequest $request, LegalEntity $entity): JsonResponse
    {
        return $this->decided($request, $entity, StrategyBrand::class, 'brand');
    }

    /** The papers and registrations this reader may open that could show a right to a brand. */
    public function proofs(Request $request, LegalEntity $entity, KnowsTheRegister $register): JsonResponse
    {
        return response()->json(['data' => $register->proofs($entity, $request->user())]);
    }

    public function giveRole(BrandRoleRequest $request, LegalEntity $entity, StrategyBrand $brand, BrandBook $brands): JsonResponse
    {
        [$role, $problems] = $brands->giveRole($entity, $brand, $request->validated(), $request->user());

        return $this->afterwards($role === null && $problems === [] ? ['not_understood'] : $problems, 'role_given', $brand, $entity, $request->user(), 201);
    }

    public function mendRole(BrandRoleRequest $request, LegalEntity $entity, StrategyBrand $brand, StrategyBrandRole $role, BrandBook $brands): JsonResponse
    {
        abort_unless((int) $role->strategy_brand_id === (int) $brand->id, 404);

        return $this->afterwards($brands->mendRole($entity, $brand, $role, $request->validated(), $request->user()), 'role_mended', $brand, $entity, $request->user());
    }

    public function takeRoleBack(BecauseRequest $request, LegalEntity $entity, StrategyBrand $brand, StrategyBrandRole $role, BrandBook $brands): JsonResponse
    {
        abort_unless((int) $role->strategy_brand_id === (int) $brand->id, 404);

        return $this->afterwards($brands->takeRoleBack($brand, $role, $request->user(), $request->validated('because')), 'role_taken_back', $brand, $entity, $request->user());
    }

    /** @param  list<string>  $problems */
    private function afterwards(array $problems, string $what, StrategyBrand $brand, LegalEntity $company, User $by, int $status = 200): JsonResponse
    {
        if ($problems !== []) {
            return Refusal::because($problems, 'strategy_know');
        }

        $this->audit->log('strategy.brand.'.$what, $brand, context: ['legal_entity_id' => (int) $company->id], actor: $by);
        $roles = app(WorkingProfile::class)->rolesOf($company)[(int) $brand->id] ?? [];

        return response()->json(['data' => KnowAnswer::brand(StrategyBrand::query()->with(['statedBy', 'decidedBy'])->findOrFail($brand->id), $roles)], $status);
    }

    /**
     * @param  array{is_proven: bool, proven_until: string|null, has_lapsed: bool}  $proof
     * @return array<string, mixed>
     */
    private static function right(StrategyBrandRole $one, array $proof, KnowsTheRegister $register, LegalEntity $company, User $reader): array
    {
        [$type, $id] = $one->proof() ?? [null, null];

        return [
            'id' => (int) $one->id, 'role' => $one->role, 'country' => $one->country, 'from' => $one->valid_from?->toDateString(), 'to' => $one->valid_to?->toDateString(),
            ...$proof, 'proof' => $type === null ? null : $register->proof($company, $type, $id, $reader), 'note' => $one->note,
            'stated_by' => KnowAnswer::person($one->statedBy), 'withdrawn_by' => KnowAnswer::person($one->withdrawnBy), 'withdrawn_at' => $one->withdrawn_at?->toIso8601String(),
        ];
    }
}
