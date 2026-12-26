<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Trust;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Trust\TrustDesk;
use App\Domain\Fabric\Authority\NotSettled;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Fabric\Trust\Conflicts;
use App\Domain\Fabric\Trust\Drifts;
use App\Domain\Strategy\Said;
use App\Http\Controllers\Controller;
use App\Models\FabricConflict;
use App\Models\FabricDrift;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What waits for a person to look at: two that contradict each other, and a source that tells its data differently. */
final class QuestionsController extends Controller
{
    use SettlesTrust;

    /** Whatever no longer waits, however it ended. */
    private const string SETTLED = 'settled';

    public function __construct(private readonly EnterpriseScope $scope, private readonly Conflicts $conflicts, private readonly Drifts $drifts) {}

    public function conflicts(Request $request): JsonResponse
    {
        $asked = $this->asked($request, [FabricConflict::OPEN, FabricConflict::DECIDED, FabricConflict::AGREED, FabricConflict::OVERTAKEN, FabricConflict::GONE]);
        $found = FabricConflict::query()->where('legal_entity_id', $this->scope->company()->id)->where('state', ($asked['state'] ?? null) === self::SETTLED ? '<>' : '=', self::isAState($asked, FabricConflict::OPEN))->when(isset($asked['dataset']), static fn ($its) => $its->where('dataset', $asked['dataset']))
            ->with(['connectSource:id,name', 'otherSource:id,name'])->orderByDesc('is_material')->orderByDesc('on_day')->orderByDesc('id')->paginate((int) ($asked['size'] ?? 25), page: (int) ($asked['page'] ?? 1));

        return response()->json(['data' => array_map(static fn (FabricConflict $one): array => TrustDesk::conflict($one), $found->items()), 'meta' => ['page' => $found->currentPage(), 'last_page' => $found->lastPage(), 'total' => $found->total(), ...$this->choices($request, FabricConflict::class)]]);
    }

    public function conflict(Request $request, int $entity, FabricConflict $conflict): JsonResponse
    {
        return response()->json(['data' => TrustDesk::conflict($conflict->load(['connectSource:id,name', 'otherSource:id,name', 'decidedBy:id,name']), true), 'meta' => ['may_decide' => $this->mayDecide($request)]]);
    }

    public function decide(Request $request, int $entity, FabricConflict $conflict): JsonResponse
    {
        $given = $request->validate(['believed' => ['required', 'string', Rule::in([FabricConflict::COUNTS, FabricConflict::OTHER, FabricConflict::NEITHER])], 'why' => ['required', 'string', 'min:10', 'max:2000'], 'lock' => ['required', 'string', 'max:40']]);

        return $this->unlessNotSettled(function () use ($given, $conflict, $request): array {
            $given['lock'] === $conflict->updated_at?->toIso8601String() || throw new NotSettled(['changed_meanwhile']);

            return TrustDesk::conflict($this->conflicts->decide($conflict, $given['believed'], $given['why'], $request->user())->load(['connectSource:id,name', 'otherSource:id,name', 'decidedBy:id,name']), true);
        });
    }

    public function drifts(Request $request): JsonResponse
    {
        $asked = $this->asked($request, [FabricDrift::OPEN, FabricDrift::LOOKED, FabricDrift::MENDED]);
        $found = FabricDrift::query()->where('legal_entity_id', $this->scope->company()->id)->where('state', ($asked['state'] ?? null) === self::SETTLED ? '<>' : '=', self::isAState($asked, FabricDrift::OPEN))->when(isset($asked['dataset']), static fn ($its) => $its->where('dataset', $asked['dataset']))
            ->with(['connectSource:id,name,currency', 'lookedBy:id,name'])->orderByDesc('from_day')->orderByDesc('id')->paginate((int) ($asked['size'] ?? 25), page: (int) ($asked['page'] ?? 1));

        return response()->json(['data' => array_map(TrustDesk::drift(...), $found->items()), 'meta' => ['page' => $found->currentPage(), 'last_page' => $found->lastPage(), 'total' => $found->total(), ...$this->choices($request, FabricDrift::class)]]);
    }

    public function looked(Request $request, int $entity, FabricDrift $drift): JsonResponse
    {
        $given = $request->validate(['why' => ['required', 'string', 'min:10', 'max:2000']]);

        return $this->unlessNotSettled(fn (): array => TrustDesk::drift($this->drifts->looked($drift, $given['why'], $request->user())->load(['connectSource:id,name,currency', 'lookedBy:id,name'])));
    }

    /** @param  array<string, mixed>  $asked */
    private static function isAState(array $asked, string $open): string
    {
        return in_array($asked['state'] ?? null, [null, self::SETTLED], true) ? $open : $asked['state'];
    }

    private function mayDecide(Request $request): bool
    {
        return CompanyAuthority::holdsForEntity($request->user(), Permissions::ENTERPRISE_SET_AUTHORITY, (int) $this->scope->company()->id);
    }

    /**
     * @param  class-string<FabricConflict|FabricDrift>  $of
     * @return array{may_decide: bool, datasets: list<array{key: string, title: Said}>}
     */
    private function choices(Request $request, string $of): array
    {
        $datasets = $of::query()->where('legal_entity_id', $this->scope->company()->id)->distinct()->orderBy('dataset')->pluck('dataset')->all();

        return ['may_decide' => $this->mayDecide($request), 'datasets' => array_map(static fn (string $one): array => ['key' => $one, 'title' => Said::of('enterprise_facts.datasets.'.$one)], $datasets)];
    }

    /**
     * @param  list<string>  $states
     * @return array<string, mixed>
     */
    private function asked(Request $request, array $states): array
    {
        return $request->validate(['state' => ['sometimes', 'string', Rule::in([...$states, self::SETTLED])], 'dataset' => ['sometimes', 'string', Rule::in(array_keys(Datasets::all()))], 'page' => ['sometimes', 'integer', 'min:1', 'max:10000'], 'size' => ['sometimes', 'integer', 'min:1', 'max:50']]);
    }
}
