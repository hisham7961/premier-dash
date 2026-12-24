<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Group;

use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Group\OptionDesk;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Group\CapitalOptionRequest;
use App\Http\Requests\Strategy\Group\MoveRequest;
use App\Http\Resources\Strategy\GroupAnswer;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyCapitalOption;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What one company would use capital for. */
final class CapitalOptionsController extends Controller
{
    private const PER_PAGE = 25;

    public function __construct(private readonly OptionDesk $desk, private readonly CompanyKnowledge $knowledge, private readonly EvidenceDesk $evidence) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $state = $request->validate(['state' => ['sometimes', Rule::in(['open', 'all', ...StrategyCapitalOption::STATES])], 'page' => ['sometimes', 'integer', 'min:1']])['state'] ?? 'open';
        $page = StrategyCapitalOption::query()->when($state !== 'all', static fn ($some) => $some->whereIn('state', $state === 'open' ? StrategyCapitalOption::OPEN : [$state]))->latest('updated_at')->latest('id')->paginate(self::PER_PAGE);

        return response()->json([
            'data' => array_map(static fn (StrategyCapitalOption $one): array => GroupAnswer::option($one), $page->items()),
            'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function store(CapitalOptionRequest $request, LegalEntity $entity): JsonResponse
    {
        [$option, $problems] = $this->desk->write($this->knowledge->of($entity), $request->said(), $request->user(), $request->validated('request_key'));

        return $option === null ? Refusal::because($problems, 'strategy_group') : response()->json(['data' => GroupAnswer::wholeOption($option, $request->user(), $this->evidence)], $option->wasRecentlyCreated ? 201 : 200);
    }

    public function show(Request $request, LegalEntity $entity, StrategyCapitalOption $option): JsonResponse
    {
        return response()->json(['data' => GroupAnswer::wholeOption($option, $request->user(), $this->evidence)]);
    }

    public function update(CapitalOptionRequest $request, LegalEntity $entity, StrategyCapitalOption $option): JsonResponse
    {
        return $this->after($this->desk->change($this->knowledge->of($entity), $option, $request->said(), (int) $request->validated('version'), $request->user()), $option, $request->user());
    }

    public function move(MoveRequest $request, LegalEntity $entity, StrategyCapitalOption $option): JsonResponse
    {
        return $this->after($this->desk->move($option, $request->validated('to'), $request->validated('because'), (int) $request->validated('version'), $request->user()), $option, $request->user());
    }

    /** @param  list<string>  $problems */
    private function after(array $problems, StrategyCapitalOption $option, User $reader): JsonResponse
    {
        return $problems === []
            ? response()->json(['data' => GroupAnswer::wholeOption($option->refresh(), $reader, $this->evidence)])
            : Refusal::because($problems, 'strategy_group', in_array('changed_meanwhile', $problems, true) ? 409 : 422);
    }
}
