<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Links;

use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Things\ByItsWords;
use App\Domain\Enterprise\Things\ReviewDesk;
use App\Domain\Fabric\Identity\Things;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Links\DecideRequest;
use App\Models\FabricEntity;
use App\Models\FabricEntityChange;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What a thing is made of, and what a person corrects in it. */
final class ThingsController extends Controller
{
    use DecidesOnThings;

    public function __construct(private readonly EnterpriseScope $scope, private readonly ReviewDesk $desk, private readonly Things $things) {}

    public function index(Request $request): JsonResponse
    {
        $asked = $request->validate(['kind' => ['required', 'string', Rule::in(FabricEntity::KINDS)], 'search' => ['sometimes', 'nullable', 'string', 'max:120'], 'page' => ['sometimes', 'integer', 'min:1', 'max:10000']]);
        $found = ByItsWords::among((int) $this->scope->company()->id, $asked['kind'], $asked['search'] ?? null)->orderByDesc('id')->paginate(20);

        return response()->json(['data' => $this->desk->toChoose($request->user(), $found->items()), 'meta' => ['page' => $found->currentPage(), 'last_page' => $found->lastPage(), 'total' => $found->total()]]);
    }

    public function show(Request $request, int $entity, FabricEntity $thing): JsonResponse
    {
        return response()->json(['data' => $this->desk->thing($request->user(), $thing)]);
    }

    public function split(DecideRequest $request, int $entity, FabricEntity $thing): JsonResponse
    {
        return $this->unlessRefused(function () use ($request, $thing) {
            $this->desk->mustBeRead($request->user(), $thing->kind, [(int) $thing->id]);

            return $this->things->split($thing, array_map(intval(...), $request->validated('parts')), self::decision($request));
        });
    }

    public function join(DecideRequest $request, int $entity, FabricEntity $thing): JsonResponse
    {
        $with = FabricEntity::query()->where('legal_entity_id', $thing->legal_entity_id)->where('kind', $thing->kind)->findOrFail($request->integer('with'));

        return $this->unlessRefused(function () use ($request, $thing, $with) {
            $this->desk->mustBeRead($request->user(), $thing->kind, [(int) $thing->id, (int) $with->id]);

            return $this->things->join($thing, $with, $request->integer('with_lock_version'), self::decision($request));
        });
    }

    public function undo(DecideRequest $request, int $entity, FabricEntityChange $change): JsonResponse
    {
        return $this->unlessRefused(function () use ($request, $change) {
            $this->desk->mustBeRead($request->user(), $change->kind, array_values(array_filter([$change->fabric_entity_id, $change->other_entity_id])));

            return $this->things->undo($change, self::decision($request));
        });
    }
}
