<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Presence;

use App\Domain\Legal\Work\WorkHolder;
use App\Domain\Strategy\Ports\StrategyTasks;
use App\Domain\Strategy\Presence\Advice\AdviceDesk;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Presence\GiveAdviceRequest;
use App\Http\Requests\Strategy\Presence\LinkTheLawRequest;
use App\Http\Requests\Strategy\Presence\MoveAdviceRequest;
use App\Http\Requests\Strategy\Presence\WriteDraftRequest;
use App\Http\Resources\Strategy\PresenceAnswer;
use App\Http\Support\PresenceDesk;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyPresenceAdvice;
use App\Models\StrategyPresenceFinding;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What could be done about it. A draft that comes of it stays a draft: there is no address that publishes one. */
final class AdviceController extends Controller
{
    public function __construct(private readonly PresenceDesk $desk, private readonly AdviceDesk $advice, private readonly StrategyTasks $tasks) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate([
            'state' => ['sometimes', Rule::in([...StrategyPresenceAdvice::STATES, 'live', 'all'])], 'area' => ['sometimes', Rule::in(StrategyPresenceAdvice::AREAS)], 'place' => ['sometimes', 'integer', 'min:1'], 'asks_the_law' => ['sometimes', 'boolean'],
        ]);
        $state = $asked['state'] ?? 'live';
        $page = self::all()->when($state === 'live', static fn (Builder $some): Builder => $some->whereIn('state', [StrategyPresenceAdvice::PROPOSED, StrategyPresenceAdvice::TAKEN]))
            ->when(! in_array($state, ['live', 'all'], true), static fn (Builder $some): Builder => $some->where('state', $state))->when(isset($asked['area']), static fn (Builder $some): Builder => $some->where('area', $asked['area']))
            ->when(isset($asked['place']), static fn (Builder $some): Builder => $some->where('strategy_presence_place_id', $asked['place']))->when(isset($asked['asks_the_law']), static fn (Builder $some): Builder => $some->where('asks_the_law', $request->boolean('asks_the_law')))
            ->orderBy('priority')->orderByRaw("case effort when 'small' then 0 when 'medium' then 1 else 2 end")->orderBy('id')->paginate(50);

        return PresenceDesk::list($page, PresenceAnswer::advice(...));
    }

    public function show(Request $request, LegalEntity $entity, int $advice): JsonResponse
    {
        return $this->told($request, $entity, $advice);
    }

    /** Who could do it: people who reach the company and may see work of this kind. */
    public function people(Request $request, LegalEntity $entity, int $advice): JsonResponse
    {
        $found = self::all()->findOrFail($advice);

        return response()->json(['data' => WorkHolder::listed(WorkHolder::people((int) $entity->id, null, AdviceDesk::TASK, $found))]);
    }

    public function move(MoveAdviceRequest $request, LegalEntity $entity, int $advice): JsonResponse
    {
        $problems = $this->advice->move(self::all()->findOrFail($advice), $request->validated('state'), $request->validated('because'), PresenceDesk::reader($request));

        return $problems !== [] ? Refusal::because($problems, PresenceDesk::WORDS, 409) : $this->told($request, $entity, $advice);
    }

    public function write(WriteDraftRequest $request, LegalEntity $entity, int $advice): JsonResponse
    {
        $this->advice->write(self::all()->findOrFail($advice), $request->validated('text'), $request->validated('language'), PresenceDesk::reader($request));

        return $this->told($request, $entity, $advice);
    }

    public function haveItWorded(Request $request, LegalEntity $entity, int $advice): JsonResponse
    {
        $language = $request->validate(['language' => ['required', Rule::in(['ar', 'en'])]])['language'];
        $problems = $this->advice->haveItWorded(self::all()->findOrFail($advice), $language, PresenceDesk::reader($request));

        return $problems !== [] ? Refusal::because($problems, PresenceDesk::WORDS) : $this->told($request, $entity, $advice);
    }

    public function give(GiveAdviceRequest $request, LegalEntity $entity, int $advice): JsonResponse
    {
        $for = $request->validated('assigned_to') === null ? null : User::query()->find($request->validated('assigned_to'));

        if ($request->validated('assigned_to') !== null && $for === null) {
            return Refusal::because(['nobody_of_this_number'], PresenceDesk::WORDS);
        }

        [$task, $problems] = $this->advice->give(self::all()->findOrFail($advice), $request->validated('until'), PresenceDesk::reader($request), $for);

        return $problems !== [] ? Refusal::because($problems, 'strategy_bridges') : response()->json(['data' => ['task_id' => $task]], 201);
    }

    public function linkTheLaw(LinkTheLawRequest $request, LegalEntity $entity, int $advice): JsonResponse
    {
        $this->advice->linkTheLaw(self::all()->findOrFail($advice), $request->validated('link'), PresenceDesk::reader($request));

        return $this->told($request, $entity, $advice);
    }

    private function told(Request $request, LegalEntity $entity, int $id): JsonResponse
    {
        $one = self::all()->findOrFail($id);
        $findings = StrategyPresenceFinding::query()->with(['place', 'decidedBy'])->whereKey($one->finding_ids)->orderBy('id')->get();

        return response()->json(['data' => [...PresenceAnswer::advice($one), 'findings' => $findings->map(PresenceAnswer::finding(...))->values(), 'tasks' => $this->tasks->about($one, PresenceDesk::reader($request))], 'meta' => ['called' => $this->desk->called($entity, $one->offer_keys, PresenceDesk::reader($request))]]);
    }

    /** @return Builder<StrategyPresenceAdvice> */
    private static function all(): Builder
    {
        return StrategyPresenceAdvice::query()->with(['place', 'decidedBy', 'draftedBy']);
    }
}
