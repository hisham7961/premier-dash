<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Links;

use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Things\ReviewDesk;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Domain\Fabric\Identity\Rules;
use App\Domain\Fabric\Identity\Things;
use App\Domain\Strategy\Said;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Links\DecideRequest;
use App\Http\Requests\Strategy\CurrencyInUse;
use App\Jobs\Enterprise\LookForWhatIsOne;
use App\Models\FabricEntity;
use App\Models\FabricEntityLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Whether two are one: the questions that wait for a person, and their answers. */
final class MatchesController extends Controller
{
    use DecidesOnThings;

    public function __construct(private readonly EnterpriseScope $scope, private readonly ReviewDesk $desk, private readonly Things $things) {}

    public function index(Request $request): JsonResponse
    {
        $asked = $request->validate([
            'kind' => ['sometimes', 'string', Rule::in(FabricEntity::KINDS)], 'rule' => ['sometimes', 'string', Rule::in(array_keys(Rules::VERSIONS))], 'sureness' => ['sometimes', 'string', Rule::in(FabricEntityLink::SURENESS)],
            'currency' => ['sometimes', 'string', new CurrencyInUse], 'page' => ['sometimes', 'integer', 'min:1', 'max:10000'], 'size' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);
        $company = (int) $this->scope->company()->id;
        $counts = $this->desk->counts($company);
        $found = $this->desk->questions($company);

        foreach (array_intersect_key($asked, array_flip(['kind', 'rule', 'sureness', 'currency'])) as $column => $value) {
            $found->where($column, $value);
        }

        [$page, $size] = [(int) ($asked['page'] ?? 1), (int) ($asked['size'] ?? 25)];
        $total = array_intersect_key($asked, array_flip(['rule', 'sureness', 'currency'])) === [] ? (isset($asked['kind']) ? $counts[$asked['kind']] : array_sum($counts)) : (clone $found)->count();
        $questions = $found->orderByRaw('coalesce(worth, 0) desc')->orderBy('id')->forPage($page, $size)->get()->all();

        return response()->json(['data' => $this->desk->told($request->user(), $questions), 'meta' => [
            'page' => $page, 'last_page' => max(1, (int) ceil($total / $size)), 'total' => $total,
            'kinds' => array_map(static fn (string $kind, int $open): array => ['key' => $kind, 'title' => Said::of('enterprise_links.kinds.'.$kind), 'open' => $open], array_keys($counts), $counts),
            'sureness' => array_map(static fn (string $one): array => ['key' => $one, 'title' => Said::of('enterprise_links.sureness.'.$one)], FabricEntityLink::SURENESS),
        ]]);
    }

    public function show(Request $request, int $entity, FabricEntityLink $match): JsonResponse
    {
        return response()->json(['data' => $this->desk->one($request->user(), $match)]);
    }

    public function confirm(DecideRequest $request, int $entity, FabricEntityLink $match): JsonResponse
    {
        return $this->unlessRefused(function () use ($request, $match) {
            $this->desk->mustBeRead($request->user(), $match->kind, [], $match);

            return $this->things->link($match, self::decision($request));
        });
    }

    public function reject(DecideRequest $request, int $entity, FabricEntityLink $match): JsonResponse
    {
        return $this->unlessRefused(function () use ($request, $match) {
            $this->desk->mustBeRead($request->user(), $match->kind, [], $match);

            return $this->things->reject($match, self::decision($request));
        });
    }

    /** No, not this one, but that one. */
    public function another(DecideRequest $request, int $entity, FabricEntityLink $match): JsonResponse
    {
        $chosen = FabricEntity::query()->where('legal_entity_id', $match->legal_entity_id)->where('kind', $match->kind)->findOrFail($request->integer('thing'));

        return $this->unlessRefused(function () use ($request, $match, $chosen) {
            $this->desk->mustBeRead($request->user(), $match->kind, [(int) $chosen->id], $match);

            return $this->things->linkInstead($match, $chosen, self::decision($request));
        });
    }

    /** One answer to several, all of one rule with the same evidence and nothing against it, or to none of them. */
    public function several(DecideRequest $request): JsonResponse
    {
        $locks = array_column($request->validated('matches'), 'lock_version', 'id');
        $found = FabricEntityLink::query()->where('legal_entity_id', $this->scope->company()->id)->whereKey(array_keys($locks))->orderBy('id')->get();
        abort_unless($found->count() === count($locks), 404);

        return $this->unlessRefused(function () use ($request, $locks, $found): array {
            count(array_unique($found->pluck('kind')->all())) === 1 || throw new DecisionRefused('not_alike');
            $this->desk->mustBeRead($request->user(), $found[0]->kind, [], ...$found->all());

            return $this->things->several($found->map(static fn (FabricEntityLink $one): array => ['question' => $one, 'lock' => (int) $locks[$one->id]])->values()->all(), $request->boolean('yes'), $request->validated('why'), $request->user());
        });
    }

    /** The rules look at the company again, behind the scenes. */
    public function look(): JsonResponse
    {
        LookForWhatIsOne::dispatch((int) $this->scope->company()->id);

        return response()->json(['data' => ['queued' => true]], 202);
    }
}
