<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Look;

use App\Domain\Strategy\Discovery\Exclusions;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Statement;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Look\LeaveOutRequest;
use App\Http\Support\LookView;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyResearchExclusion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What research and watchlists leave alone, and why. */
final class ExclusionController extends Controller
{
    private const PER_PAGE = 500;

    private const OF_THE_PROFILE = ['domain', 'party', 'activity', 'market'];

    public function __construct(private readonly Exclusions $exclusions, private readonly CompanyKnowledge $knowledge) {}

    /** Those that hold first, a page after the other, and how many there are in all. */
    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $page = (int) ($request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:100000']])['page'] ?? 1);
        $all = StrategyResearchExclusion::query()->where('legal_entity_id', $entity->id);
        $inForce = (clone $all)->whereNull('lifted_at')->count();
        $found = $all->with(['addedBy', 'liftedBy'])->orderByRaw('lifted_at is not null')->orderByDesc('id')->paginate(self::PER_PAGE, page: $page);
        $kept = $found->getCollection();
        // What the profile leaves out holds here as well, and is changed there.
        $ofTheProfile = $page > 1 ? [] : array_values(array_map(static fn (Statement $one): array => [
            'id' => null, 'key' => $one->key, 'kind' => LookView::said('exclusions', $one->value['kind']), 'name' => (string) ($one->value['name'] ?? ''), 'from' => 'profile',
        ], array_filter($this->knowledge->of($entity)->exclusions(), static fn (Statement $one): bool => is_array($one->value) && in_array($one->value['kind'] ?? null, self::OF_THE_PROFILE, true))));

        return response()->json(['data' => [
            'in_force' => [...$kept->whereNull('lifted_at')->map(LookView::exclusion(...))->values()->all(), ...$ofTheProfile],
            'lifted' => $kept->whereNotNull('lifted_at')->map(LookView::exclusion(...))->values()->all(), 'kinds' => LookView::all('exclusions', StrategyResearchExclusion::KINDS),
        ], 'meta' => ['total' => $found->total(), 'in_force' => $inForce, 'lifted' => $found->total() - $inForce, 'current_page' => $found->currentPage(), 'last_page' => $found->lastPage()]]);
    }

    public function store(LeaveOutRequest $request, LegalEntity $entity): JsonResponse
    {
        [$kind, $name] = [$request->validated('kind'), trim((string) $request->validated('name'))];

        if (Exclusions::compared($kind, $name) === '') {
            return Refusal::because([$kind === StrategyResearchExclusion::DOMAIN ? 'not_a_site' : 'words_missing'], 'strategy_look');
        }

        $one = $this->exclusions->add($this->knowledge->of($entity), $kind, $name, (string) $request->validated('because'), $request->user());

        return response()->json(['data' => LookView::exclusion($one->load('addedBy'))], $one->wasRecentlyCreated ? 201 : 200);
    }

    public function lift(Request $request, LegalEntity $entity, int $exclusion): JsonResponse
    {
        $one = StrategyResearchExclusion::query()->where('legal_entity_id', $entity->id)->find($exclusion);

        if ($one === null) {
            return Refusal::notFound('strategy_look');
        }

        $this->exclusions->lift($one, $request->user());

        return response()->json(['data' => LookView::exclusion($one->refresh()->load(['addedBy', 'liftedBy']))]);
    }
}
